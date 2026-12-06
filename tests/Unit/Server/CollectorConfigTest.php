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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\WSCPluginSWWalkerOS\Server\CollectorConfig;

class CollectorConfigTest extends TestCase
{
    public function testNotConfiguredWithoutUrlOrToken(): void
    {
        static::assertFalse((new CollectorConfig())->isConfigured());
        static::assertFalse((new CollectorConfig('https://collect.example.com', ''))->isConfigured());
        static::assertFalse((new CollectorConfig('', 'secret'))->isConfigured());
    }

    public function testEndpointAppendsPurchasePath(): void
    {
        $config = new CollectorConfig(' https://collect.example.com/ ', ' secret ');

        static::assertTrue($config->isConfigured());
        static::assertSame('https://collect.example.com/purchase', $config->endpoint());
        static::assertSame('secret', $config->token());
        static::assertSame('https://collect.example.com:8443/api/purchase', (new CollectorConfig('https://collect.example.com:8443/api', 't'))->endpoint());
    }

    #[DataProvider('rejectedUrls')]
    public function testRejectsUnsafeUrls(string $url): void
    {
        static::assertNull((new CollectorConfig($url, 'secret'))->endpoint(), $url);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rejectedUrls(): iterable
    {
        yield 'http fuer fremden Host' => ['http://collect.example.com'];
        yield 'ohne Schema' => ['collect.example.com'];
        yield 'andere Schemata' => ['ftp://collect.example.com'];
        yield 'mit Zugangsdaten' => ['https://user:pass@collect.example.com'];
        yield 'mit Query' => ['https://collect.example.com/?a=b'];
        yield 'leer' => [''];
    }

    public function testAllowsHttpForLocalDevelopment(): void
    {
        static::assertSame('http://localhost:8080/purchase', (new CollectorConfig('http://localhost:8080', 't'))->endpoint());
        static::assertSame('http://collect.ddev.site/purchase', (new CollectorConfig('http://collect.ddev.site', 't'))->endpoint());
    }
}
