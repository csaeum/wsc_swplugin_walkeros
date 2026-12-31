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

/**
 * Prüft die GA4-Mess-ID aus der Plugin-Konfiguration.
 *
 * Die ID reist als Parameter an der Adresse von walker.js, der Stack setzt sie dort ein. Er akzeptiert
 * dieselbe Form (G- plus 4 bis 20 Großbuchstaben oder Ziffern), alles andere wird schon hier abgelehnt.
 */
final class Ga4MeasurementId
{
    private const PATTERN = '/^G-[A-Z0-9]{4,20}$/D';

    /**
     * @return string|null die bereinigte ID in Großbuchstaben, null für „nicht gesetzt“ (leer oder nur Leerzeichen)
     *
     * @throws \InvalidArgumentException bei einer ungültigen ID
     */
    public static function normalize(?string $id): ?string
    {
        $id = strtoupper(trim((string) $id));
        if ('' === $id) {
            return null;
        }

        if (!self::isValid($id)) {
            throw new \InvalidArgumentException('The GA4 measurement ID must look like G-XXXXXXXXXX.');
        }

        return $id;
    }

    public static function isValid(string $id): bool
    {
        return 1 === preg_match(self::PATTERN, $id);
    }
}
