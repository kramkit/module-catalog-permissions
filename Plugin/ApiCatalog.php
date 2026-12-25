<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Api\CategoryManagementInterface;
use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\CategoryTreeInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Exception\NoSuchEntityException;

class ApiCatalog
{
    public function __construct(private readonly Access $access)
    {
    }

    public function afterGet(ProductRepositoryInterface|CategoryRepositoryInterface $subject, $result, $key, $modeOrStore = null, $storeId = null)
    {
        $id = (int)$result->getId();
        if ($subject instanceof CategoryRepositoryInterface) {
            $this->checkCategory($id);
            if ($modeOrStore && $this->access->forStore((int)$modeOrStore)->categoryHidden($id)) {
                throw new NoSuchEntityException(__('The requested category is unavailable.'));
            }
        } else {
            $this->checkProduct($id, (int)$storeId);
        }
        return $result;
    }

    public function afterGetById(ProductRepositoryInterface $subject, $result, $id, $editMode = false, $storeId = null)
    {
        $this->checkProduct((int)$result->getId(), (int)$storeId);
        return $result;
    }

    public function afterGetTree(CategoryManagementInterface $subject, CategoryTreeInterface $result): CategoryTreeInterface
    {
        $this->checkCategory((int)$result->getId());
        if ($this->access->hasRules()) {
            $this->prune($result);
        }
        return $result;
    }

    private function prune(CategoryTreeInterface $node): void
    {
        $children = [];
        foreach ($node->getChildrenData() ?? [] as $child) {
            if (!$this->access->current()->categoryHidden((int)$child->getId())) {
                $this->prune($child);
                $children[] = $child;
            }
        }
        $node->setChildrenData($children);
    }

    private function checkProduct(int $id, int $store): void
    {
        if (in_array($this->access->action($id), ['hide', 'price'], true)
            || ($store && $store !== $this->access->storeId()
                && in_array($this->access->forStore($store)->action($id), ['hide', 'price'], true))) {
            throw new NoSuchEntityException(__('The requested product is unavailable.'));
        }
    }

    private function checkCategory(int $id): void
    {
        if ($this->access->current()->categoryHidden($id)) {
            throw new NoSuchEntityException(__('The requested category is unavailable.'));
        }
    }
}
