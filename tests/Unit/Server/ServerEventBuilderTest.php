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
use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Product\ProductEntity;
use Shopware\Core\Content\Seo\MainCategory\MainCategoryCollection;
use Shopware\Core\Content\Seo\MainCategory\MainCategoryEntity;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;
use WSC\WSCPluginSWWalkerOS\Server\OrderContext;
use WSC\WSCPluginSWWalkerOS\Server\ServerEventBuilder;

require_once __DIR__ . '/OrderFixture.php';

class ServerEventBuilderTest extends TestCase
{
    private function context(bool $analytics, bool $marketing): OrderContext
    {
        return new OrderContext($analytics, $marketing, 'c-1', null, 'dev-1', 'Agent', '203.0.113.7', $marketing ? 'fbp-1' : null, null, null, 1000);
    }

    public function testBuildsOrderCompleteWithNumberAsText(): void
    {
        $event = (new ServerEventBuilder())->build(OrderFixture::order('10000', 'SOMMER'), $this->context(true, false), false, false, 1700000000);

        static::assertNotNull($event);
        static::assertSame('order complete', $event['name']);
        static::assertSame(['id' => '10000', 'value' => 9.9, 'tax' => 1.58, 'shipping' => 0.0, 'currency' => 'EUR', 'coupon' => 'SOMMER', 'discount' => 1.0], $event['data']);
        static::assertCount(1, $event['nested']);
        static::assertSame(['id' => 'WSC-DEMO-005', 'name' => 'Käse "Bergblick" & Co; it\'s', 'price' => 9.9, 'quantity' => 1, 'currency' => 'EUR'], $event['nested'][0]['data']);
        static::assertSame('server', $event['trigger']);
        static::assertSame(1700000000000, $event['timestamp']);
    }

    public function testSourceCarriesTheSiteUrlSoTheStackCanPickTheMatomoSite(): void
    {
        $with = new OrderContext(true, false, 'c-1', null, 'dev-1', 'Agent', '203.0.113.7', null, null, null, 1000, null, null, 'https://shop.example.com');
        $event = (new ServerEventBuilder())->build(OrderFixture::order('10000', null), $with, false, false, 1700000000);

        static::assertNotNull($event);
        static::assertSame(['type' => 'server', 'id' => 'wsc_swplugin_walkeros', 'previous_id' => '', 'url' => 'https://shop.example.com'], $event['source']);

        $without = (new ServerEventBuilder())->build(OrderFixture::order('10000', null), $this->context(true, false), false, false, 1700000000);
        static::assertNotNull($without);
        static::assertArrayNotHasKey('url', $without['source']);
    }

    public function testNoDiscountWithoutPromotionAndCategoryOnlyFromTheMainCategoryOfTheChannel(): void
    {
        static::assertArrayNotHasKey('discount', (new ServerEventBuilder())->build(OrderFixture::order(), $this->context(true, false), false, false, 1)['data'] ?? []);

        $order = OrderFixture::order();
        $other = new MainCategoryEntity();
        $other->setUniqueIdentifier('main-1');
        $other->setSalesChannelId('sc-other');
        $otherCategory = new CategoryEntity();
        $otherCategory->setUniqueIdentifier('cat-1');
        $otherCategory->setName('Andere');
        $other->setCategory($otherCategory);
        $own = new MainCategoryEntity();
        $own->setUniqueIdentifier('main-2');
        $own->setSalesChannelId('sc-1');
        $category = new CategoryEntity();
        $category->setUniqueIdentifier('cat-2');
        $category->setName('Lenkradleder');
        $own->setCategory($category);
        $product = new ProductEntity();
        $product->setUniqueIdentifier('product-1');
        $product->setMainCategories(new MainCategoryCollection([$other, $own]));
        $order->getLineItems()?->first()?->setProduct($product);

        $event = (new ServerEventBuilder())->build($order, $this->context(true, false), false, false, 1);

        static::assertSame('Lenkradleder', $event['nested'][0]['data']['category'] ?? null);
    }

    private function category(string $id, string $name, int $level, string $path): CategoryEntity
    {
        $category = new CategoryEntity();
        $category->setUniqueIdentifier($id);
        $category->setId($id);
        $category->setName($name);
        $category->setLevel($level);
        $category->setPath($path);

        return $category;
    }

    /**
     * @param list<CategoryEntity> $own
     */
    private function categoryOfProduct(array $own, ?string $navigationId = 'nav-1'): ?string
    {
        $order = OrderFixture::order();
        $product = new ProductEntity();
        $product->setUniqueIdentifier('product-1');
        $product->setCategories(new CategoryCollection($own));
        $order->getLineItems()?->first()?->setProduct($product);
        if (null !== $navigationId) {
            $channel = new SalesChannelEntity();
            $channel->setUniqueIdentifier('sc-1');
            $channel->setNavigationCategoryId($navigationId);
            $order->setSalesChannel($channel);
        }

        $event = (new ServerEventBuilder())->build($order, $this->context(true, false), false, false, 1);

        return $event['nested'][0]['data']['category'] ?? null;
    }

