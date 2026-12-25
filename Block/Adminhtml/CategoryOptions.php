<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Block\Adminhtml;

use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class CategoryOptions implements ArgumentInterface
{
    public function __construct(private readonly CollectionFactory $categories)
    {
    }

    /** Retain ID entry for bulk assignments and avoid rendering an unbounded tree. */
    public function labels(): array
    {
        $collection = $this->categories->create()->setStoreId(0)->addAttributeToSelect('name')
            ->addAttributeToFilter('level', ['gt' => 0])->addAttributeToSort('path', 'ASC')->setPageSize(501);
        $names = [];
        $labels = [];
        foreach ($collection as $category) {
            $id = (int)$category->getId();
            $names[$id] = (string)$category->getName();
            $path = [];
            foreach ($category->getPathIds() as $parentId) {
                if (isset($names[$parentId])) {
                    $path[] = $names[$parentId];
                }
            }
            $labels[$id] = implode(' / ', $path) . ' (#' . $id . ')';
        }
        return $labels;
    }
}
