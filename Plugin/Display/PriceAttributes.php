<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\Display;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Block\Product\Compare\ListCompare;
use Magento\Catalog\Block\Product\View\Attributes;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;

class PriceAttributes
{
    private const PRICE_CODES = ['cost', 'msrp', 'price', 'special_price', 'tier_price'];

    public function __construct(private readonly Access $access)
    {
    }

    public function afterGetAdditionalData(Attributes $subject, array $result): array
    {
        $product = $subject->getProduct();
        if ($product instanceof Product && $this->pricesAreHidden($product)) {
            foreach ($product->getAttributes() as $attribute) {
                if ($this->isPriceAttribute($attribute)) {
                    unset($result[$attribute->getAttributeCode()]);
                }
            }
        }

        return $result;
    }

    public function aroundGetProductAttributeValue(
        ListCompare $subject,
        callable $proceed,
        Product $product,
        AbstractAttribute $attribute
    ) {
        if ($this->isPriceAttribute($attribute) && $this->pricesAreHidden($product)) {
            return '';
        }

        return $proceed($product, $attribute);
    }

    private function isPriceAttribute(AbstractAttribute $attribute): bool
    {
        return $attribute->getFrontendInput() === 'price'
            || in_array($attribute->getAttributeCode(), self::PRICE_CODES, true);
    }

    private function pricesAreHidden(Product $product): bool
    {
        return in_array($this->access->action((int) $product->getId()), ['hide', 'price'], true);
    }
}
