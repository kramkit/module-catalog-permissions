<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\Display;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Block\Product\View;
use Magento\Catalog\Model\Product;
use Magento\Framework\Registry;
use Magento\Framework\View\Layout;
use Magento\GroupedProduct\Block\Product\View\Type\Grouped;

class ProductLayout
{
    private const PURCHASE_BLOCKS = [
        'addtocart.shortcut.buttons',
        'addtocart.shortcut.buttons.additional',
        'customize.button',
        'product.info.addtocart',
        'product.info.addtocart.additional',
        'product.info.addtocart.bundle',
        'product.info.addtocart.additional.paylater',
        'product.info.quantity',
    ];

    private const PRICE_PAYLOAD_BLOCKS = [
        'bundle.summary',
        'product.info.bundle.options',
        'product.info.bundle.price',
        'product.info.downloadable.options',
        'product.info.form',
        'product.info.grouped',
        'product.info.options',
        'product.info.options.configurable',
        'product.info.options.grouped',
        'product.info.options.wrapper',
        'product.info.options.wrapper.bottom',
    ];

    public function __construct(
        private readonly Access $access,
        private readonly Registry $registry,
        private readonly Price $price
    ) {
    }

    public function beforeGenerateElements(Layout $subject): void
    {
        // Some page-cache adapters first request block keys after layout depersonalization.
        $this->access->cacheVariation();
    }

    public function aroundRenderElement(Layout $subject, callable $proceed, $name, $useCache = true): string
    {
        if ($name === 'recently_viewed_products.register_view' && $this->access->hasRules()) {
            return '';
        }

        $isPurchaseBlock = in_array($name, self::PURCHASE_BLOCKS, true);
        $isPricePayload = in_array($name, self::PRICE_PAYLOAD_BLOCKS, true);
        $isProductPrice = $name === 'product.info.price';
        if (!$isPurchaseBlock && !$isPricePayload && !$isProductPrice
            && $name !== 'opengraph.general' && $name !== 'product.info'
        ) {
            return $proceed($name, $useCache);
        }

        $product = $this->registry->registry('product');
        if (!$product instanceof Product) {
            return $proceed($name, $useCache);
        }

        $action = $this->access->action((int) $product->getId());
        if ($action === 'allow') {
            return $proceed($name, $useCache);
        }
        if ($isPurchaseBlock) {
            return '';
        }
        if ($name === 'product.info.form' && $product->getTypeId() === 'grouped') {
            $grouped = $subject->getBlock('product.info.options.grouped');
            if ($grouped instanceof Grouped) {
                return match ($action) {
                    'price' => $this->price->getNoticeHtml((int)$product->getId()),
                    'cart' => $this->renderGroupedPrices($grouped),
                    default => '',
                };
            }
        }
        if ($action === 'cart') {
            return $proceed($name, $useCache);
        }
        if ($isPricePayload) {
            return '';
        }

        $block = $subject->getBlock($name);
        // Hyvä renders this name as a price block; Luma uses a container with stock and SKU information.
        if ($isProductPrice && $block) {
            return $action === 'price' ? $this->price->getNoticeHtml((int)$product->getId()) : '';
        }
        if ($name === 'product.info' && $block instanceof View
            && $block->getTemplate() === 'Magento_Catalog::product/view/form.phtml'
        ) {
            return '';
        }
        if ($name !== 'opengraph.general') {
            return $proceed($name, $useCache);
        }

        // Open Graph already honors this flag when rendering its price metadata.
        $hadFlag = $product->hasData('can_show_price');
        $originalFlag = $product->getData('can_show_price');
        $product->setData('can_show_price', false);
        try {
            return $proceed($name, $useCache);
        } finally {
            if ($hadFlag) {
                $product->setData('can_show_price', $originalFlag);
            } else {
                $product->unsetData('can_show_price');
            }
        }
    }

    private function renderGroupedPrices(Grouped $block): string
    {
        $template = $block->getTemplate();
        $items = array_filter(
            $block->getAssociatedProducts(),
            fn (Product $item): bool => $this->access->action((int) $item->getId()) !== 'hide'
        );
        $block->setData('grouped_price_items', $items);
        $block->setTemplate('KramKit_CatalogPermissions::product/grouped-prices.phtml');
        try {
            return $block->toHtml();
        } finally {
            $block->unsetData('grouped_price_items');
            $block->setTemplate($template);
        }
    }
}
