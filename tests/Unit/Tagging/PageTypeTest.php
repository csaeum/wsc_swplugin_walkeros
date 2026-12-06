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

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Tagging;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\WSCPluginSWWalkerOS\Tagging\PageType;

final class PageTypeTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function routes(): iterable
    {
        yield 'home' => ['frontend.home.page', 'home'];
        yield 'category' => ['frontend.navigation.page', 'category'];
        yield 'landing' => ['frontend.landing.page', 'landing'];
        yield 'product' => ['frontend.detail.page', 'product'];
        yield 'search' => ['frontend.search.page', 'search'];
        yield 'cart' => ['frontend.checkout.cart.page', 'cart'];
        yield 'checkout confirm' => ['frontend.checkout.confirm.page', 'checkout'];
        yield 'checkout register' => ['frontend.checkout.register.page', 'checkout'];
        yield 'finish' => ['frontend.checkout.finish.page', 'finish'];
        yield 'account' => ['frontend.account.order.page', 'account'];
        yield 'unknown' => ['frontend.something.else', 'other'];
        yield 'empty' => ['', 'other'];
        yield 'null' => [null, 'other'];
    }

    #[DataProvider('routes')]
    public function testRouteMapsToPageType(?string $route, string $expected): void
    {
        self::assertSame($expected, PageType::fromRoute($route));
    }

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function sensitiveRoutes(): iterable
    {
        yield 'Passwort-Reset' => ['frontend.account.recover.password.page', true];
        yield 'Registrierung bestaetigen' => ['frontend.account.register.mail', true];
        yield 'Newsletter bestaetigen' => ['frontend.newsletter.subscribe', true];
        yield 'Gast-Anmeldung' => ['frontend.account.guest.login.page', true];
        yield 'Gastbestellung per Code' => ['frontend.account.order.single.page', true];
        yield 'Startseite' => ['frontend.home.page', false];
        yield 'Danke-Seite' => ['frontend.checkout.finish.page', false];
        yield 'leer' => ['', false];
        yield 'null' => [null, false];
    }

    #[DataProvider('sensitiveRoutes')]
    public function testSensitiveRoutes(?string $route, bool $expected): void
    {
        self::assertSame($expected, PageType::isSensitive($route));
    }

    public function testSensitiveQuery(): void
    {
        self::assertTrue(PageType::hasSensitiveQuery(['hash' => 'x']));
        self::assertTrue(PageType::hasSensitiveQuery(['a' => '1', 'em' => 'x']));
        self::assertTrue(PageType::hasSensitiveQuery(['deepLinkCode' => 'x']));
        self::assertFalse(PageType::hasSensitiveQuery(['search' => 'hash', 'order' => 'name']));
        self::assertFalse(PageType::hasSensitiveQuery([]));
    }
}
