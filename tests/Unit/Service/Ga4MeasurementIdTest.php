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

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\WSCPluginSWWalkerOS\Service\Ga4MeasurementId;

class Ga4MeasurementIdTest extends TestCase
{
    public function testValidIdIsTrimmedAndUppercased(): void
    {
        static::assertSame('G-AB12CD34', Ga4MeasurementId::normalize(' g-ab12cd34 '));
    }

    public function testEmptyIsNull(): void
    {
        static::assertNull(Ga4MeasurementId::normalize(null));
        static::assertNull(Ga4MeasurementId::normalize('   '));
    }

    /**
     * @return iterable<array{string}>
     */
    public static function invalidIds(): iterable
    {
        yield ['UA-12345-1'];
        yield ['G-AB1'];
        yield ['G-' . str_repeat('A', 21)];
        yield ['G-ABCD&x=1'];
        yield ['G-ABCD" onload="x'];
    }

    #[DataProvider('invalidIds')]
    public function testInvalidIdThrows(string $id): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Ga4MeasurementId::normalize($id);
    }
}
