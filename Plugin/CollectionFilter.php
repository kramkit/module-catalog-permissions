<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Model\ResourceModel\Category\Collection as Categories;
use Magento\Catalog\Model\ResourceModel\Product\Collection as Products;
use Magento\Framework\DB\Select;
use Magento\Wishlist\Model\ResourceModel\Item\Collection as Wishlist;

class CollectionFilter
{
    public function __construct(private readonly Access $access)
    {
    }

    public function beforeLoad(Products|Categories|Wishlist $subject): void
    {
        $this->apply($subject);
    }

    public function beforeGetSize(Products|Categories|Wishlist $subject): void
    {
        $this->apply($subject);
    }

    public function beforeGetSelectCountSql(Products|Categories|Wishlist $subject): void
    {
        $this->apply($subject);
    }

    public function beforeGetAllIds(Products|Categories|Wishlist $subject): void
    {
        $this->apply($subject);
    }

    public function afterGetProductsByListId(Products $subject, array $ids): array
    {
        return array_values(array_filter($ids, fn ($id): bool => $this->access->visible((int)$id)));
    }

    private function apply(Products|Categories|Wishlist $collection): void
    {
        if ($collection->isLoaded() || $collection->getFlag('kramkit_permissions_applied')) {
            return;
        }
        [$include, $ids] = $this->access->filter($collection instanceof Categories);
        if (!$include && !$ids) {
            return;
        }
        $select = $collection->getSelect();
        // CategoryTree and extension filters can append a top-level OR. Constrain the entire expression.
        $where = $select->getPart(Select::WHERE);
        if ($where) {
            $select->reset(Select::WHERE)->where(implode(' ', $where), null, Select::TYPE_CONDITION);
        }
        if (!$ids) {
            $select->where('1 = 0');
        } else {
            $column = $collection instanceof Wishlist ? 'main_table.product_id' : 'e.entity_id';
            $select->where($column . ($include ? ' IN (?)' : ' NOT IN (?)'), $ids);
        }
        $collection->setFlag('kramkit_permissions_applied', true);
    }
}
