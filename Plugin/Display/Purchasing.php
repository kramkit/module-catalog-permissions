<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\Display;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Model\Product;

class Purchasing
{
    private bool $renderingPrice = false;

    public function __construct(private readonly Access $access)
    {
    }

    public function afterIsSaleable(Product $subject, $result)
    {
        // Catalog templates use this alias to decide whether to render purchase controls.
        return $result && !$this->renderingPrice && $this->access->action((int) $subject->getId()) !== 'allow'
            ? false
            : $result;
    }

    public function renderWithNativeAvailability(callable $render): string
    {
        // Price templates may use the same alias when deciding whether to display a zero price.
        $previous = $this->renderingPrice;
        $this->renderingPrice = true;
        try {
            return $render();
        } finally {
            $this->renderingPrice = $previous;
        }
    }
}
