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

use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStates;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use WSC\WSCPluginSWWalkerOS\Service\TaggingSettings;

/**
 * Sendet `order complete` an den Collector (Pfad /purchase, Bearer-Token). Einmal pro Bestellung (sentAt),
 * nur mit gespeicherter Einwilligung, nur bei „bezahlt“. Antwortet der Collector nicht mit 2xx, wirft der
 * Handler, und die Message Queue versucht es erneut. Das Token steht nie in Logs.
 */
#[AsMessageHandler]
final class SendOrderCompleteHandler
{
    /**
     * @param EntityRepository<OrderTransactionCollection> $transactionRepository
     * @param EntityRepository<OrderCollection> $orderRepository
     */
    public function __construct(
        private readonly EntityRepository $transactionRepository,
        private readonly EntityRepository $orderRepository,
        private readonly TaggingSettings $settings,
        private readonly CollectorConfig $collector,
        private readonly ServerEventBuilder $builder,
        private readonly HttpClientInterface $httpClient,
        private readonly LoggerInterface $logger,
        private readonly float $timeout = 5.0,
    ) {
    }

    public function __invoke(SendOrderComplete $message): void
    {
        $endpoint = $this->collector->endpoint();
        if (null === $endpoint || '' === $this->collector->token()) {
            return;
        }

        $context = Context::createCLIContext();
        $criteria = new Criteria([$message->orderTransactionId]);
        $criteria->addAssociations(['stateMachineState', 'order.lineItems', 'order.currency', 'order.language.locale']);
        $transaction = $this->transactionRepository->search($criteria, $context)->getEntities()->first();
        $order = $transaction?->getOrder();
        if (null === $transaction || null === $order || OrderTransactionStates::STATE_PAID !== $transaction->getStateMachineState()?->getTechnicalName()) {
            return;
        }

        $channelId = $order->getSalesChannelId();
        if (!$this->settings->isEventEnabled('order_complete_server', $channelId)) {
            return;
        }

        $orderContext = OrderContext::fromArray(($order->getCustomFields() ?? [])[OrderContext::FIELD] ?? null);
        if (null === $orderContext || $orderContext->isSent() || $orderContext->isExpired() || !$orderContext->allowsTracking()) {
            return;
        }

        $now = time();
        $event = $this->builder->build(
            $order,
            $orderContext,
            $this->settings->isServerOptionEnabled('serverMeta', $channelId),
            $this->settings->isServerOptionEnabled('serverPinterest', $channelId),
            $now,
        );
        if (null === $event) {
            return;
        }

        $status = $this->httpClient->request('POST', $endpoint, [
            'headers' => ['Authorization' => 'Bearer ' . $this->collector->token()],
            'json' => $event,
            'timeout' => $this->timeout,
        ])->getStatusCode();
        if ($status < 200 || $status >= 300) {
            $this->logger->warning('walkerOS: collector refused order complete', ['order' => $order->getOrderNumber(), 'status' => $status]);

            throw new \RuntimeException(sprintf('The collector answered with HTTP %d.', $status));
        }

        $this->orderRepository->update([[
            'id' => $order->getId(),
            'customFields' => [OrderContext::FIELD => $orderContext->withSent($now)->toArray()],
        ]], $context);
    }
}
