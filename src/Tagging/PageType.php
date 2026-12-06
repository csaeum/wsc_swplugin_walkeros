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

namespace WSC\WSCPluginSWWalkerOS\Tagging;

/**
 * Seitentyp für das Global "pagetype", abgeleitet aus der aktiven Storefront-Route.
 * Reine Logik ohne Abhängigkeiten. Unbekannte Routen ergeben "other".
 */
final class PageType
{
    private const ROUTES = [
        'frontend.home.page' => 'home',
        'frontend.navigation.page' => 'category',
        'frontend.landing.page' => 'landing',
        'frontend.detail.page' => 'product',
        'frontend.search.page' => 'search',
        'frontend.checkout.cart.page' => 'cart',
        'frontend.checkout.register.page' => 'checkout',
        'frontend.checkout.confirm.page' => 'checkout',
        'frontend.checkout.finish.page' => 'finish',
    ];

    /**
     * Seiten, deren URL ein Geheimnis oder einen Personenbezug trägt (Passwort-Reset, Bestätigungslinks mit
     * Hash der E-Mail-Adresse, Gastbestellung per Code, Gast-Anmeldung). walker.js schickt bei `page view` die
     * Adresse samt Query mit, deshalb wird auf diesen Seiten gar nichts geladen.
     */
    private const SENSITIVE_ROUTES = [
        'frontend.account.recover.password.page',
        'frontend.account.register.mail',
        'frontend.newsletter.subscribe',
        'frontend.account.guest.login.page',
        'frontend.account.order.single.page',
        'frontend.account.order.single.document',
        'frontend.account.order.single.download',
    ];

    /**
     * Query-Parameter, die Shopware für Bestätigungs- und Reset-Links nutzt (hash, em = Hash der E-Mail-Adresse).
     * Gilt auch dann, wenn Shopware intern auf eine andere Seite weiterleitet (etwa bei einem abgelaufenen Link
     * auf die Startseite): Die Adresse im Browser behält dann die Query.
     */
    private const SENSITIVE_QUERY = ['hash', 'em', 'deepLinkCode'];

    public static function isSensitive(?string $route): bool
    {
        return null !== $route && \in_array($route, self::SENSITIVE_ROUTES, true);
    }

    /**
     * @param array<array-key, mixed> $query
     */
    public static function hasSensitiveQuery(array $query): bool
    {
        foreach (self::SENSITIVE_QUERY as $name) {
            if (array_key_exists($name, $query)) {
                return true;
            }
        }

        return false;
    }

    public static function fromRoute(?string $route): string
    {
        if (null === $route || '' === $route) {
            return 'other';
        }

        if (isset(self::ROUTES[$route])) {
            return self::ROUTES[$route];
        }

        if (str_starts_with($route, 'frontend.account.')) {
            return 'account';
        }

        return 'other';
    }
}
