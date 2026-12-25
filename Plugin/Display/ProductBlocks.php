<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\Display;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Block\Widget\RecentlyCompared;
use Magento\Catalog\Block\Widget\RecentlyViewed;
use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Swatches\Block\Product\Renderer\Configurable;
use Magento\Wishlist\Block\Customer\Wishlist\Button as WishlistButton;

class ProductBlocks
{
    public function __construct(private readonly Access $access)
    {
    }

    public function aroundToHtml(AbstractBlock $subject, callable $proceed): string
    {
        if ($subject instanceof Configurable) {
            $product = $subject->getProduct();
            if ($product instanceof Product && $this->access->action((int) $product->getId()) !== 'allow') {
                return '';
            }
        }
        if (($subject instanceof RecentlyViewed || $subject instanceof RecentlyCompared) && $this->access->hasRules()) {
            // The widgets reuse browser storage populated under the shopper's previous group.
            return '';
        }
        if ($subject instanceof WishlistButton && $subject->getNameInLayout() === 'customer.wishlist.button.toCart'
            && $this->access->hasRules()
        ) {
            foreach ($subject->getWishlist()->getItemCollection() as $item) {
                if ($this->access->action((int) $item->getProductId()) !== 'allow') {
                    return '';
                }
            }
        }

        return $proceed();
    }
}
