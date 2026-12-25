<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Framework\App\PageCache\IdentifierInterface;
use Magento\Framework\View\Element\AbstractBlock;

class CacheVariation
{
    public function __construct(private readonly Access $access)
    {
    }

    public function afterGetValue(IdentifierInterface $subject, string $result): string
    {
        $variation = $this->access->cacheVariation();
        return $variation === '' ? $result : sha1($result . '_' . $variation);
    }

    public function afterGetCacheKey(AbstractBlock $subject, $result)
    {
        $variation = $this->access->cacheVariation();
        return $variation === '' ? $result : $result . '_' . $variation;
    }
}
