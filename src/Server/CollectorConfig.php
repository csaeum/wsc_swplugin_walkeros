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

/**
 * Adresse und Token des Collectors für den Serverweg. Beides kommt aus der Umgebung (.env.local),
 * nie aus der Administration oder dem Repo. Ohne beides ist der Serverweg aus.
 */
final class CollectorConfig
{
    public function __construct(private readonly string $baseUrl = '', private readonly string $token = '')
    {
    }

    public function isConfigured(): bool
    {
        return null !== $this->endpoint() && '' !== trim($this->token);
    }

    /**
     * Adresse des Pfads /purchase am Collector. null, wenn keine oder keine erlaubte Adresse gesetzt ist:
     * https, oder http nur für lokale Entwicklung (localhost, *.localhost, *.test, *.ddev.site).
     */
    public function endpoint(): ?string
    {
        $url = trim($this->baseUrl);
        $parts = parse_url($url);
        if ('' === $url || !\is_array($parts) || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) {
            return null;
        }

        $host = strtolower($parts['host']);
        $local = 'localhost' === $host || '127.0.0.1' === $host || '[::1]' === $host
            || str_ends_with($host, '.localhost') || str_ends_with($host, '.test') || str_ends_with($host, '.ddev.site');
        $scheme = strtolower($parts['scheme']);
        if ('https' !== $scheme && !('http' === $scheme && $local)) {
            return null;
        }

        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '') . rtrim($parts['path'] ?? '', '/') . '/purchase';
    }

    public function token(): string
    {
        return trim($this->token);
    }
}
