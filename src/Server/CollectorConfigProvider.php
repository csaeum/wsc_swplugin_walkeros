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

use Shopware\Core\System\SystemConfig\SystemConfigService;
use WSC\WSCPluginSWWalkerOS\Service\TaggingSettings;

/**
 * Collector-Angaben des Serverwegs je Verkaufskanal. Reihenfolge: Plugin-Feld (`serverCollectorUrl`,
 * `serverPurchaseToken`), bei der Adresse sonst die Adresse von `walkerUrl` (gleiche Collector-Subdomain wie im
 * Browser), zuletzt die Umgebungsvariablen als Rückfall. Der Token steht nie in Logs.
 */
final class CollectorConfigProvider
{
    public function __construct(
        private readonly SystemConfigService $systemConfig,
        private readonly TaggingSettings $settings,
        private readonly ?string $envUrl = null,
        private readonly ?string $envToken = null,
    ) {
    }

    public function forChannel(?string $salesChannelId = null): CollectorConfig
    {
        $url = trim($this->systemConfig->getString(TaggingSettings::CONFIG_PREFIX . 'serverCollectorUrl', $salesChannelId));
        if ('' === $url) {
            $url = $this->originOf($this->settings->walkerUrl($salesChannelId));
        }
        if ('' === $url) {
            $url = (string) $this->envUrl;
        }

        $token = trim($this->systemConfig->getString(TaggingSettings::CONFIG_PREFIX . 'serverPurchaseToken', $salesChannelId));
        if ('' === $token) {
            $token = (string) $this->envToken;
        }

        return new CollectorConfig($url, $token);
    }

    /**
     * Schema, Host und Port einer absoluten walker.js-Adresse. Leer bei einem Pfad oder ohne Adresse.
     */
    private function originOf(?string $walkerUrl): string
    {
        $parts = null === $walkerUrl ? false : parse_url($walkerUrl);
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return '';
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }
}
