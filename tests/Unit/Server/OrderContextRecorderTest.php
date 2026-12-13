<?php

declare(strict_types=1);

/*
 * This file is part of wsc_swplugin_walkeros.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Server;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use WSC\WSCPluginSWWalkerOS\Server\CollectorConfigProvider;
use WSC\WSCPluginSWWalkerOS\Server\ConsentSource;
use WSC\WSCPluginSWWalkerOS\Server\OrderContextRecorder;
use WSC\WSCPluginSWWalkerOS\Server\SendOrderComplete;
use WSC\WSCPluginSWWalkerOS\Service\TaggingSettings;

class OrderContextRecorderTest extends TestCase
{
    /** @var MockObject&EntityRepository<OrderCollection> */
    private MockObject $orderRepository;

    /** @var MockObject&MessageBusInterface */
    private MockObject $bus;

    /**
     * @param array{analytics: bool, marketing: bool}|null $consent
     */
    private function recorder(?array $consent, bool $configured = true, bool $serverOn = true, ?\Throwable $updateFails = null): OrderContextRecorder
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(true);
        $config->method('get')->willReturn($serverOn);

        $state = null === $consent ? ['decided' => false] : ['decided' => true, 'categories' => $consent, 'services' => []];
        $reader = new class ($state) {
            /**
             * @param array<string, mixed> $state
             */
            public function __construct(private readonly array $state)
            {
            }

            public function read(Request $request, SalesChannelContext $context): object
            {
                return new class ($this->state) {
                    /**
                     * @param array<string, mixed> $state
                     */
                    public function __construct(private readonly array $state)
                    {
                    }

                    /**
                     * @return array<string, mixed>
                     */
                    public function toArray(): array
                    {
                        return $this->state;
                    }
                };
            }
        };
        $source = new ConsentSource($reader);

        $this->orderRepository = $this->createMock(EntityRepository::class);
        if (null !== $updateFails) {
            $this->orderRepository->method('update')->willThrowException($updateFails);
        }
        $this->bus = $this->createMock(MessageBusInterface::class);

        $settings = new TaggingSettings($config);

        $stack = new RequestStack();
        $stack->push(Request::create('https://shop.example.com/checkout/order', 'POST'));

        return new OrderContextRecorder(
            $settings,
            new CollectorConfigProvider($config, $settings, $configured ? 'https://collect.example.com' : '', $configured ? 'secret' : ''),
            $source,
            $stack,
            $this->orderRepository,
            $this->bus,
            new NullLogger(),
        );
    }

    private function event(): CheckoutOrderPlacedEvent
    {
        $channel = $this->createMock(SalesChannelContext::class);
        $channel->method('getSalesChannelId')->willReturn('sc-1');
        $channel->method('getContext')->willReturn(Context::createDefaultContext());

        return new CheckoutOrderPlacedEvent($channel, OrderFixture::order());
    }

    public function testSavesTheContextAndQueuesThePurchaseRightAwayWhateverThePaymentState(): void
    {
        $recorder = $this->recorder(['analytics' => true, 'marketing' => false]);
        $this->orderRepository->expects(static::once())->method('update');
        $this->bus->expects(static::once())->method('dispatch')
            ->with(static::callback(static fn (object $message): bool => $message instanceof SendOrderComplete && 'order-1' === $message->orderId))
            ->willReturn(new Envelope(new \stdClass()));

        $recorder->onOrderPlaced($this->event());
    }

    public function testQueuesNothingWithoutConsentOrCollectorOrWhenSwitchedOff(): void
    {
        foreach ([
            $this->recorder(null),
            $this->recorder(['analytics' => false, 'marketing' => false]),
            $this->recorder(['analytics' => true, 'marketing' => false], false),
            $this->recorder(['analytics' => true, 'marketing' => false], true, false),
        ] as $recorder) {
            $this->orderRepository->expects(static::never())->method('update');
            $this->bus->expects(static::never())->method('dispatch');

            $recorder->onOrderPlaced($this->event());
        }
    }

    public function testQueuesNothingWhenTheContextCouldNotBeSaved(): void
    {
        $recorder = $this->recorder(['analytics' => true, 'marketing' => false], true, true, new \RuntimeException('db down'));
        $this->bus->expects(static::never())->method('dispatch');

        $recorder->onOrderPlaced($this->event());
    }

    public function testAFailingQueueNeverBreaksTheCheckout(): void
    {
        $recorder = $this->recorder(['analytics' => true, 'marketing' => false]);
        $this->bus->method('dispatch')->willThrowException(new \RuntimeException('queue down'));

        $recorder->onOrderPlaced($this->event());

        $this->addToAssertionCount(1);
    }
}
