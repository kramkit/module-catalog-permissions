<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Framework\App\Response\Http;

/** The built-in cache has already stored its audience-specific entry. Do not share it at the edge. */
class PrivateResponse
{
    public function __construct(private readonly Access $access)
    {
    }

    public function beforeSendResponse(Http $subject): void
    {
        if (!$subject->headersSent() && $this->access->hasStoreRules($this->access->storeId())) {
            $subject->setNoCacheHeaders();
        }
    }
}