    public function testCategoryFallsBackToTheAssignedCategoryInTheNavigationTree(): void
    {
        $inTree = $this->category('cat-a', 'Naturleder', 2, '|nav-1|');
        $elsewhere = $this->category('cat-b', 'Fremder Baum', 1, '|andere-wurzel|');

        static::assertSame('Naturleder', $this->categoryOfProduct([$elsewhere, $inTree]));
    }

    public function testTheChoiceAmongSeveralCategoriesIsStable(): void
    {
        $deep = $this->category('cat-1', 'AAA tief', 3, '|nav-1|x|');
        $b = $this->category('cat-2', 'Bioleder', 2, '|nav-1|');
        $a = $this->category('cat-3', 'Autoleder', 2, '|nav-1|');

        static::assertSame('Autoleder', $this->categoryOfProduct([$deep, $b, $a]));
        static::assertSame('Autoleder', $this->categoryOfProduct([$a, $b, $deep]));
    }

    public function testNoCategoryGivesNoCategoryField(): void
    {
        static::assertNull($this->categoryOfProduct([]));
        static::assertNull($this->categoryOfProduct([$this->category('cat-b', 'Fremder Baum', 1, '|andere-wurzel|')]));
    }

    public function testWithoutLoadedSalesChannelTheTreeIsNotChecked(): void
    {
        static::assertSame('Fremder Baum', $this->categoryOfProduct([$this->category('cat-b', 'Fremder Baum', 1, '|andere-wurzel|')], null));
    }

    public function testVariantIsTheProductNumberAndMissingOptionsAreLeftOut(): void
    {
        $order = OrderFixture::order();
        $order->getLineItems()?->first()?->setPayload([
            'productNumber' => 'WSC-DEMO-020-L-BL',
            'options' => [['group' => 'Größe', 'option' => 'L'], ['group' => 'Farbe', 'option' => 'Blau'], 'kaputt'],
        ]);

        $event = (new ServerEventBuilder())->build($order, $this->context(true, false), false, false, 1);

        static::assertNotNull($event);
        static::assertSame('WSC-DEMO-020-L-BL', $event['nested'][0]['data']['variant']);
        static::assertArrayNotHasKey('variant', (new ServerEventBuilder())->build(OrderFixture::order(), $this->context(true, false), false, false, 1)['nested'][0]['data'] ?? []);
    }

    public function testAnalyticsSendsDeviceIpAndAgentButNoClickIds(): void
    {
        $event = (new ServerEventBuilder())->build(OrderFixture::order(), $this->context(true, false), false, false, 1);

        static::assertEquals((object) ['device' => 'dev-1', 'ip' => '203.0.113.7', 'userAgent' => 'Agent'], $event['user'] ?? null);
        static::assertSame(['analytics' => true, 'marketing' => false, 'ga4' => false, 'meta' => false, 'pinterest' => false, 'metaServer' => false, 'pinterestServer' => false], $event['consent'] ?? null);
    }

    public function testLanguageComesFromTheOrderLocaleAndOnlyWithMatchingData(): void
    {
        $withLanguage = (new ServerEventBuilder())->build(OrderFixture::order(localeCode: 'de-DE'), $this->context(true, false), false, false, 1);
        $withoutMatching = (new ServerEventBuilder())->build(OrderFixture::order(localeCode: 'de-DE'), $this->context(false, true), false, false, 1);
        $broken = (new ServerEventBuilder())->build(OrderFixture::order(localeCode: 'x;y'), $this->context(true, false), false, false, 1);

        static::assertSame('de-DE', $withLanguage['user']->language ?? null);
        static::assertObjectNotHasProperty('language', $withoutMatching['user'] ?? new \stdClass());
        static::assertObjectNotHasProperty('language', $broken['user'] ?? new \stdClass());
    }

    public function testMarketingWithoutServerOptionsSendsNoIpAndAgent(): void
    {
        $event = (new ServerEventBuilder())->build(OrderFixture::order(), $this->context(false, true), false, false, 1);

        static::assertEquals((object) ['device' => 'dev-1', 'fbp' => 'fbp-1'], $event['user'] ?? null);
        static::assertFalse($event['consent']['metaServer'] ?? true);
    }

    public function testMarketingWithMetaServerSendsIpAndAgent(): void
    {
        $event = (new ServerEventBuilder())->build(OrderFixture::order(), $this->context(false, true), true, false, 1);

        static::assertEquals((object) ['device' => 'dev-1', 'ip' => '203.0.113.7', 'userAgent' => 'Agent', 'fbp' => 'fbp-1'], $event['user'] ?? null);
        static::assertTrue($event['consent']['metaServer'] ?? false);
        static::assertFalse($event['consent']['pinterestServer'] ?? true);
    }

    public function testOrderWithoutNumberOrItemsGivesNoEvent(): void
    {
        $noNumber = OrderFixture::order();
        $noNumber->setOrderNumber('');
        static::assertNull((new ServerEventBuilder())->build($noNumber, $this->context(true, false), false, false, 1));

        $noItems = OrderFixture::order();
        $noItems->setLineItems(new \Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection());
        static::assertNull((new ServerEventBuilder())->build($noItems, $this->context(true, false), false, false, 1));
    }
}
