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

namespace WSC\WSCPluginSWWalkerOS\Service;

use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Seo\MainCategory\MainCategoryCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\ContainsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\MultiFilter;

/**
 * Kategorienamen für die Produktmarker der Storefront (#18). Eine Produktbox kennt nur die IDs ihrer Kategorien,
 * nicht die Namen. Damit eine Seite mit vielen Produkten keine Abfrage je Box auslöst, lädt der Dienst beim ersten
 * Aufruf je Seitenaufruf einmal den Kategoriebaum des Verkaufskanals (nur Namen, Ebene, Pfad) und einmal die
 * Hauptkategorien des Kanals und merkt sie sich. Die Regel selbst steht in {@see ProductCategoryResolver}.
 */
// not final: the Twig extension test doubles it
class StorefrontProductCategories
{
    /** Obergrenze für den Kategoriebaum eines Kanals, schützt vor einem unerwartet riesigen Baum. */
    private const TREE_LIMIT = 2000;

    /** @var array<string, CategoryCollection> Kategoriebaum je Verkaufskanal */
    private array $trees = [];

    /** @var array<string, array<string, string>> Kategorie-ID der Hauptkategorie je Produkt-ID, je Verkaufskanal */
    private array $mains = [];

    /**
     * @param EntityRepository<CategoryCollection>     $categoryRepository
     * @param EntityRepository<MainCategoryCollection> $mainCategoryRepository
     */
    public function __construct(
        private readonly EntityRepository $categoryRepository,
        private readonly EntityRepository $mainCategoryRepository,
        private readonly ProductCategoryResolver $resolver,
    ) {
    }

    /**
     * @param list<string> $categoryIds zugewiesene Kategorien des Produkts (bei einer Variante die geerbten)
     */
    public function nameOf(string $productId, ?string $parentId, array $categoryIds, string $salesChannelId, ?string $navigationCategoryId, Context $context): ?string
    {
        if (null === $navigationCategoryId) {
            return null;
        }

        $tree = $this->tree($salesChannelId, $navigationCategoryId, $context);
        $mains = $this->mains($salesChannelId, $context);

        $mainId = $mains[$productId] ?? (null !== $parentId ? ($mains[$parentId] ?? null) : null);
        $main = null !== $mainId ? $tree->get($mainId) : null;

        $assigned = [];
        foreach ($categoryIds as $id) {
            $category = $tree->get($id);
            if ($category instanceof CategoryEntity) {
                $assigned[] = $category;
            }
        }

        return $this->resolver->pick($main, $assigned, $navigationCategoryId);
    }

    private function tree(string $salesChannelId, string $navigationCategoryId, Context $context): CategoryCollection
    {
        if (!isset($this->trees[$salesChannelId])) {
            $criteria = new Criteria();
            $criteria->setLimit(self::TREE_LIMIT);
            $criteria->addFilter(new MultiFilter(MultiFilter::CONNECTION_OR, [
                new EqualsFilter('id', $navigationCategoryId),
                new ContainsFilter('path', '|' . $navigationCategoryId . '|'),
            ]));
            $this->trees[$salesChannelId] = $this->categoryRepository->search($criteria, $context)->getEntities();
        }

        return $this->trees[$salesChannelId];
    }

    /**
     * @return array<string, string>
     */
    private function mains(string $salesChannelId, Context $context): array
    {
        if (!isset($this->mains[$salesChannelId])) {
            $criteria = new Criteria();
            $criteria->addFilter(new EqualsFilter('salesChannelId', $salesChannelId));

            $mains = $this->mainCategoryRepository->search($criteria, $context)->getEntities();
            $map = [];
            foreach ($mains as $main) {
                $map[$main->getProductId()] = $main->getCategoryId();
            }
            $this->mains[$salesChannelId] = $map;
        }

        return $this->mains[$salesChannelId];
    }
}
