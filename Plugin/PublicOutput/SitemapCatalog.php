<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\PublicOutput;

use Generator;
use KramKit\CatalogPermissions\Model\Policy;
use KramKit\CatalogPermissions\Model\PublicOutput\GuestCatalog;
use Magento\Framework\DataObject;
use Magento\Sitemap\Model\ResourceModel\Catalog\Category;

class SitemapCatalog
{
    public function __construct(private readonly GuestCatalog $catalog)
    {
    }

    public function afterGetCollection(object $subject, array|Generator|false $items, $storeId): array|Generator|false
    {
        if ($items === false) {
            return false;
        }
        $policy = $this->catalog->policy((int)$storeId);
        if (!$policy->hasRules()) {
            return $items;
        }
        if ($items instanceof Generator) {
            return $this->products($items, $policy);
        }

        return $subject instanceof Category
            ? array_filter($items, static fn (DataObject $category): bool => !$policy->categoryHidden((int)$category->getId()))
            : array_filter($items, static fn (DataObject $product): bool => $policy->action((int)$product->getId()) !== 'hide');
    }

    private function products(Generator $items, Policy $policy): Generator
    {
        foreach ($items as $key => $item) {
            // SEO Suite appends vetted manual links, which do not carry an entity ID.
            if (!$item->getId() || $policy->action((int)$item->getId()) !== 'hide') {
                yield $key => $item;
            }
        }
    }
}
