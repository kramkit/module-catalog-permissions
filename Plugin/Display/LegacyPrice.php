<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\Display;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Block\Product\Price as ProductPrice;
use Magento\Catalog\Model\Product;

class LegacyPrice
{
    public function __construct(
        private readonly Access $access,
        private readonly Price $price,
        private readonly Purchasing $purchasing
    ) {
    }

    public function aroundToHtml(ProductPrice $subject, callable $proceed): string
    {
        $item = $subject->getProduct();
        $action = $item instanceof Product ? $this->access->action((int) $item->getId()) : 'allow';

        return match ($action) {
            'hide' => '',
            'price' => $subject->getNameInLayout() === 'product.info.price' ? $this->price->getNoticeHtml((int)$item->getId()) : '',
            'cart' => $this->purchasing->renderWithNativeAvailability($proceed),
            default => $proceed(),
        };
    }
}
