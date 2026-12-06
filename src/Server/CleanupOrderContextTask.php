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

use Shopware\Core\Framework\MessageQueue\ScheduledTask\ScheduledTask;

/**
 * Täglich: löscht Geräte-, Browser-, IP- und Klick-Angaben aus Bestellungen, die nie auf „bezahlt“ gingen
 * (siehe CleanupOrderContextTaskHandler).
 */
class CleanupOrderContextTask extends ScheduledTask
{
    public static function getTaskName(): string
    {
        return 'wsc_walkeros.cleanup_order_context';
    }

    public static function getDefaultInterval(): int
    {
        return self::DAILY;
    }

    public static function shouldRescheduleOnFailure(): bool
    {
        return true;
    }
}
