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

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Server;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\StateMachine\Aggregation\StateMachineState\StateMachineStateEntity;
use Shopware\Core\System\StateMachine\Event\StateMachineStateChangeEvent;
use Shopware\Core\System\StateMachine\StateMachineEntity;
use Shopware\Core\System\StateMachine\Transition;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use WSC\WSCPluginSWWalkerOS\Server\CollectorConfig;
use WSC\WSCPluginSWWalkerOS\Server\PaidSubscriber;
use WSC\WSCPluginSWWalkerOS\Server\SendOrderComplete;

class PaidSubscriberTest extends TestCase
{
    /**
     * Wie in Shopware: das Event hat keinen Verkaufskanal (getSalesChannelId() wirft beim Lesen).
     */
    private function event(string $side, string $next): StateMachineStateChangeEvent
    {
        $machine = new StateMachineEntity();
        $machine->setId('m');
        $machine->setTechnicalName('order_transaction.state');
        $from = new StateMachineStateEntity();
        $from->setId('f');
        $from->setTechnicalName('open');
        $to = new StateMachineStateEntity();
        $to->setId('t');
        $to->setTechnicalName($next);

        return new StateMachineStateChangeEvent(Context::createCLIContext(), $side, new Transition('order_transaction', 'tx-1', 'paid', 'stateId'), $machine, $from, $to);
    }

    private function subscriber(MessageBusInterface $bus, bool $configured = true): PaidSubscriber
    {
        return new PaidSubscriber($configured ? new CollectorConfig('https://collect.example.com', 'secret') : new CollectorConfig(), $bus, new NullLogger());
    }

    public function testQueuesOnceWhenPaymentBecomesPaid(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(static::once())->method('dispatch')
            ->with(static::callback(static fn (object $message): bool => $message instanceof SendOrderComplete && 'tx-1' === $message->orderTransactionId))
            ->willReturn(new Envelope(new \stdClass()));

        $subscriber = $this->subscriber($bus);
        $subscriber->onStateChanged($this->event(StateMachineStateChangeEvent::STATE_MACHINE_TRANSITION_SIDE_LEAVE, 'paid'));
        $subscriber->onStateChanged($this->event(StateMachineStateChangeEvent::STATE_MACHINE_TRANSITION_SIDE_ENTER, 'paid'));
    }

    public function testIgnoresOtherStatesAndMissingCollectorSettings(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(static::never())->method('dispatch');

        $this->subscriber($bus)->onStateChanged($this->event(StateMachineStateChangeEvent::STATE_MACHINE_TRANSITION_SIDE_ENTER, 'authorized'));
        $this->subscriber($bus, false)->onStateChanged($this->event(StateMachineStateChangeEvent::STATE_MACHINE_TRANSITION_SIDE_ENTER, 'paid'));
    }

    public function testQueueErrorDoesNotBreakTheStateChange(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new \RuntimeException('Queue weg'));

        $this->subscriber($bus)->onStateChanged($this->event(StateMachineStateChangeEvent::STATE_MACHINE_TRANSITION_SIDE_ENTER, 'paid'));

        $this->addToAssertionCount(1);
    }
}
