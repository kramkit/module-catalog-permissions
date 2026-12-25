<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\Display;

use Hyva\Theme\ViewModel\ProductListItem;
use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Model\Product;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Http\Context;

class HyvaItemCache
{
    public function __construct(
        private readonly Access $access,
        private readonly Context $httpContext
    ) {
    }

    public function afterGetItemCacheKeyInfo(ProductListItem $subject, array $result, Product $product): array
    {
        $variation = $this->access->cacheVariation();
        if ($variation !== '') {
            $result['kramkit_catalog_scope'] = $variation;
        }
        $action = $this->access->action((int) $product->getId());
        if ($action !== 'allow') {
            $result['kramkit_catalog_permissions'] = [$action, (bool) $this->httpContext->getValue(
                CustomerContext::CONTEXT_AUTH
            )];
        }

        return $result;
    }
}
