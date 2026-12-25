<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\PublicOutput;

use Generator;
use KramKit\CatalogPermissions\Model\Catalog;
use KramKit\CatalogPermissions\Model\Policy;
use KramKit\CatalogPermissions\Model\PublicOutput\GuestCatalog;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

class Feed
{
    private const POLICY_KEY = 'catalog_permissions';

    public function __construct(
        private readonly GuestCatalog $catalog,
        private readonly Catalog $entities,
        private readonly ResourceConnection $resource
    ) {
    }

    public function aroundInspect(
        object $subject,
        callable $proceed,
        iterable $products,
        array $definition,
        callable $consume,
        bool $preview = false,
        bool $includeFiltered = false,
        ?object $buffer = null
    ): array {
        $storeId = (int)$definition['store_id'];
        $policy = $this->catalog->freshPolicy($storeId);
        $summary = $proceed(
            $policy->hasRules() ? $this->products($products, $policy) : $products,
            $definition,
            $consume,
            $preview,
            $includeFiltered,
            $buffer
        );
        $summary[self::POLICY_KEY] = ['store_id' => $storeId, 'fingerprint' => $this->catalog->fingerprint($policy)];
        return $summary;
    }

    public function beforeDownload(object $subject, array $run, string $kind): void
    {
        if ($kind !== 'feed') {
            return;
        }
        $stamp = $run['summary'][self::POLICY_KEY] ?? null;
        $storeId = (int)($stamp['store_id'] ?? $this->legacyStore((int)$run['profile_id']));
        if ($storeId > 0) {
            $policy = $this->catalog->freshPolicy($storeId);
            if ($stamp === null ? !$policy->hasRules() : $stamp['fingerprint'] === $this->catalog->fingerprint($policy)) {
                return;
            }
        }
        throw new LocalizedException(__('The feed must be regenerated before it can be downloaded.'));
    }

    private function products(iterable $products, Policy $policy): Generator
    {
        $parentIds = [];
        foreach ($products as $product) {
            if ($policy->action((int)$product['entity_id']) !== 'allow') {
                continue;
            }
            if ($product['parent_sku'] !== '') {
                $parentId = (int)($product['parent_id'] ?? 0);
                if (!$parentId) {
                    try {
                        $parentId = $parentIds[$product['parent_sku']] ??= $this->entities->productId($product['parent_sku']);
                    } catch (NoSuchEntityException) {
                        continue;
                    }
                }
                if ($policy->action($parentId) !== 'allow') {
                    continue;
                }
            }
            foreach (['category_ids', 'parent_category_ids'] as $field) {
                $product[$field] = array_values(array_filter(
                    $product[$field],
                    static fn (int $id): bool => !$policy->categoryHidden($id)
                ));
            }
            yield $product;
        }
    }

    private function legacyStore(int $profileId): int
    {
        $connection = $this->resource->getConnection();
        $definition = $connection->fetchOne($connection->select()
            ->from($this->resource->getTableName('kramkit_feed_profile'), 'definition')
            ->where('id = ?', $profileId));
        return $definition ? (int)(json_decode((string)$definition, true, 32, JSON_THROW_ON_ERROR)['store_id'] ?? 0) : 0;
    }
}
