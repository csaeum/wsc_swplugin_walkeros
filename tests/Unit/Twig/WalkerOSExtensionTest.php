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

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Twig;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use WSC\WSCPluginSWWalkerOS\Account\PendingAccountEvents;
use WSC\WSCPluginSWWalkerOS\Service\StorefrontProductCategories;
use WSC\WSCPluginSWWalkerOS\Service\TaggingSettings;
use WSC\WSCPluginSWWalkerOS\Tagging\AttributeBuilder;
use WSC\WSCPluginSWWalkerOS\Twig\WalkerOSExtension;

class WalkerOSExtensionTest extends TestCase
{
    private function extension(bool $enabled, string $walkerUrl = '', ?LoggerInterface $logger = null, ?string $salesChannelId = 'sc-1', ?string $route = null, ?PendingAccountEvents $pending = null): WalkerOSExtension
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->with('WSCPluginSWWalkerOS.config.taggingEnabled', $salesChannelId)->willReturn($enabled);
        $config->method('getString')->with('WSCPluginSWWalkerOS.config.walkerUrl', $salesChannelId)->willReturn($walkerUrl);

        $stack = new RequestStack();
        $request = new Request();
        if (null !== $salesChannelId) {
            $request->attributes->set(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_ID, $salesChannelId);
        }
        if (null !== $route) {
            $request->attributes->set('_route', $route);
        }
        $stack->push($request);

