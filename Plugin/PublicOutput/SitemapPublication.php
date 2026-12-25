<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\PublicOutput;

use KramKit\CatalogPermissions\Model\PublicOutput\GuestCatalog;
use KramKit\CatalogPermissions\Model\PublicOutput\StaticSitemaps;
use Magento\Store\Model\Store;

class SitemapPublication
{
    public function __construct(
        private readonly StaticSitemaps $sitemaps,
        private readonly GuestCatalog $catalog
    ) {
    }

    public function aroundGenerateXml(object $subject, callable $proceed): object
    {
        return $this->sitemaps->publish((int)$subject->getStoreId(), $this->catalog, $proceed);
    }

    public function aroundPublish(object $subject, callable $proceed, Store $store, bool $force = false): ?string
    {
        return $this->sitemaps->publish((int)$store->getId(), $this->catalog, fn () => $proceed($store, $force));
    }
}
