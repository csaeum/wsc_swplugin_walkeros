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

use Shopware\Core\Content\Category\CategoryEntity;
use Shopware\Core\Content\Product\ProductEntity;

/**
 * Bestimmt den Kategorienamen eines Produkts für die Ereignisse (Matomo zeigt ihn als itemCategory, #17, #18).
 * Eine Regel für Serverweg und Storefront: Hauptkategorie des Verkaufskanals, sonst die zugewiesene Kategorie
 * (eine Variante erbt die des Elternprodukts) im Navigationsbaum des Kanals, kleinste Ebene zuerst, dann nach Name.
 * Das Produkt muss mit den Kategorien geladen sein; der Dienst lädt selbst nichts.
 */
final class ProductCategoryResolver
{
    /**
     * @return string|null Name der Kategorie, null wenn das Produkt keine passende hat
     */
    public function nameOf(?ProductEntity $product, string $salesChannelId, ?string $navigationCategoryId): ?string
    {
        $main = null;
        foreach ($product?->getMainCategories() ?? [] as $entry) {
            if ($entry->getSalesChannelId() !== $salesChannelId) {
                continue;
            }

            // getVars() only holds loaded properties, so a category that was not loaded gives null instead of an error
            $category = $entry->getVars()['category'] ?? null;
            if ($category instanceof CategoryEntity && null !== $this->categoryName($category)) {
                $main = $category;
                break;
            }
        }

        // the reader inherits the categories of the parent product for a variant without categories of its own
        return $this->pick($main, $product?->getCategories() ?? [], $navigationCategoryId);
    }

    /**
     * Die Regel auf bereits gefundenen Kategorien: die Hauptkategorie, sonst die zugewiesene im Navigationsbaum
     * (kleinste Ebene, dann Name).
     *
     * @param iterable<CategoryEntity> $assigned
     */
    public function pick(?CategoryEntity $main, iterable $assigned, ?string $navigationCategoryId): ?string
    {
        $name = null !== $main ? $this->categoryName($main) : null;
        if (null !== $name) {
            return $name;
        }

        $candidates = [];
        foreach ($assigned as $category) {
            if (null !== $navigationCategoryId && !$this->isInTree($category, $navigationCategoryId)) {
                continue;
            }
            $name = $this->categoryName($category);
            if (null !== $name) {
                $candidates[] = [$category->getLevel(), $name];
            }
        }
        if ([] === $candidates) {
            return null;
        }

        // the same product always gets the same category: shallowest level first, then by name
        usort($candidates, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return $candidates[0][1];
    }

    private function isInTree(CategoryEntity $category, string $rootId): bool
    {
        return $category->getId() === $rootId || str_contains((string) $category->getPath(), '|' . $rootId . '|');
    }

    private function categoryName(CategoryEntity $category): ?string
    {
        $name = $category->getTranslated()['name'] ?? $category->getName();

        return \is_string($name) && '' !== $name ? $name : null;
    }
}
