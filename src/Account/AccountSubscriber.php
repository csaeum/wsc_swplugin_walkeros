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

namespace WSC\WSCPluginSWWalkerOS\Account;

use Shopware\Core\Checkout\Customer\Event\CustomerLoginEvent;
use Shopware\Core\Checkout\Customer\Event\CustomerRegisterEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use WSC\WSCPluginSWWalkerOS\Service\TaggingSettings;

/**
 * Legt für Anmeldung und Registrierung einen Eintrag in der Session ab (nur wenn das Ereignis für den Verkaufskanal
 * eingeschaltet ist). Fehler hier dürfen die Anmeldung nie stören.
 */
final class AccountSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly PendingAccountEvents $pending,
        private readonly TaggingSettings $settings,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            CustomerLoginEvent::class => 'onLogin',
            CustomerRegisterEvent::class => 'onRegister',
        ];
    }

    public function onLogin(CustomerLoginEvent $event): void
    {
        $this->remember('login', 'login', $event->getSalesChannelContext()->getSalesChannelId());
    }

    public function onRegister(CustomerRegisterEvent $event): void
    {
        $this->remember('signup', 'sign_up', $event->getSalesChannelContext()->getSalesChannelId());
    }

    private function remember(string $action, string $setting, string $salesChannelId): void
    {
        try {
            if ($this->settings->isEventEnabled($setting, $salesChannelId)) {
                $this->pending->add($action);
            }
        } catch (\Throwable) {
            // Tracking must never break the account flow
        }
    }
}
