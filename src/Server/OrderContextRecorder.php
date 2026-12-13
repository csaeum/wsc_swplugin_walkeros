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
use Shopware\Core\Checkout\Cart\Event\CheckoutOrderPlacedEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Entity;
use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Messenger\MessageBusInterface;
use WSC\WSCPluginSWWalkerOS\Service\TaggingSettings;

/**
 * Speichert beim Bestellabschluss, solange der Besucher noch im Request ist, was der Serverweg braucht
 * (OrderContext, Custom Field der Bestellung), und reiht danach den Versand von `order complete` ein. Der Kauf geht
 * damit sofort beim Bestellabschluss raus, unabhängig vom Zahlungsstatus (Vorkasse, Rechnung). Ohne Einwilligung, ohne
 * Serverweg oder ohne Collector-Angaben passiert nichts. Fehler hier dürfen den Bestellabschluss nie stören.
 */
final class OrderContextRecorder implements EventSubscriberInterface
{
    /**
     * @param EntityRepository<EntityCollection<Entity>> $orderRepository
     */
    public function __construct(
        private readonly TaggingSettings $settings,
        private readonly CollectorConfigProvider $collectors,
        private readonly ConsentSource $consent,
        private readonly RequestStack $requestStack,
        private readonly EntityRepository $orderRepository,
        private readonly MessageBusInterface $bus,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [CheckoutOrderPlacedEvent::class => 'onOrderPlaced'];
    }

    public function onOrderPlaced(CheckoutOrderPlacedEvent $event): void
    {
        $channelContext = $event->getSalesChannelContext();
        if (!$this->collectors->forChannel($channelContext->getSalesChannelId())->isConfigured() || !$this->settings->isEventEnabled('order_complete_server', $channelContext->getSalesChannelId())) {
            return;
        }

        $request = $this->requestStack->getCurrentRequest();
        if (null === $request) {
            return;
        }

        try {
            $consent = $this->consent->read($request, $channelContext);
            if (null === $consent || (!$consent['analytics'] && !$consent['marketing'])) {
                return;
            }

            $context = OrderContext::fromRequest($request, $consent, time());
            $this->orderRepository->update([[
                'id' => $event->getOrderId(),
                'customFields' => [OrderContext::FIELD => $context->toArray()],
            ]], $event->getContext());
        } catch (\Throwable $exception) {
            $this->logger->error('walkerOS: order context could not be saved', ['order' => $event->getOrderId(), 'exception' => $exception->getMessage()]);

            return;
        }

        // Queue the purchase right away; the context is saved at this point, the worker reads it later.
        try {
            $this->bus->dispatch(new SendOrderComplete($event->getOrderId()));
        } catch (\Throwable $exception) {
            $this->logger->error('walkerOS: order complete could not be queued', ['order' => $event->getOrderId(), 'exception' => $exception->getMessage()]);
        }
    }
}
