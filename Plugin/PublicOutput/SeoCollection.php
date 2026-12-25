<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\PublicOutput;

use KramKit\CatalogPermissions\Model\PublicOutput\GuestCatalog;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Store\Model\Store;

class SeoCollection
{
    private bool $llms = false;

    public function __construct(private readonly GuestCatalog $catalog)
    {
    }

    public function aroundGet(object $subject, callable $proceed, Store $store): array
    {
        $previous = $this->llms;
        $this->llms = true;
        try {
            return $proceed($store);
        } finally {
            $this->llms = $previous;
        }
    }

    public function collectingLlms(): bool
    {
        return $this->llms;
    }

    public function afterCategoryCollection(object $subject, AbstractDb $collection, int $storeId): AbstractDb
    {
        return $this->filter($collection, $storeId, true);
    }

    public function afterProductCollection(object $subject, AbstractDb $collection, int $storeId): AbstractDb
    {
        return $this->filter($collection, $storeId, false);
    }

    private function filter(AbstractDb $collection, int $storeId, bool $categories): AbstractDb
    {
        $policy = $this->catalog->policy($storeId);
        // The same collection supplies the HTML directory and the LLMS documents, including optional prices.
        [$include, $ids] = $policy->filter($categories, $this->llms);
        $collection->setFlag('kramkit_permissions_applied', true);
        if ($ids) {
            $collection->getSelect()->where($include ? 'e.entity_id IN (?)' : 'e.entity_id NOT IN (?)', $ids);
        } elseif ($include) {
            $collection->getSelect()->where('1 = 0');
        }
        return $collection;
    }
}
