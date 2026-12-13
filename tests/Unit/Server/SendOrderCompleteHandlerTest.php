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
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use WSC\WSCPluginSWWalkerOS\Server\CollectorConfigProvider;
use WSC\WSCPluginSWWalkerOS\Server\OrderContext;
use WSC\WSCPluginSWWalkerOS\Server\SendOrderComplete;
use WSC\WSCPluginSWWalkerOS\Server\SendOrderCompleteHandler;
use WSC\WSCPluginSWWalkerOS\Server\ServerEventBuilder;
use WSC\WSCPluginSWWalkerOS\Service\TaggingSettings;

require_once __DIR__ . '/OrderFixture.php';

class SendOrderCompleteHandlerTest extends TestCase
{
    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    /** @var MockObject&EntityRepository<OrderCollection> */
    private MockObject $orderRepository;

    private function handler(?OrderContext $context, int $status = 200, string $url = 'https://collect.example.com', string $token = 'secret', bool $serverOn = true, bool $orderExists = true): SendOrderCompleteHandler
    {
        $order = OrderFixture::order();
        if (null !== $context) {
            $order->setCustomFields([OrderContext::FIELD => $context->toArray()]);
        }

        $this->orderRepository = $this->createMock(EntityRepository::class);
        $this->orderRepository->method('search')->willReturn(new EntitySearchResult('order', $orderExists ? 1 : 0, new OrderCollection($orderExists ? [$order] : []), null, new Criteria(), Context::createDefaultContext()));

        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(true);
        $config->method('get')->willReturn($serverOn);

        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($status): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return new MockResponse('{}', ['http_code' => $status]);
        });

        $settings = new TaggingSettings($config);

        return new SendOrderCompleteHandler($this->orderRepository, $settings, new CollectorConfigProvider($config, $settings, $url, $token), new ServerEventBuilder(), $client, new NullLogger());
    }

    private function context(?int $sentAt = null, bool $analytics = true): OrderContext
    {
        return new OrderContext($analytics, false, 'c-1', null, 'dev-1', 'Agent', '203.0.113.7', null, null, null, 1000, $sentAt);
    }

    public function testSendsOnceAndMarksTheOrderAsSent(): void
    {
        $handler = $this->handler($this->context());
        $this->orderRepository->expects(static::once())->method('update')->with(static::callback(function (array $data): bool {
            $stored = $data[0]['customFields'][OrderContext::FIELD];

            return 'order-1' === $data[0]['id'] && isset($stored['sentAt']) && !isset($stored['deviceId'], $stored['ip'], $stored['userAgent']);
        }));

        $handler(new SendOrderComplete('order-1'));

        static::assertCount(1, $this->requests);
        static::assertSame('POST', $this->requests[0]['method']);
        static::assertSame('https://collect.example.com/purchase', $this->requests[0]['url']);
        static::assertContains('Authorization: Bearer secret', $this->requests[0]['options']['headers']);
        $body = json_decode((string) $this->requests[0]['options']['body'], true);
        static::assertSame('order complete', $body['name']);
        static::assertSame('10000', $body['data']['id']);
    }

    public function testDoesNotSendAgainWhenAlreadySent(): void
    {
        $handler = $this->handler($this->context(2000));
        $this->orderRepository->expects(static::never())->method('update');

        $handler(new SendOrderComplete('order-1'));

        static::assertSame([], $this->requests);
    }

    public function testSendsNothingAfterTheContextExpired(): void
    {
        $handler = $this->handler($this->context()->withExpired(2000));
        $this->orderRepository->expects(static::never())->method('update');

        $handler(new SendOrderComplete('order-1'));

        static::assertSame([], $this->requests);
    }

    public function testSendsNothingWithoutStoredConsentOrContext(): void
    {
        $this->handler(null)(new SendOrderComplete('order-1'));
        $this->handler(new OrderContext(false, false, null, null, null, null, null, null, null, null, 1))(new SendOrderComplete('order-1'));

        static::assertSame([], $this->requests);
    }

    public function testSendsNothingWhenTheOrderIsGone(): void
    {
        $this->handler($this->context(), 200, 'https://collect.example.com', 'secret', true, false)(new SendOrderComplete('order-1'));

        static::assertSame([], $this->requests);
    }

    public function testSendsNothingWithoutCollectorSettingsOrWhenSwitchedOff(): void
    {
        $this->handler($this->context(), 200, '', 'secret')(new SendOrderComplete('order-1'));
        $this->handler($this->context(), 200, 'https://collect.example.com', '')(new SendOrderComplete('order-1'));
        $this->handler($this->context(), 200, 'https://collect.example.com', 'secret', false)(new SendOrderComplete('order-1'));

        static::assertSame([], $this->requests);
    }

    public function testCollectorRefusalThrowsSoTheQueueRetriesAndNothingIsMarked(): void
    {
        $handler = $this->handler($this->context(), 401);
        $this->orderRepository->expects(static::never())->method('update');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('HTTP 401');

        $handler(new SendOrderComplete('order-1'));
    }
}
