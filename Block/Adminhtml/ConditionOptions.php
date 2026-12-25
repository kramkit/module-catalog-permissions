<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Block\Adminhtml;

use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as ProductAttributes;
use Magento\Customer\Model\ResourceModel\Attribute\CollectionFactory as CustomerAttributes;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class ConditionOptions implements ArgumentInterface
{
    private const BACKEND_TYPES = ['int', 'varchar', 'decimal', 'text', 'datetime'];

    public function __construct(
        private readonly ProductAttributes $productAttributes,
        private readonly CustomerAttributes $customerAttributes
    ) {
    }

    public function productFields(): array
    {
        $options = [
            'product.entity_id' => __('Product ID'),
            'product.sku' => __('SKU'),
            'product.type_id' => __('Product type code'),
            'product.attribute_set_id' => __('Attribute set ID'),
        ];
        $attributes = $this->productAttributes->create()
            ->addFieldToFilter('main_table.backend_type', ['in' => self::BACKEND_TYPES])
            ->setOrder('main_table.attribute_code', 'ASC');
        foreach ($attributes as $attribute) {
            $code = (string)$attribute->getAttributeCode();
            $options['product.' . $code] ??= __('%1 (%2)', $attribute->getFrontendLabel() ?: $code, $code);
        }

        return $options;
    }

    public function customerFields(): array
    {
        $options = [
            'customer.entity_id' => __('Customer ID'),
            'customer.website_id' => __('Website ID'),
            'customer.group_id' => __('Customer group ID'),
            'customer.created_at' => __('Account creation time'),
        ];
        $attributes = $this->customerAttributes->create()
            ->addFieldToFilter('main_table.is_user_defined', 1)
            ->addFieldToFilter('main_table.backend_type', ['in' => self::BACKEND_TYPES])
            ->setOrder('main_table.attribute_code', 'ASC');
        foreach ($attributes as $attribute) {
            $code = (string)$attribute->getAttributeCode();
            $options['customer.' . $code] ??= __('%1 (%2)', $attribute->getFrontendLabel() ?: $code, $code);
        }

        return $options;
    }

    public function operators(): array
    {
        return [
            'eq' => __('Equals'),
            'neq' => __('Does not equal'),
            'in' => __('Is one of'),
            'nin' => __('Is none of'),
            'gte' => __('Is at least'),
            'lte' => __('Is at most'),
            'contains' => __('Contains'),
        ];
    }
}
