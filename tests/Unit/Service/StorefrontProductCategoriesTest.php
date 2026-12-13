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

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Seo\MainCategory\MainCategoryCollection;
use Shopware\Core\Content\Seo\MainCategory\MainCategoryEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\EntitySearchResult;
use WSC\WSCPluginSWWalkerOS\Service\ProductCategoryResolver;
use WSC\WSCPluginSWWalkerOS\Service\StorefrontProductCategories;

class StorefrontProductCategoriesTest extends TestCase
{
    /** @var MockObject&EntityRepository<CategoryCollection> */
    private MockObject $categoryRepository;

    /** @var MockObject&EntityRepository<MainCategoryCollection> */
    private MockObject $mainRepository;

    private function category(string $id, string $name, int $level, string $path): CategoryEntity
    {
        $category = new CategoryEntity();
        $category->setUniqueIdentifier($id);
        $category->setId($id);
        $category->setName($name);
        $category->setLevel($level);
        $category->setPath($path);

        return $category;
    }

    /**
     * @param list<CategoryEntity>     $tree
     * @param list<MainCategoryEntity> $mains
     */
    private function service(array $tree, array $mains = []): StorefrontProductCategories
    {
        $this->categoryRepository = $this->createMock(EntityRepository::class);
        $this->categoryRepository->method('search')->willReturn(new EntitySearchResult('category', \count($tree), new CategoryCollection($tree), null, new Criteria(), Context::createDefaultContext()));
        $this->mainRepository = $this->createMock(EntityRepository::class);
        $this->mainRepository->method('search')->willReturn(new EntitySearchResult('main_category', \count($mains), new MainCategoryCollection($mains), null, new Criteria(), Context::createDefaultContext()));

        return new StorefrontProductCategories($this->categoryRepository, $this->mainRepository, new ProductCategoryResolver());
    }

    private function main(string $productId, string $categoryId): MainCategoryEntity
    {
        $main = new MainCategoryEntity();
        $main->setUniqueIdentifier($productId . $categoryId);
        $main->setProductId($productId);
        $main->setCategoryId($categoryId);

        return $main;
    }

    public function testPicksTheShallowestAssignedCategoryInTheTree(): void
    {
        $service = $this->service([
            $this->category('c-deep', 'Alpha', 3, '|nav|a|b|'),
            $this->category('c-top', 'Zubehör', 2, '|nav|a|'),
        ]);

        static::assertSame('Zubehör', $service->nameOf('p-1', null, ['c-deep', 'c-top'], 'sc-1', 'nav', Context::createDefaultContext()));
    }

    public function testIgnoresCategoriesOutsideTheTree(): void
    {
        $service = $this->service([$this->category('c-1', 'Innen', 2, '|nav|')]);

        static::assertSame('Innen', $service->nameOf('p-1', null, ['c-other', 'c-1'], 'sc-1', 'nav', Context::createDefaultContext()));
        static::assertNull($service->nameOf('p-2', null, ['c-other'], 'sc-1', 'nav', Context::createDefaultContext()));
    }

    public function testMainCategoryWinsAndAVariantUsesTheOneOfItsParent(): void
    {
        $service = $this->service(
            [$this->category('c-1', 'Normal', 2, '|nav|'), $this->category('c-main', 'Haupt', 4, '|nav|a|b|')],
            [$this->main('parent-1', 'c-main')],
        );

        static::assertSame('Haupt', $service->nameOf('variant-1', 'parent-1', ['c-1'], 'sc-1', 'nav', Context::createDefaultContext()));
    }

    public function testLoadsTreeAndMainCategoriesOncePerChannelNotPerProduct(): void
    {
        $service = $this->service([$this->category('c-1', 'Eins', 2, '|nav|')]);
        $this->categoryRepository->expects(static::once())->method('search');
        $this->mainRepository->expects(static::once())->method('search');

        for ($i = 0; $i < 25; ++$i) {
            $service->nameOf('p-' . $i, null, ['c-1'], 'sc-1', 'nav', Context::createDefaultContext());
        }
    }

    public function testNoNavigationCategoryGivesNothingAndLoadsNothing(): void
    {
        $service = $this->service([$this->category('c-1', 'Eins', 2, '|nav|')]);
        $this->categoryRepository->expects(static::never())->method('search');

        static::assertNull($service->nameOf('p-1', null, ['c-1'], 'sc-1', null, Context::createDefaultContext()));
    }
}
