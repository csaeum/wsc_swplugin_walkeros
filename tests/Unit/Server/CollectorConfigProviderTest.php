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

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Server;

use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use WSC\WSCPluginSWWalkerOS\Server\CollectorConfigProvider;
use WSC\WSCPluginSWWalkerOS\Service\TaggingSettings;

class CollectorConfigProviderTest extends TestCase
{
    /**
     * @param array<string, mixed> $values Plugin-Felder ohne Präfix
     */
    private function provider(array $values, ?string $envUrl = null, ?string $envToken = null): CollectorConfigProvider
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(true);
        $config->method('getString')->willReturnCallback(static fn (string $key): string => (string) ($values[substr($key, \strlen(TaggingSettings::CONFIG_PREFIX))] ?? ''));

        return new CollectorConfigProvider($config, new TaggingSettings($config), $envUrl, $envToken);
    }

    public function testFieldsWinOverEverythingElse(): void
    {
        $collector = $this->provider(
            ['serverCollectorUrl' => 'https://collect.example.com', 'serverPurchaseToken' => ' field-token ', 'walkerUrl' => 'https://other.example.com/walker.js'],
            'https://env.example.com',
            'env-token',
        )->forChannel('sc-1');

        static::assertSame('https://collect.example.com/purchase', $collector->endpoint());
        static::assertSame('field-token', $collector->token());
        static::assertTrue($collector->isConfigured());
    }

    public function testAddressFallsBackToTheHostOfWalkerUrl(): void
    {
        $collector = $this->provider(['serverPurchaseToken' => 't', 'walkerUrl' => 'https://hulk.example.com:8443/walker.js'], 'https://env.example.com')->forChannel('sc-1');

        static::assertSame('https://hulk.example.com:8443/purchase', $collector->endpoint());
    }

    public function testRelativeWalkerUrlLeavesTheEnvironmentAsFallback(): void
    {
        $collector = $this->provider(['walkerUrl' => '/walker.js'], 'https://env.example.com', 'env-token')->forChannel(null);

        static::assertSame('https://env.example.com/purchase', $collector->endpoint());
        static::assertSame('env-token', $collector->token());
    }

    public function testNothingConfiguredMeansNotConfigured(): void
    {
        static::assertFalse($this->provider([])->forChannel('sc-1')->isConfigured());
        static::assertFalse($this->provider(['serverCollectorUrl' => 'https://collect.example.com'])->forChannel('sc-1')->isConfigured());
        static::assertFalse($this->provider(['serverPurchaseToken' => 'x'])->forChannel('sc-1')->isConfigured());
    }

    public function testInsecureAddressIsNotAccepted(): void
    {
        $collector = $this->provider(['serverCollectorUrl' => 'http://collect.example.com', 'serverPurchaseToken' => 'x'])->forChannel('sc-1');

        static::assertNull($collector->endpoint());
        static::assertFalse($collector->isConfigured());
    }
}
