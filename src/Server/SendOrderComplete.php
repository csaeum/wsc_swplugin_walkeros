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

use Shopware\Core\Framework\MessageQueue\AsyncMessageInterface;

/**
 * Auftrag an die Message Queue: das Event `order complete` für die Zahlung (order_transaction) senden.
 */
final class SendOrderComplete implements AsyncMessageInterface
{
    public function __construct(public readonly string $orderTransactionId)
    {
    }
}
