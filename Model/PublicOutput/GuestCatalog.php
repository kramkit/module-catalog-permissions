<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model\PublicOutput;

use KramKit\CatalogPermissions\Model\Policies;
use KramKit\CatalogPermissions\Model\Policy;
use KramKit\CatalogPermissions\Model\RuleRepository;
use KramKit\CatalogPermissions\Model\TargetIndex;

class GuestCatalog
{
    public function __construct(
        private readonly Policies $policies,
        private readonly RuleRepository $rules,
        private readonly TargetIndex $index
    ) {
    }

    public function policy(int $storeId): Policy
    {
        return $this->policies->get($storeId, 0);
    }

    public function freshPolicy(int $storeId): Policy
    {
        $this->rules->_resetState();
        $this->index->_resetState();
        return $this->policy($storeId);
    }

    public function fingerprint(Policy $policy): string
    {
        return $policy->outputFingerprint();
    }

    public function action(int $productId, int $storeId): string
    {
        return $this->policy($storeId)->action($productId);
    }

    public function categoryHidden(int $categoryId, int $storeId): bool
    {
        return $this->policy($storeId)->categoryHidden($categoryId);
    }
}
