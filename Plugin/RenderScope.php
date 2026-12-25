<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Api\ProductRenderListInterface;
use Magento\Framework\Exception\NoSuchEntityException;

class RenderScope
{
    public function __construct(private readonly Access $access)
    {
    }

    public function afterGetList(ProductRenderListInterface $subject, $result)
    {
        if (!$this->access->hasRules()) {
            return $result;
        }
        foreach ($result->getItems() as $item) {
            if ($this->access->action((int)$item->getId()) === 'cart') {
                $item->setIsSalable(false);
                $item->setData('add_to_cart_button', null);
            }
        }
        return $result;
    }

    public function beforeGetList(ProductRenderListInterface $subject, $criteria, $storeId): void
    {
        if ((int)$storeId !== $this->access->storeId() && $this->access->hasStoreRules((int)$storeId)) {
            throw new NoSuchEntityException(__('Use the requested store view for this operation.'));
        }
    }
}
