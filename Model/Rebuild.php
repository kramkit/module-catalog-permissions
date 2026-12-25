<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\ResourceConnection;

class Rebuild
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly RuleRepository $rules,
        private readonly TargetIndex $index,
        private readonly Catalog $catalog,
        private readonly CacheInvalidator $cache
    ) {
    }

    public function scheduled(): void
    {
        $this->cache->pending();
        $this->execute();
    }

    public function execute(bool $force = false): int
    {
        $db = $this->resource->getConnection();
        $stores = $db->fetchCol($db->select()->from($this->resource->getTableName('store'), 'store_id')
            ->where('store_id > 0'));
        $count = 0;
        $this->rules->_resetState();
        $this->index->_resetState();
        if ($force || $this->index->revision(0) === '') {
            $this->index->rotateRules();
        }
        if ($force) {
            $this->index->invalidate(0);
            $this->cache->clean();
        }
        $epoch = $this->index->epoch(0);
        foreach ($stores as $store) {
            $store = (int)$store;
            $valid = $this->index->valid($store);
            $schedule = [];
            foreach ($this->rules->all() as $rule) {
                if ($rule['status'] !== 'active' || ($rule['store_ids'] && !in_array($store, $rule['store_ids'], true))) {
                    continue;
                }
                if ($rule['starts_at'] || $rule['ends_at']) {
                    $schedule[$rule['rule_id']] = Policy::withinWindow($rule);
                }
                if (($rule['target'] === 'all' && !$rule['conditions'])
                    || (int)($valid[$rule['rule_id']] ?? 0) === $rule['version']) {
                    continue;
                }
                $targets = $this->catalog->resolve($rule, $store);
                $this->index->put($store, $rule, $targets, $epoch);
                unset($targets);
                ++$count;
            }
            if ($schedule) {
                $table = $this->resource->getTableName('kramkit_catalog_permission_state');
                $key = hash('sha256', json_encode($schedule, JSON_THROW_ON_ERROR));
                if ($key !== $db->fetchOne($db->select()->from($table, 'boundary')->where('scope_id = ?', $store))) {
                    $this->cache->clean([$store]);
                    $db->update($table, ['boundary' => $key], ['scope_id = ?' => $store]);
                }
            }
        }
        return $count;
    }
}
