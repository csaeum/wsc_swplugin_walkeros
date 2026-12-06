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

namespace WSC\WSCPluginSWWalkerOS\Tests\Unit\Tagging;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\WSCPluginSWWalkerOS\Tagging\AttributeBuilder;

final class AttributeBuilderTest extends TestCase
{
    public function testEntityWithTypedValues(): void
    {
        $html = (new AttributeBuilder())->entity('product', ['id' => 'tee', 'price' => 119.9, 'qty' => 2, 'new' => true, 'skip' => null]);

        self::assertSame('data-elb="product" data-elb-product="id:tee;price:119.9;qty:2;new:true"', $html);
    }

    public function testEntityWithoutDataHasOnlyTheEntityAttribute(): void
    {
        self::assertSame('data-elb="teaser"', (new AttributeBuilder())->entity('teaser'));
    }

    public function testListsBecomeArrays(): void
    {
        $html = (new AttributeBuilder())->entity('product', ['size' => ['s', 'l']]);

        self::assertSame('data-elb="product" data-elb-product="size[]:s;size[]:l"', $html);
    }

    public function testSpecialCharactersCannotBreakTheHtmlOrTheSyntax(): void
    {
        $html = (new AttributeBuilder())->entity('teaser', ['title' => "Käse \"Bergblick\" & Co; it's a\\b\nneu"]);

        // walkerOS escapes ; ' and \, HTML escapes the quotes and the ampersand, the line break becomes a space
        self::assertSame(
            'data-elb="teaser" data-elb-teaser="title:Käse &quot;Bergblick&quot; &amp; Co\; it\&apos;s a\\\\b neu"',
            $html,
        );
        self::assertSame(1, \preg_match('/^data-elb="teaser" data-elb-teaser="[^"]*"$/', $html));
    }

    public function testFloatsAreLocaleIndependent(): void
    {
        $builder = new AttributeBuilder();

        self::assertSame('data-elb="o" data-elb-o="value:1234.5"', $builder->entity('o', ['value' => 1234.5]));
        self::assertSame('data-elb="o" data-elb-o="value:3"', $builder->entity('o', ['value' => 3.0]));
    }

    public function testActions(): void
    {
        $builder = new AttributeBuilder();

        self::assertSame('data-elbaction="click"', $builder->action('click'));
        self::assertSame('data-elbaction="load:view"', $builder->action('load:view'));
        self::assertSame('data-elbaction="scroll(75):read;click:open"', $builder->action('scroll(75):read; click:open'));
    }

    public function testGlobalsAreEmptyWithoutValues(): void
    {
        $builder = new AttributeBuilder();

        self::assertSame('', $builder->globals([]));
        self::assertSame('', $builder->globals(['sales_channel' => null]));
        self::assertSame('data-elbglobals="sales_channel:example;language:de"', $builder->globals(['sales_channel' => 'example', 'language' => 'de']));
    }

    public function testContextIsEmptyWithoutValues(): void
    {
        $builder = new AttributeBuilder();

        self::assertSame('', $builder->context([]));
        self::assertSame('data-elbcontext="list:search;position:3"', $builder->context(['list' => 'search', 'position' => 3]));
    }

    /**
     * @return iterable<string, array{callable(AttributeBuilder): mixed}>
     */
    public static function invalidInput(): iterable
    {
        yield 'entity with space' => [static fn (AttributeBuilder $b) => $b->entity('shopping cart')];
        yield 'entity with quote' => [static fn (AttributeBuilder $b) => $b->entity('a"b')];
        yield 'key with colon' => [static fn (AttributeBuilder $b) => $b->entity('a', ['k:v' => 1])];
        yield 'nested array' => [static fn (AttributeBuilder $b) => $b->entity('a', ['k' => ['x' => 1]])];
        yield 'object value' => [static fn (AttributeBuilder $b) => $b->entity('a', ['k' => new \stdClass()])];
        yield 'infinite number' => [static fn (AttributeBuilder $b) => $b->entity('a', ['k' => \INF])];
        yield 'unknown trigger' => [static fn (AttributeBuilder $b) => $b->action('shake:open')];
        yield 'action with quote' => [static fn (AttributeBuilder $b) => $b->action('click:a"b')];
    }

    /**
     * @param callable(AttributeBuilder): mixed $call
     */
    #[DataProvider('invalidInput')]
    public function testInvalidInputIsRejected(callable $call): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $call(new AttributeBuilder());
    }
}
