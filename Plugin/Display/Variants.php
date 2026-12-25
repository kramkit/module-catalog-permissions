<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\Display;

use KramKit\CatalogPermissions\Model\Access;

class Variants
{
    public function __construct(private readonly Access $access)
    {
    }

    /** Only selectable children may contribute option prices or swatch data. */
    public function afterGetAllowProducts(object $subject, array $products): array
    {
        if (!$this->access->hasRules()) {
            return $products;
        }
        return array_filter($products, fn ($product): bool => $this->access->action((int)$product->getId()) === 'allow');
    }
}
