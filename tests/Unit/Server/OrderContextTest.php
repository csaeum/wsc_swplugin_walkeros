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

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Server;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use WSC\WSCPluginSWWalkerOS\Server\OrderContext;

class OrderContextTest extends TestCase
{
    private const AGENT = "Mozilla/5.0 (X11)\r\n";

    private function request(): Request
    {
        $request = Request::create('https://shop.example.com/checkout/order', 'POST', [], [
            'elbDeviceId' => 'dev-123',
            '_fbp' => 'fb.1.123.456',
            '_fbc' => 'fb.1.123.abc',
            '_epik' => 'ep.1',
        ], [], ['REMOTE_ADDR' => '203.0.113.7', 'HTTP_USER_AGENT' => self::AGENT]);

        return $request;
    }

    public function testMarketingKeepsAllIdentifiers(): void
    {
        $context = OrderContext::fromRequest($this->request(), ['analytics' => true, 'marketing' => true, 'consentId' => 'c-1', 'consentTimestamp' => '2026-11-30T17:21:35.443Z'], 1000);

        static::assertSame('dev-123', $context->deviceId);
        static::assertSame('Mozilla/5.0 (X11)', $context->userAgent);
        static::assertSame('203.0.113.7', $context->ip);
        static::assertSame('fb.1.123.456', $context->fbp);
        static::assertSame('ep.1', $context->epik);
        static::assertSame('c-1', $context->consentId);
    }

    public function testSiteUrlIsTheOriginOfTheRequest(): void
    {
        $context = OrderContext::fromRequest($this->request(), ['analytics' => true, 'marketing' => false, 'consentId' => null, 'consentTimestamp' => null], 1000);

        static::assertSame('https://shop.example.com', $context->siteUrl);
        static::assertSame('https://shop.example.com', OrderContext::fromArray($context->toArray())?->siteUrl);
    }

    public function testInvalidStoredSiteUrlIsIgnored(): void
    {
        $base = ['analytics' => true, 'marketing' => false, 'createdAt' => 1];

        static::assertNull(OrderContext::fromArray($base + ['siteUrl' => 'javascript:alert(1)'])?->siteUrl);
        static::assertNull(OrderContext::fromArray($base + ['siteUrl' => 'https://user:pw@shop.example.com'])?->siteUrl);
        static::assertNull(OrderContext::fromArray($base + ['siteUrl' => 'kein-url'])?->siteUrl);
        static::assertSame('https://shop.example.com:8443', OrderContext::fromArray($base + ['siteUrl' => 'https://Shop.Example.com:8443/pfad?x=1'])?->siteUrl);
    }

    public function testAnalyticsOnlyDropsClickIdentifiers(): void
    {
        $context = OrderContext::fromRequest($this->request(), ['analytics' => true, 'marketing' => false, 'consentId' => null, 'consentTimestamp' => null], 1000);

        static::assertSame('dev-123', $context->deviceId);
        static::assertNull($context->fbp);
        static::assertNull($context->fbc);
        static::assertNull($context->epik);
    }

    public function testInvalidCookieValuesAreDropped(): void
    {
        $request = Request::create('/', 'POST', [], ['elbDeviceId' => 'a b;c', '_fbp' => str_repeat('x', 300)], [], ['REMOTE_ADDR' => 'nicht-ip']);
        $context = OrderContext::fromRequest($request, ['analytics' => true, 'marketing' => true, 'consentId' => null, 'consentTimestamp' => null], 1);

        static::assertNull($context->deviceId);
        static::assertNull($context->fbp);
        static::assertNull($context->ip);
    }

    public function testRoundTripThroughArray(): void
    {
        $context = OrderContext::fromRequest($this->request(), ['analytics' => true, 'marketing' => true, 'consentId' => 'c-1', 'consentTimestamp' => null], 1000);
        $copy = OrderContext::fromArray($context->toArray());

        static::assertNotNull($copy);
        static::assertSame($context->toArray(), $copy->toArray());
        static::assertFalse($copy->isSent());
        static::assertTrue($copy->allowsTracking());
    }

    public function testWithSentKeepsOnlyProofAndTime(): void
    {
        $context = OrderContext::fromRequest($this->request(), ['analytics' => true, 'marketing' => true, 'consentId' => 'c-1', 'consentTimestamp' => 't'], 1000);
        $sent = $context->withSent(2000)->toArray();

        static::assertSame(['analytics' => true, 'marketing' => true, 'consentId' => 'c-1', 'consentTimestamp' => 't', 'createdAt' => 1000, 'sentAt' => 2000, 'siteUrl' => 'https://shop.example.com'], $sent);
        static::assertTrue(OrderContext::fromArray($sent)?->isSent() ?? false);
    }

    #[DataProvider('invalidStored')]
    public function testInvalidStoredValueGivesNoContext(mixed $value): void
    {
        static::assertNull(OrderContext::fromArray($value));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidStored(): iterable
    {
        yield 'null' => [null];
        yield 'Text' => ['x'];
        yield 'ohne Marketing' => [['analytics' => true, 'createdAt' => 1]];
        yield 'Text statt bool' => [['analytics' => 'true', 'marketing' => false, 'createdAt' => 1]];
        yield 'ohne Zeit' => [['analytics' => true, 'marketing' => false]];
    }

    public function testExpiredKeepsConsentButDropsIdentifiers(): void
    {
        $context = new OrderContext(true, true, 'c-1', '2026-11-30T17:21:35.443Z', 'dev-1', 'Agent', '203.0.113.7', 'fb', 'fc', 'ep', 1000);

        $expired = $context->withExpired(5000);

        static::assertTrue($expired->isExpired());
        static::assertFalse($expired->isSent());
        static::assertTrue($expired->analytics);
        static::assertTrue($expired->marketing);
        static::assertSame('c-1', $expired->consentId);
        static::assertSame(1000, $expired->createdAt);
        static::assertSame(
            ['analytics' => true, 'marketing' => true, 'consentId' => 'c-1', 'consentTimestamp' => '2026-11-30T17:21:35.443Z', 'createdAt' => 1000, 'expiredAt' => 5000],
            $expired->toArray(),
        );
        static::assertTrue(OrderContext::fromArray($expired->toArray())?->isExpired());
        static::assertFalse($context->isExpired());
    }
}