        return new WalkerOSExtension(
            new TaggingSettings($config),
            $stack,
            new AttributeBuilder(),
            $logger ?? $this->createMock(LoggerInterface::class),
            $pending ?? new PendingAccountEvents(new RequestStack()),
        );
    }

    private function categoryExtension(bool $enabled, ?StorefrontProductCategories $categories, bool $withContext = true): WalkerOSExtension
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn($enabled);

        $stack = new RequestStack();
        $request = new Request();
        $request->attributes->set(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_ID, 'sc-1');
        if ($withContext) {
            $channel = new SalesChannelEntity();
            $channel->setUniqueIdentifier('sc-1');
            $channel->setNavigationCategoryId('nav-1');
            $context = $this->createMock(SalesChannelContext::class);
            $context->method('getSalesChannelId')->willReturn('sc-1');
            $context->method('getSalesChannel')->willReturn($channel);
            $context->method('getContext')->willReturn(Context::createDefaultContext());
            $request->attributes->set(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_CONTEXT_OBJECT, $context);
        }
        $stack->push($request);

        return new WalkerOSExtension(new TaggingSettings($config), $stack, new AttributeBuilder(), $this->createMock(LoggerInterface::class), new PendingAccountEvents(new RequestStack()), $categories);
    }

    public function testCategoryOfAProductPassesIdsAndChannelToTheService(): void
    {
        $product = new ProductEntity();
        $product->setUniqueIdentifier('p-1');
        $product->setId('p-1');
        $product->setParentId('parent-1');
        $product->setCategoryIds(['c-1', 'c-2']);

        $service = $this->createMock(StorefrontProductCategories::class);
        $service->expects(static::once())->method('nameOf')
            ->with('p-1', 'parent-1', ['c-1', 'c-2'], 'sc-1', 'nav-1', static::isInstanceOf(Context::class))
            ->willReturn('Zubehör');

        static::assertSame('Zubehör', $this->categoryExtension(true, $service)->category($product));
    }

    public function testCategoryOfALineItemReadsTheIdsFromThePayload(): void
    {
        $item = new class () {
            /** @return array<string, mixed> */
            public function getPayload(): array
            {
                return ['productId' => 'p-9', 'parentId' => null, 'categoryIds' => ['c-9', 5]];
            }
        };

        $service = $this->createMock(StorefrontProductCategories::class);
        $service->expects(static::once())->method('nameOf')->with('p-9', null, ['c-9'], 'sc-1', 'nav-1', static::anything())->willReturn('Leder');

        static::assertSame('Leder', $this->categoryExtension(true, $service)->category($item));
    }

    public function testCategoryIsNullWithoutTaggingContextOrUsableSubject(): void
    {
        $service = $this->createMock(StorefrontProductCategories::class);
        $service->expects(static::never())->method('nameOf');
        $product = new ProductEntity();
        $product->setUniqueIdentifier('p-1');

        static::assertNull($this->categoryExtension(false, $service)->category($product));
        static::assertNull($this->categoryExtension(true, $service, false)->category($product));
        static::assertNull($this->categoryExtension(true, $service)->category('kein Produkt'));
        static::assertNull($this->categoryExtension(true, null)->category($product));
    }

    public function testCategoryFailureNeverBreaksTheTemplate(): void
    {
        $product = new ProductEntity();
        $product->setUniqueIdentifier('p-1');
        $product->setId('p-1');
        $service = $this->createMock(StorefrontProductCategories::class);
        $service->method('nameOf')->willThrowException(new \RuntimeException('db down'));

        static::assertNull($this->categoryExtension(true, $service)->category($product));
    }

    public function testUsesSalesChannelOfTheRequest(): void
    {
        static::assertSame('/walker.js', $this->extension(true, '/walker.js')->walkerUrl());
    }

    public function testNoLoaderOnPagesWithSecretsInTheUrl(): void
    {
        static::assertSame('', $this->extension(true, '/walker.js', null, 'sc-1', 'frontend.account.recover.password.page')->walkerUrl());
        static::assertSame('/walker.js', $this->extension(true, '/walker.js', null, 'sc-1', 'frontend.home.page')->walkerUrl());
    }

    public function testNoLoaderWhenTheMainRequestCarriesAHashEvenAfterAForward(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(true);
        $config->method('getString')->willReturn('/walker.js');

        $stack = new RequestStack();
        $main = Request::create('/newsletter-subscribe', 'GET', ['em' => 'abc', 'hash' => 'def']);
        $main->attributes->set('_route', 'frontend.newsletter.subscribe');
        $forwarded = new Request();
        $forwarded->attributes->set('_route', 'frontend.home.page');
        $stack->push($main);
        $stack->push($forwarded);

        $extension = new WalkerOSExtension(new TaggingSettings($config), $stack, new AttributeBuilder(), $this->createMock(LoggerInterface::class), new PendingAccountEvents(new RequestStack()));

        static::assertSame('', $extension->walkerUrl());
    }

    public function testEmptyWithoutRequest(): void
    {
        $config = $this->createMock(SystemConfigService::class);
        $config->method('getBool')->willReturn(false);
        $extension = new WalkerOSExtension(
            new TaggingSettings($config),
            new RequestStack(),
            new AttributeBuilder(),
            $this->createMock(LoggerInterface::class),
            new PendingAccountEvents(new RequestStack()),
        );

        static::assertSame('', $extension->walkerUrl());
        static::assertSame('', $extension->ga4MeasurementId());
        static::assertSame('', $extension->globals(['language' => 'de-DE']));
    }

    public function testRegistersTheTwigFunctions(): void
    {
        $names = array_map(static fn ($f) => $f->getName(), $this->extension(false)->getFunctions());

        static::assertSame(
            ['wsc_elb_walker_url', 'wsc_elb_ga4_id', 'wsc_elb_page_type', 'wsc_elb_globals', 'wsc_elb_event', 'wsc_elb_content_events', 'wsc_elb_value', 'wsc_elb_globals_value', 'wsc_elb_context', 'wsc_elb_entity', 'wsc_elb_action', 'wsc_elb_category', 'wsc_elb_account'],
            $names,
        );
    }

    public function testAttributesAreRenderedWhenEnabled(): void
    {
        $extension = $this->extension(true);

        static::assertSame('data-elbglobals="language:de-DE;price_basis:gross"', $extension->globals(['language' => 'de-DE', 'price_basis' => 'gross']));
        static::assertSame('language:de-DE;note:a&b', $extension->globalsValue(['language' => 'de-DE', 'note' => 'a&b']));
        static::assertSame('data-elbcontext="list:search"', $extension->context(['list' => 'search']));
        static::assertSame('data-elb="product" data-elb-product="id:SW-1"', $extension->entity('product', ['id' => 'SW-1']));
        static::assertSame('data-elbaction="click:add"', $extension->action('click:add'));
    }

    public function testNothingIsRenderedWhenTaggingIsOff(): void
    {
        $extension = $this->extension(false);

        static::assertSame('', $extension->globals(['language' => 'de-DE']));
        static::assertSame('', $extension->globalsValue(['language' => 'de-DE']));
        static::assertSame('', $extension->context(['list' => 'search']));
        static::assertSame('', $extension->entity('product', ['id' => 'SW-1']));
        static::assertSame('', $extension->action('click:add'));
    }

    public function testInvalidInputIsLoggedAndRendersNothing(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(static::once())->method('warning');

        static::assertSame('', $this->extension(true, '', $logger)->entity('shopping cart'));
    }

    public function testAccountMarkersAreEmittedOnceAndOnlyWithTagging(): void
    {
        $stack = new RequestStack();
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack->push($request);
        $pending = new PendingAccountEvents($stack);
        $pending->add('login');

        $off = $this->extension(false, pending: $pending);
        static::assertSame('', $off->accountMarkers());

        $on = $this->extension(true, pending: $pending);
        $html = $on->accountMarkers();
        static::assertStringContainsString('data-elb="user" data-elb-user="method:password" data-elbaction="load:login"', $html);
        static::assertSame('', $on->accountMarkers());
    }
}
