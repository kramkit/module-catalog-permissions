<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Helper\Category;
use Magento\Catalog\Helper\Product;

class Visibility
{
    public function __construct(private readonly Access $access)
    {
    }

    public function afterCanShow(Product|Category $subject, $result, $entity): bool
    {
        if (!$result) {
            return false;
        }
        $id = is_object($entity) ? (int)$entity->getId() : (int)$entity;
        return $subject instanceof Category
            ? !$this->access->current()->categoryHidden($id)
            : $this->access->action($id) !== 'hide';
    }
}
