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

namespace WSC\WSCPluginSWWalkerOS\Server;

use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderTransaction\OrderTransactionStates;
use Shopware\Core\System\StateMachine\Event\StateMachineStateChangeEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Reiht den Versand von `order complete` ein, sobald eine Zahlung auf „bezahlt“ wechselt. Den Verkaufskanal prüft
 * erst der Handler (aus der Bestellung): `getSalesChannelId()` des State-Events ist in Shopware nicht gesetzt
 * und wirft beim Lesen.
 */
final class PaidSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly CollectorConfig $collector,
        private readonly MessageBusInterface $bus,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return ['state_machine.order_transaction.state_changed' => 'onStateChanged'];
    }

    public function onStateChanged(StateMachineStateChangeEvent $event): void
    {
        if (StateMachineStateChangeEvent::STATE_MACHINE_TRANSITION_SIDE_ENTER !== $event->getTransitionSide()
            || OrderTransactionStates::STATE_PAID !== $event->getNextState()->getTechnicalName()
            || !$this->collector->isConfigured()
        ) {
            return;
        }

        try {
            $this->bus->dispatch(new SendOrderComplete($event->getTransition()->getEntityId()));
        } catch (\Throwable $exception) {
            $this->logger->error('walkerOS: order complete could not be queued', ['exception' => $exception->getMessage()]);
        }
    }
}
