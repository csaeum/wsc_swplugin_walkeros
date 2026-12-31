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

namespace WSC\WSCPluginSWWalkerOS\Service;

use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Einziger Einstiegspunkt für Twig-Funktionen, Blöcke und Subscriber, um zu erfahren, ob das Tagging
 * für einen Verkaufskanal eingeschaltet ist. Standard: aus (siehe config.xml).
 */
class TaggingSettings
{
    public const CONFIG_PREFIX = 'WSCPluginSWWalkerOS.config.';

    /**
     * Schalter pro Ereignis: Schlüssel im Katalog (docs/events.md) => Name in der Konfiguration.
     */
    private const EVENTS = [
        'product_view' => 'eventProductView',
        'list_view' => 'eventListView',
        'product_click' => 'eventProductClick',
        'product_impression' => 'eventProductImpression',
        'search' => 'eventSearch',
        'cart_add' => 'eventCartAdd',
        'cart_remove' => 'eventCartRemove',
        'cart_view' => 'eventCartView',
        'checkout_begin' => 'eventCheckoutBegin',
        'order_start' => 'eventOrderStart',
        'checkout_step' => 'eventCheckoutStep',
        'order_complete' => 'eventOrderComplete',
        'order_complete_server' => 'eventOrderCompleteServer',
        'login' => 'eventLogin',
        'sign_up' => 'eventSignUp',
        'wishlist' => 'eventWishlist',
        'file_download' => 'eventFileDownload',
        'link_outbound' => 'eventLinkOutbound',
        'contact_click' => 'eventContactClick',
        'accordion_toggle' => 'eventAccordionToggle',
        'page_scroll' => 'eventPageScroll',
        'engagement' => 'eventEngagement',
        'video' => 'eventVideo',
        'form_submit' => 'eventFormSubmit',
        'newsletter_signup' => 'eventNewsletterSignup',
        'user_data' => 'eventUserData',
    ];

    /**
     * Ereignisse, die ohne gespeicherten Wert aus sind (Opt-in, enthalten gehashte personenbezogene Daten).
     */
    private const OPT_IN = ['user_data'];

    /**
     * Inhalts-Ereignisse, die das Skript walkeros-content.js sendet (Reihenfolge wie im Katalog).
     */
    public const CONTENT_EVENTS = [
        'file_download', 'link_outbound', 'contact_click', 'accordion_toggle', 'page_scroll', 'engagement',
        'video', 'form_submit', 'newsletter_signup', 'user_data',
    ];

    public function __construct(private readonly SystemConfigService $systemConfig)
    {
    }

    public function isEnabled(?string $salesChannelId = null): bool
    {
        return $this->systemConfig->getBool(self::CONFIG_PREFIX . 'taggingEnabled', $salesChannelId);
    }

    /**
     * Ist das Tagging an und das einzelne Ereignis nicht abgeschaltet? Unbekannte Ereignisse sind aus.
     * Ohne gespeicherten Wert gilt das Ereignis als an (Standard laut config.xml).
     */
    public function isEventEnabled(string $event, ?string $salesChannelId = null): bool
    {
        if (!isset(self::EVENTS[$event]) || !$this->isEnabled($salesChannelId)) {
            return false;
        }

        $value = $this->systemConfig->get(self::CONFIG_PREFIX . self::EVENTS[$event], $salesChannelId);

        if (null === $value) {
            return !\in_array($event, self::OPT_IN, true);
        }

        return (bool) $value;
    }

    /**
     * Schlüssel der eingeschalteten Inhalts-Ereignisse für den Verkaufskanal.
     *
     * @return list<string>
     */
    public function enabledContentEvents(?string $salesChannelId = null): array
    {
        return array_values(array_filter(
            self::CONTENT_EVENTS,
            fn (string $event): bool => $this->isEventEnabled($event, $salesChannelId),
        ));
    }

    /**
     * Zusatzoptionen des Serverwegs (serverMeta, serverPinterest), Standard: aus.
     */
    public function isServerOptionEnabled(string $option, ?string $salesChannelId = null): bool
    {
        if (!\in_array($option, ['serverMeta', 'serverPinterest'], true) || !$this->isEnabled($salesChannelId)) {
            return false;
        }

        return $this->systemConfig->getBool(self::CONFIG_PREFIX . $option, $salesChannelId);
    }

    /**
     * Adresse von walker.js für den Loader. null, wenn das Tagging aus ist, keine Adresse gesetzt
     * ist oder die Adresse nicht erlaubt ist (dann wird nichts geladen).
     */
    public function walkerUrl(?string $salesChannelId = null): ?string
    {
        if (!$this->isEnabled($salesChannelId)) {
            return null;
        }

        try {
            return WalkerUrl::normalize($this->systemConfig->getString(self::CONFIG_PREFIX . 'walkerUrl', $salesChannelId));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * GA4-Mess-ID des Verkaufskanals. null, wenn das Tagging aus ist, keine ID gesetzt ist oder die
     * ID nicht gültig ist (dann wird GA4 nicht bedient).
     */
    public function ga4MeasurementId(?string $salesChannelId = null): ?string
    {
        if (!$this->isEnabled($salesChannelId)) {
            return null;
        }

        try {
            return Ga4MeasurementId::normalize($this->systemConfig->getString(self::CONFIG_PREFIX . 'ga4MeasurementId', $salesChannelId));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
