<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\PublicOutput;

use KramKit\CatalogPermissions\Model\PublicOutput\GuestCatalog;

class LlmsFingerprint
{
    public function __construct(private readonly GuestCatalog $catalog)
    {
    }

    public function afterFingerprint(object $subject, string $fingerprint, int $storeId): string
    {
        $policy = $this->catalog->freshPolicy($storeId);
        return $policy->hasRules()
            ? hash('sha256', $fingerprint . ':' . $this->catalog->fingerprint($policy))
            : $fingerprint;
    }
}
