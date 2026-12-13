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

namespace WSC\WSCPluginSWWalkerOS\Server;

use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Category\CategoryEntity;

/**
 * Baut das Server-Event `order complete` im Format des walkerOS-Collectors. Die Felder sind dieselben wie
 * im Browser-Event (docs/events.md); die Bestellnummer geht als Text, weil der Collector-Pfad /purchase
 * nur Text als id annimmt. Keine Namen, E-Mail-Adressen oder Anschriften.
 */
final class ServerEventBuilder
{
    /**
     * Leere Angaben sind Objekte, damit sie im JSON {} werden (walkerOS erwartet Records, keine Listen).
     *
     * @return array<string, mixed>|null null, wenn die Bestellung keine Nummer oder keine Positionen hat
     */
    public function build(OrderEntity $order, OrderContext $context, bool $metaServer, bool $pinterestServer, int $now, string $action = 'complete'): ?array
    {
        $number = $order->getOrderNumber();
        $currency = $order->getCurrency()?->getIsoCode();
        if (null === $number || '' === $number || null === $currency) {
            return null;
        }

        $nested = [];
        $coupon = null;
        $discount = 0.0;
        foreach ($order->getLineItems() ?? [] as $item) {
            $payload = $item->getPayload() ?? [];
            if ('promotion' === $item->getType() && null === $coupon && \is_string($payload['code'] ?? null)) {
                $coupon = $payload['code'];
            }
            if (\in_array($item->getType(), ['promotion', 'discount'], true)) {
                $discount += max(0.0, -($item->getUnitPrice() * $item->getQuantity()));
            }

            if ('product' !== $item->getType()) {
                continue;
            }
            $nested[] = [
                'entity' => 'product',
                'data' => $this->clean([
                    'id' => $payload['productNumber'] ?? null,
                    'name' => $item->getLabel(),
                    'price' => round($item->getUnitPrice(), 2),
                    'quantity' => $item->getQuantity(),
                    'currency' => $currency,
                    'variant' => $this->variantOf($payload),
                    'category' => $this->categoryOf($item, $order->getSalesChannelId()),
                ]),
                'nested' => [],
                'context' => new \stdClass(),
            ];
        }
        if ([] === $nested) {
            return null;
        }

        $marketing = $context->marketing;
        // IP-Adresse und Browser-String gehen mit Analyse-Einwilligung (Matomo verwirft Hits ohne Browser-String)
        // oder mit Marketing-Einwilligung, wenn Meta oder Pinterest serverseitig eingeschaltet sind.
        $matching = $context->analytics || ($marketing && ($metaServer || $pinterestServer));

        $user = $this->clean([
            'device' => $context->deviceId,
            'ip' => $matching ? $context->ip : null,
            'userAgent' => $matching ? $context->userAgent : null,
            'language' => $matching ? $this->languageOf($order) : null,
            'fbp' => $marketing ? $context->fbp : null,
            'fbc' => $marketing ? $context->fbc : null,
            'epik' => $marketing ? $context->epik : null,
        ]);

        return [
            'name' => 'order ' . $action,
            'data' => $this->clean([
                'id' => (string) $number,
                'value' => round($order->getAmountTotal(), 2),
                'tax' => round($order->getPrice()->getCalculatedTaxes()->getAmount(), 2),
                'shipping' => round($order->getShippingCosts()->getTotalPrice(), 2),
                'currency' => $currency,
                'coupon' => $coupon,
                'discount' => $discount > 0.0 ? round($discount, 2) : null,
            ]),
            'nested' => $nested,
            'context' => new \stdClass(),
            'globals' => new \stdClass(),
            'custom' => new \stdClass(),
            'user' => (object) $user,
            'consent' => [
                'analytics' => $context->analytics,
                'marketing' => $marketing,
                'ga4' => false,
                'meta' => false,
                'pinterest' => false,
                'metaServer' => $marketing && $metaServer,
                'pinterestServer' => $marketing && $pinterestServer,
            ],
            'trigger' => 'server',
            'entity' => 'order',
            'action' => $action,
            'timestamp' => $now * 1000,
            'source' => array_filter(['type' => 'server', 'id' => 'wsc_swplugin_walkeros', 'previous_id' => '', 'url' => $context->siteUrl], static fn (?string $value): bool => null !== $value),
        ];
    }

    /**
     * The language of the order as a tag for Matomo ("de-DE"), so a purchase that opens a visit of its own still has
     * a language. Nothing for a value that is not a plain locale code.
     */
    private function languageOf(OrderEntity $order): ?string
    {
        $code = $order->getLanguage()?->getLocale()?->getCode();

        return \is_string($code) && 1 === preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,4})?$/', $code) ? $code : null;
    }

    /**
     * Name of the main category of the product in the sales channel of the order (the same value Matomo shows as the
     * item category). Null when the product has none or was deleted since the order.
     */
    private function categoryOf(OrderLineItemEntity $item, string $salesChannelId): ?string
    {
        foreach ($item->getProduct()?->getMainCategories() ?? [] as $main) {
            if ($main->getSalesChannelId() !== $salesChannelId) {
                continue;
            }

            // getVars() only holds loaded properties, so a category that was not loaded gives null instead of an error
            $category = $main->getVars()['category'] ?? null;
            $name = $category instanceof CategoryEntity ? ($category->getTranslated()['name'] ?? $category->getName()) : null;

            return \is_string($name) && '' !== $name ? $name : null;
        }

        return null;
    }

    /**
     * Code of the variant (its product number, same as in the storefront markers), null for a product without options.
     *
     * @param array<string, mixed> $payload
     */
    private function variantOf(array $payload): ?string
    {
        $hasOption = false;
        foreach (\is_array($payload['options'] ?? null) ? $payload['options'] : [] as $option) {
            if (\is_array($option) && \is_string($option['option'] ?? null) && '' !== $option['option']) {
                $hasOption = true;
                break;
            }
        }
        $number = $payload['productNumber'] ?? null;

        return $hasOption && \is_string($number) && '' !== $number ? $number : null;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function clean(array $data): array
    {
        return array_filter($data, static fn (mixed $value): bool => null !== $value && '' !== $value);
    }
}
