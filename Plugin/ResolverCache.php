<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\GraphQlResolverCache\Model\Resolver\Result\Type;

class ResolverCache
{
    public function __construct(private readonly Access $access)
    {
    }

    public function beforeLoad(Type $subject, $identifier): array
    {
        return [$this->key($identifier)];
    }

    public function beforeSave(Type $subject, $data, $identifier, array $tags = [], $lifeTime = null): array
    {
        return [$data, $this->key($identifier), $tags, $lifeTime];
    }

    private function key(string $identifier): string
    {
        $variation = $this->access->cacheVariation();
        return $variation === '' ? $identifier : $identifier . '_' . $variation;
    }
}
