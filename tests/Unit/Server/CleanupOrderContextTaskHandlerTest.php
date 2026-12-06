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

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use Symfony\Component\Clock\MockClock;
use WSC\WSCPluginSWWalkerOS\Server\CleanupOrderContextTask;
use WSC\WSCPluginSWWalkerOS\Server\CleanupOrderContextTaskHandler;
use WSC\WSCPluginSWWalkerOS\Server\OrderContext;

class CleanupOrderContextTaskHandlerTest extends TestCase
{
    private const NOW = '2026-12-31 12:00:00 UTC';

    /**
     * @param list<list<string>> $idBatches
     */
    private function handler(array $idBatches, EntityRepository $orders, ?Connection $connection = null): CleanupOrderContextTaskHandler
    {
        if (null === $connection) {
            $connection = $this->createMock(Connection::class);
            $connection->method('fetchFirstColumn')->willReturnOnConsecutiveCalls(...$idBatches);
        }

        $handler = new CleanupOrderContextTaskHandler($this->createMock(EntityRepository::class), $this->createMock(LoggerInterface::class), $connection, $orders);
        $handler->setClock(new MockClock(self::NOW));

        return $handler;
    }

    public function testTaskIsDailyAndNamed(): void
    {
        static::assertSame('wsc_walkeros.cleanup_order_context', CleanupOrderContextTask::getTaskName());
        static::assertSame(86400, CleanupOrderContextTask::getDefaultInterval());
    }

    public function testCutoffIsThirtyDaysBack(): void
    {
        $now = (new \DateTimeImmutable(self::NOW))->getTimestamp();
        $connection = $this->createMock(Connection::class);
        $connection->expects(static::once())->method('fetchFirstColumn')
            ->with(static::anything(), static::callback(static fn (array $params): bool => $params['cutoff'] === $now - 30 * 86400), static::anything())
            ->willReturn([]);

        $this->handler([], $this->createMock(EntityRepository::class), $connection)->run();
    }

    public function testExpiredContextsLoseIdentifiersAndKeepConsent(): void
    {
        $orders = $this->createMock(EntityRepository::class);
        $entity = new OrderEntity();
        $entity->setId('o-1');
        $entity->setCustomFields([OrderContext::FIELD => (new OrderContext(true, false, 'c-1', null, 'dev-1', 'Agent', '203.0.113.7', null, null, null, 1000))->toArray()]);
        $broken = new OrderEntity();
        $broken->setId('o-2');
        $broken->setCustomFields([OrderContext::FIELD => ['kaputt' => true]]);
        $orders->method('search')->willReturn(new EntitySearchResult('order', 2, new OrderCollection([$entity, $broken]), null, new Criteria(), Context::createCLIContext()));
        $now = (new \DateTimeImmutable(self::NOW))->getTimestamp();
        $orders->expects(static::once())->method('update')->with(static::callback(function (array $data) use ($now): bool {
            $first = $data[0]['customFields'][OrderContext::FIELD];
            $second = $data[1]['customFields'][OrderContext::FIELD];

            return 'o-1' === $data[0]['id'] && $now === $first['expiredAt'] && 'c-1' === $first['consentId'] && true === $first['analytics']
                && !isset($first['deviceId'], $first['ip'], $first['userAgent'])
                && 'o-2' === $data[1]['id'] && $now === $second['expiredAt'] && false === $second['analytics'];
        }));

        $this->handler([['o-1', 'o-2']], $orders)->run();
    }

    public function testNothingToDoWritesNothing(): void
    {
        $orders = $this->createMock(EntityRepository::class);
        $orders->expects(static::never())->method('update');

        $this->handler([[]], $orders)->run();
    }
}
