<?php

declare(strict_types=1);

/*
 * This file is part of WSC Shopware WalkerOS Plugin.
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
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateEntity;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use WSC\WSCPluginSWWalkerOS\Server\CollectorConfig;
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

    private function handler(string $state, ?OrderContext $context, int $status = 200, string $url = 'https://collect.example.com', string $token = 'secret', bool $serverOn = true): SendOrderCompleteHandler
    {
        $order = OrderFixture::order();
        if (null !== $context) {
            $order->setCustomFields([OrderContext::FIELD => $context->toArray()]);
        }
        $stateEntity = new StateMachineStateEntity();
        $stateEntity->setId('state-1');
        $stateEntity->setTechnicalName($state);
        $transaction = new OrderTransactionEntity();
        $transaction->setId('tx-1');
        $transaction->setStateMachineState($stateEntity);
        $transaction->setOrder($order);

        $transactions = $this->createMock(EntityRepository::class);
        $transactions->method('search')->willReturn(new EntitySearchResult('order_transaction', 1, new OrderTransactionCollection([$transaction]), null, new Criteria(), Context::createDefaultContext()));
        $this->orderRepository = $this->createMock(EntityRepository::class);

        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(true);
        $config->method('get')->willReturn($serverOn);

        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($status): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];

            return new MockResponse('{}', ['http_code' => $status]);
        });

        return new SendOrderCompleteHandler($transactions, $this->orderRepository, new TaggingSettings($config), new CollectorConfig($url, $token), new ServerEventBuilder(), $client, new NullLogger());
    }

    private function context(?int $sentAt = null, bool $analytics = true): OrderContext
    {
        return new OrderContext($analytics, false, 'c-1', null, 'dev-1', 'Agent', '203.0.113.7', null, null, null, 1000, $sentAt);
    }

    public function testSendsOnceAndMarksTheOrderAsSent(): void
    {
        $handler = $this->handler('paid', $this->context());
        $this->orderRepository->expects(static::once())->method('update')->with(static::callback(function (array $data): bool {
            $stored = $data[0]['customFields'][OrderContext::FIELD];

            return 'order-1' === $data[0]['id'] && isset($stored['sentAt']) && !isset($stored['deviceId'], $stored['ip'], $stored['userAgent']);
        }));

        $handler(new SendOrderComplete('tx-1'));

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
        $handler = $this->handler('paid', $this->context(2000));
        $this->orderRepository->expects(static::never())->method('update');

        $handler(new SendOrderComplete('tx-1'));

        static::assertSame([], $this->requests);
    }

    public function testSendsNothingAfterTheContextExpired(): void
    {
        $handler = $this->handler('paid', $this->context()->withExpired(2000));
        $this->orderRepository->expects(static::never())->method('update');

        $handler(new SendOrderComplete('tx-1'));

        static::assertSame([], $this->requests);
    }

    public function testSendsNothingWithoutStoredConsentOrContext(): void
    {
        $this->handler('paid', null)(new SendOrderComplete('tx-1'));
        $this->handler('paid', new OrderContext(false, false, null, null, null, null, null, null, null, null, 1))(new SendOrderComplete('tx-1'));

        static::assertSame([], $this->requests);
    }

    public function testSendsNothingUnlessPaid(): void
    {
        $this->handler('authorized', $this->context())(new SendOrderComplete('tx-1'));
        $this->handler('open', $this->context())(new SendOrderComplete('tx-1'));

        static::assertSame([], $this->requests);
    }

    public function testSendsNothingWithoutCollectorSettingsOrWhenSwitchedOff(): void
    {
        $this->handler('paid', $this->context(), 200, '', 'secret')(new SendOrderComplete('tx-1'));
        $this->handler('paid', $this->context(), 200, 'https://collect.example.com', '')(new SendOrderComplete('tx-1'));
        $this->handler('paid', $this->context(), 200, 'https://collect.example.com', 'secret', false)(new SendOrderComplete('tx-1'));

        static::assertSame([], $this->requests);
    }

    public function testCollectorRefusalThrowsSoTheQueueRetriesAndNothingIsMarked(): void
    {
        $handler = $this->handler('paid', $this->context(), 401);
        $this->orderRepository->expects(static::never())->method('update');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('HTTP 401');

        $handler(new SendOrderComplete('tx-1'));
    }
}
