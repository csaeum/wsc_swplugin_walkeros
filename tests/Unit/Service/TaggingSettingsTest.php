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

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use WSC\WSCPluginSWWalkerOS\Service\TaggingSettings;

class TaggingSettingsTest extends TestCase
{
    public function testIsDisabledByDefault(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(false);

        static::assertFalse((new TaggingSettings($config))->isEnabled());
    }

    public function testReadsSwitchForSalesChannel(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->expects(static::once())
            ->method('getBool')
            ->with('WSCPluginSWWalkerOS.config.taggingEnabled', 'sales-channel-id')
            ->willReturn(true);

        static::assertTrue((new TaggingSettings($config))->isEnabled('sales-channel-id'));
    }

    public function testWalkerUrlIsNullWhenTaggingIsOff(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(false);
        $config->expects(static::never())->method('getString');

        static::assertNull((new TaggingSettings($config))->walkerUrl());
    }

    public function testWalkerUrlIsReturnedWhenEnabled(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(true);
        $config->method('getString')
            ->with('WSCPluginSWWalkerOS.config.walkerUrl', 'sc')
            ->willReturn(' https://collect.example.com/walker.js ');

        static::assertSame('https://collect.example.com/walker.js', (new TaggingSettings($config))->walkerUrl('sc'));
    }

    public function testEmptyOrInvalidWalkerUrlIsNull(): void
    {
        foreach (['', '   ', 'javascript:alert(1)', '//evil.example.com/x.js'] as $value) {
            $config = $this->createMock(SystemConfigService::class);
            $config->method('getBool')->willReturn(true);
            $config->method('getString')->willReturn($value);

            static::assertNull((new TaggingSettings($config))->walkerUrl(), $value);
        }
    }

    public function testGa4MeasurementIdPerSalesChannel(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(true);
        $config->method('getString')
            ->with('WSCPluginSWWalkerOS.config.ga4MeasurementId', 'sc')
            ->willReturn(' g-abcd1234 ');

        static::assertSame('G-ABCD1234', (new TaggingSettings($config))->ga4MeasurementId('sc'));
    }

    public function testGa4MeasurementIdIsNullWhenInvalidOrTaggingOff(): void
    {
        foreach ([[true, ''], [true, 'UA-1'], [false, 'G-ABCD1234']] as [$enabled, $value]) {
            $config = $this->createMock(SystemConfigService::class);
            $config->method('getBool')->willReturn($enabled);
            $config->method('getString')->willReturn($value);

            static::assertNull((new TaggingSettings($config))->ga4MeasurementId('sc'), $value);
        }
    }

    public function testEventNeedsTaggingAndDefaultsToOn(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(true);
        $config->method('get')->willReturn(null);

        $settings = new TaggingSettings($config);
        static::assertTrue($settings->isEventEnabled('product_view', 'sc'));
        static::assertFalse($settings->isEventEnabled('unknown_event', 'sc'));
        foreach (['cart_add', 'cart_remove', 'cart_view', 'checkout_begin', 'order_start', 'checkout_step', 'order_complete', 'order_complete_server', 'login', 'sign_up', 'wishlist', 'product_impression'] as $event) {
            static::assertTrue($settings->isEventEnabled($event, 'sc'), $event);
        }
    }

    public function testEventCanBeSwitchedOff(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(true);
        $config->method('get')->with('WSCPluginSWWalkerOS.config.eventProductClick', 'sc')->willReturn(false);

        static::assertFalse((new TaggingSettings($config))->isEventEnabled('product_click', 'sc'));
    }

    public function testEventIsOffWhenTaggingIsOff(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(false);
        $config->expects(static::never())->method('get');

        static::assertFalse((new TaggingSettings($config))->isEventEnabled('product_view', 'sc'));
    }

    public function testServerOptionsDefaultToOffAndNeedTagging(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturnMap([
            ['WSCPluginSWWalkerOS.config.taggingEnabled', 'sc', true],
            ['WSCPluginSWWalkerOS.config.serverMeta', 'sc', true],
            ['WSCPluginSWWalkerOS.config.serverPinterest', 'sc', false],
        ]);

        $settings = new TaggingSettings($config);
        static::assertTrue($settings->isServerOptionEnabled('serverMeta', 'sc'));
        static::assertFalse($settings->isServerOptionEnabled('serverPinterest', 'sc'));
        static::assertFalse($settings->isServerOptionEnabled('unknown', 'sc'));
    }

    public function testUserDataIsOffWithoutStoredValueOthersAreOn(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(true);
        $config->method('get')->willReturn(null);

        $settings = new TaggingSettings($config);
        static::assertFalse($settings->isEventEnabled('user_data', 'sc'));
        static::assertSame(
            ['file_download', 'link_outbound', 'contact_click', 'accordion_toggle', 'page_scroll', 'engagement', 'video', 'form_submit', 'newsletter_signup'],
            $settings->enabledContentEvents('sc'),
        );
    }

    public function testUserDataCanBeSwitchedOnAndContentEventsOff(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(true);
        $config->method('get')->willReturnCallback(
            static fn (string $key): ?bool => match ($key) {
                'WSCPluginSWWalkerOS.config.eventUserData' => true,
                'WSCPluginSWWalkerOS.config.eventVideo' => false,
                default => null,
            },
        );

        $events = (new TaggingSettings($config))->enabledContentEvents();
        static::assertContains('user_data', $events);
        static::assertNotContains('video', $events);
    }

    public function testNoContentEventsWhenTaggingIsOff(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(false);

        static::assertSame([], (new TaggingSettings($config))->enabledContentEvents());
    }
}
