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

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Account;

use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use WSC\WSCPluginSWWalkerOS\Account\PendingAccountEvents;

class PendingAccountEventsTest extends TestCase
{
    private function pending(bool $withSession = true): PendingAccountEvents
    {
        $stack = new RequestStack();
        $request = new Request();
        if ($withSession) {
            $request->setSession(new Session(new MockArraySessionStorage()));
        }
        $stack->push($request);

        return new PendingAccountEvents($stack);
    }

    public function testEntryIsConsumedExactlyOnce(): void
    {
        $pending = $this->pending();
        $pending->add('login');
        $pending->add('login');

        static::assertSame(['login'], $pending->consume());
        static::assertSame([], $pending->consume());
    }

    public function testUnknownActionIsIgnored(): void
    {
        $pending = $this->pending();
        $pending->add('delete');

        static::assertSame([], $pending->consume());
    }

    public function testWithoutSessionNothingBreaks(): void
    {
        $pending = $this->pending(false);
        $pending->add('login');

        static::assertSame([], $pending->consume());
    }

    public function testRegistrationSwallowsTheAutomaticLogin(): void
    {
        $first = $this->pending();
        $first->add('login');
        $first->add('signup');
        static::assertSame(['signup'], $first->consume());

        $second = $this->pending();
        $second->add('signup');
        $second->add('login');
        static::assertSame(['signup'], $second->consume());
    }
}
