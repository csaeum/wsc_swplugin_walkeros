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

use Shopware\Core\Checkout\Cart\Price\Struct\CalculatedPrice;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTax;
use Shopware\Core\Checkout\Cart\Tax\Struct\CalculatedTaxCollection;
use Shopware\Core\Checkout\Cart\Tax\Struct\TaxRuleCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\System\Currency\CurrencyEntity;
use Shopware\Core\System\Language\LanguageEntity;
use Shopware\Core\System\Locale\LocaleEntity;

/**
 * Bestellung für die Tests des Serverwegs: 9,90 EUR brutto, 1,58 Steuer, ohne Versand, eine Position.
 */
final class OrderFixture
{
    public static function order(string $number = '10000', ?string $couponCode = null, ?string $localeCode = null): OrderEntity
    {
        $currency = new CurrencyEntity();
        $currency->setId('currency-1');
        $currency->setIsoCode('EUR');

        $product = new OrderLineItemEntity();
        $product->setId('item-1');
        $product->setType('product');
        $product->setLabel('Käse "Bergblick" & Co; it\'s');
        $product->setUnitPrice(9.9);
        $product->setQuantity(1);
        $product->setPayload(['productNumber' => 'WSC-DEMO-005']);
        $items = [$product];

        if (null !== $couponCode) {
            $promotion = new OrderLineItemEntity();
            $promotion->setId('item-2');
            $promotion->setType('promotion');
            $promotion->setLabel('Rabatt');
            $promotion->setUnitPrice(-1.0);
            $promotion->setQuantity(1);
            $promotion->setPayload(['code' => $couponCode]);
            $items[] = $promotion;
        }

        $order = new OrderEntity();
        $order->setId('order-1');
        $order->setSalesChannelId('sc-1');
        $order->setOrderNumber($number);
        $order->setAmountTotal(9.9);
        $order->setCurrency($currency);
        $order->setPrice(new CartPrice(8.32, 9.9, 8.32, new CalculatedTaxCollection([new CalculatedTax(1.58, 19.0, 9.9)]), new TaxRuleCollection(), CartPrice::TAX_STATE_GROSS));
        $order->setShippingCosts(new CalculatedPrice(0.0, 0.0, new CalculatedTaxCollection(), new TaxRuleCollection()));
        $order->setLineItems(new OrderLineItemCollection($items));

        if (null !== $localeCode) {
            $locale = new LocaleEntity();
            $locale->setId('locale-1');
            $locale->setCode($localeCode);
            $language = new LanguageEntity();
            $language->setId('language-1');
            $language->setLocale($locale);
            $order->setLanguage($language);
        }

        return $order;
    }
}
