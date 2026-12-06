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

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\WSCPluginSWWalkerOS\Service\WalkerUrl;

final class WalkerUrlTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function allowed(): iterable
    {
        yield 'https' => ['https://collect.example.com/walker.js'];
        yield 'http (local)' => ['http://collect.example.com/walker.js'];
        yield 'with query' => ['https://collect.example.com/walker.js?v=4'];
        yield 'absolute path' => ['/walker.js'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejected(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'data' => ['data:text/javascript,alert(1)'];
        yield 'protocol relative' => ['//collect.example.com/walker.js'];
        yield 'relative path' => ['walker.js'];
        yield 'without host' => ['https:///walker.js'];
        yield 'quote' => ['https://collect.example.com/walker.js"onload="x'];
        yield 'space' => ['https://collect.example.com/walker .js'];
        yield 'backslash' => ['https://collect.example.com/walker\\.js'];
    }

    #[DataProvider('allowed')]
    public function testAllowedUrlsAreKept(string $url): void
    {
        self::assertSame($url, WalkerUrl::normalize('  ' . $url . ' '));
    }

    #[DataProvider('rejected')]
    public function testUnsafeUrlsAreRejected(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WalkerUrl::normalize($url);
    }

    public function testEmptyMeansNotSet(): void
    {
        self::assertNull(WalkerUrl::normalize(null));
        self::assertNull(WalkerUrl::normalize('   '));
    }
}
