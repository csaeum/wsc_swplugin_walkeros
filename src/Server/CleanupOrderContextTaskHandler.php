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

namespace WSC\WSCPluginSWWalkerOS\Server;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskCollection;
use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTaskHandler;
use Symfony\Component\Clock\ClockAwareTrait;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Datensparsamkeit: Der Serverweg speichert Geräte-Kennung, IP, Browser-String und Klick-Kennungen an der
 * Bestellung, bis die Zahlung „bezahlt“ ist. Bestellungen, die nie bezahlt werden (abgebrochen, offen), würden
 * die Angaben sonst behalten. Nach RETENTION_DAYS werden sie gelöscht (OrderContext::withExpired). Die Frist
 * ist großzügig, weil Rechnung und Vorkasse oft Wochen bis zur Zahlung brauchen.
 */
#[AsMessageHandler(handles: CleanupOrderContextTask::class)]
final class CleanupOrderContextTaskHandler extends ScheduledTaskHandler
{
    // Own clock: the parent class has none in every Shopware version (6.8), the tests set it with setClock()
    use ClockAwareTrait;

    public const RETENTION_DAYS = 30;

    private const BATCH = 1000;

    /**
     * @param EntityRepository<ScheduledTaskCollection> $scheduledTaskRepository
     * @param EntityRepository<OrderCollection> $orderRepository
     */
    public function __construct(
        EntityRepository $scheduledTaskRepository,
        LoggerInterface $logger,
        private readonly Connection $connection,
        private readonly EntityRepository $orderRepository,
    ) {
        parent::__construct($scheduledTaskRepository, $logger);
    }

    public function run(): void
    {
        $now = $this->now()->getTimestamp();
        $ids = $this->expiredOrderIds($now - self::RETENTION_DAYS * 86400);
        if ([] === $ids) {
            return;
        }

        // Ein Durchlauf pro Tag genügt: täglich fallen nur die nicht bezahlten Bestellungen eines Tages an.
        $context = Context::createCLIContext();
        $this->orderRepository->update($this->updates($ids, $now, $context), $context);

        $this->exceptionLogger->info('walkerOS: order context cleaned', ['orders' => \count($ids)]);
    }

    /**
     * Bestellungen mit Kontext, der weder gesendet noch abgelaufen ist und älter als die Frist.
     *
     * @return list<string>
     */
    public function expiredOrderIds(int $cutoff): array
    {
        $path = '$.' . OrderContext::FIELD;
        $ids = $this->connection->fetchFirstColumn(
            'SELECT LOWER(HEX(`id`)) FROM `order`
             WHERE `version_id` = :live
               AND JSON_EXTRACT(`custom_fields`, :created) IS NOT NULL
               AND CAST(JSON_UNQUOTE(JSON_EXTRACT(`custom_fields`, :created)) AS UNSIGNED) < :cutoff
               AND JSON_EXTRACT(`custom_fields`, :sent) IS NULL
               AND JSON_EXTRACT(`custom_fields`, :expired) IS NULL
             LIMIT ' . self::BATCH,
            [
                'live' => hex2bin(Defaults::LIVE_VERSION),
                'created' => $path . '.createdAt',
                'sent' => $path . '.sentAt',
                'expired' => $path . '.expiredAt',
                'cutoff' => $cutoff,
            ],
            ['cutoff' => ParameterType::INTEGER],
        );

        return array_map('strval', $ids);
    }

    /**
     * @param list<string> $ids
     *
     * @return list<array{id: string, customFields: array<string, array<string, bool|int|string>>}>
     */
    private function updates(array $ids, int $now, Context $context): array
    {
        $orders = $this->orderRepository->search(new Criteria($ids), $context)->getEntities();

        $updates = [];
        foreach ($orders as $order) {
            $orderContext = OrderContext::fromArray(($order->getCustomFields() ?? [])[OrderContext::FIELD] ?? null)
                ?? new OrderContext(false, false, null, null, null, null, null, null, null, null, $now);

            $updates[] = ['id' => $order->getId(), 'customFields' => [OrderContext::FIELD => $orderContext->withExpired($now)->toArray()]];
        }

        return $updates;
    }
}
