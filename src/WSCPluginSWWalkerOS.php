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

namespace WSC\WSCPluginSWWalkerOS;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use WSC\WSCPluginSWWalkerOS\Service\TaggingSettings;

class WSCPluginSWWalkerOS extends Plugin
{
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        // "Alle Daten löschen": nur die Plugin-Konfiguration, das Plugin legt keine Tabellen an
        $connection = $this->container?->get(Connection::class);

        if (!$connection instanceof Connection) {
            throw new \RuntimeException('Datenbankverbindung nicht verfuegbar');
        }

        $connection->executeStatement(
            'DELETE FROM system_config WHERE configuration_key LIKE :prefix',
            ['prefix' => TaggingSettings::CONFIG_PREFIX . '%']
        );
    }
}
