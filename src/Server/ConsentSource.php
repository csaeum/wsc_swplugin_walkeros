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

namespace WSC\WSCPluginSWWalkerOS\Server;

use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Einwilligungsstand aus dem Cookie-Plugin (wsc_swplugin_cookieorestbida ab 2026.11.7, ConsentReader).
 * Das Plugin kennt dessen Klassen nicht, es ruft den Dienst nur über seine Methoden auf; fehlt das
 * Cookie-Plugin, gibt es keine Einwilligung und der Serverweg sendet nichts.
 */
final class ConsentSource
{
    public function __construct(private readonly ?object $reader = null)
    {
    }

    /**
     * Gleiche Regel wie der Loader im Browser: Analyse = Kategorie analytics und Dienst walkeros nicht
     * abgewählt, Marketing = Kategorie marketing. null, wenn nichts entschieden oder lesbar ist.
     *
     * @return array{analytics: bool, marketing: bool, consentId: ?string, consentTimestamp: ?string}|null
     */
    public function read(Request $request, SalesChannelContext $context): ?array
    {
        if (null === $this->reader || !method_exists($this->reader, 'read')) {
            return null;
        }

        $state = $this->reader->read($request, $context);
        if (!\is_object($state) || !method_exists($state, 'toArray')) {
            return null;
        }

        $data = $state->toArray();
        if (!\is_array($data) || true !== ($data['decided'] ?? null)) {
            return null;
        }

        $categories = \is_array($data['categories'] ?? null) ? $data['categories'] : [];
        $services = \is_array($data['services'] ?? null) ? $data['services'] : [];
        $analytics = true === ($categories['analytics'] ?? false) && false !== ($services['walkeros'] ?? true);
        $marketing = true === ($categories['marketing'] ?? false);

        return [
            'analytics' => $analytics,
            'marketing' => $marketing,
            'consentId' => \is_string($data['consentId'] ?? null) ? $data['consentId'] : null,
            'consentTimestamp' => \is_string($data['consentTimestamp'] ?? null) ? $data['consentTimestamp'] : null,
        ];
    }
}
