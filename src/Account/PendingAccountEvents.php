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

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Merkt sich in der Session, dass sich ein Kunde angemeldet oder registriert hat. Die nächste ausgelieferte Seite
 * gibt jeden Eintrag genau einmal als verstecktes Element aus (consume), danach ist er weg. Keine Daten der Person.
 */
class PendingAccountEvents
{
    public const ACTIONS = ['login', 'signup'];

    private const KEY = 'wsc_walkeros_account';

    public function __construct(private readonly RequestStack $requestStack)
    {
    }

    public function add(string $action): void
    {
        if (!\in_array($action, self::ACTIONS, true)) {
            return;
        }

        try {
            $session = $this->requestStack->getSession();
            $pending = $session->get(self::KEY, []);
            $pending = \is_array($pending) ? $pending : [];
            $pending[] = $action;
            $pending = array_values(array_unique($pending));
            // A registration logs the customer in at once: that is one "signup", not an additional "login"
            if (\in_array('signup', $pending, true)) {
                $pending = array_values(array_diff($pending, ['login']));
            }
            $session->set(self::KEY, $pending);
        } catch (\Throwable) {
            // No session (CLI, API request): nothing to remember
        }
    }

    /**
     * @return list<string>
     */
    public function consume(): array
    {
        try {
            $session = $this->requestStack->getSession();
            $pending = $session->get(self::KEY, []);
            $session->remove(self::KEY);
        } catch (\Throwable) {
            return [];
        }

        return array_values(array_filter(\is_array($pending) ? $pending : [], static fn (mixed $action): bool => \is_string($action) && \in_array($action, self::ACTIONS, true)));
    }
}
