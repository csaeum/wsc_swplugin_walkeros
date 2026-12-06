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

namespace WSC\WSCPluginSWWalkerOS\Service;

/**
 * Prüft die Adresse von walker.js aus der Plugin-Konfiguration.
 *
 * Erlaubt sind absolute http(s)-Adressen (eigene Collector-Subdomain) und absolute Pfade auf
 * dem eigenen Host. Alles andere (javascript:, data:, protokollrelative //-Adressen, relative
 * Pfade) wird abgelehnt, weil die Adresse als Skript geladen wird.
 */
final class WalkerUrl
{
    /**
     * @return string|null die bereinigte Adresse, null für „nicht gesetzt“ (leer oder nur Leerzeichen)
     *
     * @throws \InvalidArgumentException bei einer nicht erlaubten Adresse
     */
    public static function normalize(?string $url): ?string
    {
        $url = trim((string) $url);
        if ('' === $url) {
            return null;
        }

        if (!self::isAllowed($url)) {
            throw new \InvalidArgumentException('The walker.js URL must be an absolute http(s) URL or an absolute path.');
        }

        return $url;
    }

    public static function isAllowed(string $url): bool
    {
        if (preg_match('/[\s"\'<>\\\\]/', $url)) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return !str_starts_with($url, '//');
        }

        $parts = parse_url($url);

        return false !== $parts
            && \in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && '' !== ($parts['host'] ?? '');
    }
}
