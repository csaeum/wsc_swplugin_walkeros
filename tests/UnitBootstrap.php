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

// Unit-Tests brauchen nur den Autoloader eines Shopware-Projekts (kein Kernel, keine Datenbank).
$autoload = getenv('WSC_AUTOLOAD') ?: '/var/www/html/vendor/autoload.php';
$loader = require $autoload;

$loader->addPsr4('WSC\\WSCPluginSWWalkerOS\\', dirname(__DIR__) . '/src/');
$loader->addPsr4('WSC\\WSCPluginSWWalkerOS\\Tests\\', __DIR__);
