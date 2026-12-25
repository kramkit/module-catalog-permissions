<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;

/** Cache definitions by store and group. Identity, conditions and dates are evaluated on every request. */
class RuntimeRules
{
    public function __construct(
        private readonly RuleRepository $rules,
        private readonly TargetIndex $index,
        private readonly ResourceConnection $resource,
        private readonly CacheInterface $cache
    ) {
    }

    public function active(int $store): bool
    {
        return $this->read($store, null) !== [];
    }

    public function candidates(int $store, int $group): array
    {
        return $this->read($store, $group);
    }

    private function read(int $store, ?int $group): array
    {
        $revision = $this->index->revision($store);
        // Never publish data read inside a transaction, even if it eventually commits.
        $shared = $revision !== '' && !$this->resource->getConnection()->getTransactionLevel();
        $key = 'KKCP_R1_' . $revision . '_' . $store . '_' . ($group ?? 'ACTIVE');
        if ($shared) {
            try {
                $value = $this->cache->load($key);
                if (is_string($value)) {
                    $data = json_decode($value, true, 40, JSON_THROW_ON_ERROR);
                    if (is_array($data) && ($data['key'] ?? null) === $key && is_array($data['rows'] ?? null)) {
                        return $data['rows'];
                    }
                }
            } catch (\Exception) {
                // A cache outage must never turn a restriction into an empty policy.
            }
        }
        $rows = [];
        foreach ($this->rules->activeDefinitions() as $rule) {
            if ($rule['store_ids'] && !in_array($store, $rule['store_ids'], true)) {
                continue;
            }
            if ($group === null) {
                $rows = [true];
                break;
            }
            if (!$rule['group_ids'] || in_array($group, $rule['group_ids'], true)) {
                $rows[] = $rule;
            }
        }
        if ($shared) {
            try {
                $this->cache->save(json_encode(['key' => $key, 'rows' => $rows], JSON_THROW_ON_ERROR), $key, [], 3600);
            } catch (\Exception) {
                // The authoritative definitions are already available.
            }
        }
        return $rows;
    }
}
