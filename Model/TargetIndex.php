<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/** Store-local rule targets are shared by all customer groups, companies and roles. */
class TargetIndex implements ResetAfterRequestInterface
{
    private const INDEX = 'kramkit_catalog_permission_index';
    private const STATE = 'kramkit_catalog_permission_state';
    private array $epochs = [];
    private array $rows = [];
    private array $decoded = [];
    private ?string $revision = null;

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /** Store zero has no schedule. Its boundary holds the committed rule revision. */
    public function revision(int $store): string
    {
        if (!isset($this->epochs[$store]) || $this->revision === null) {
            $db = $this->resource->getConnection();
            $rows = $db->fetchAssoc($db->select()->from($this->resource->getTableName(self::STATE),
                ['scope_id', 'epoch', 'boundary'])->where('scope_id IN (?)', [0, $store]));
            $this->revision ??= (string)($rows[0]['boundary'] ?? '');
            $this->epochs[0] ??= (int)($rows[0]['epoch'] ?? 0);
            $this->epochs[$store] = (int)($rows[$store]['epoch'] ?? 0);
        }
        return $this->revision;
    }

    public function rotateRules(): void
    {
        $this->resource->getConnection()->insertOnDuplicate($this->resource->getTableName(self::STATE),
            ['scope_id' => 0, 'epoch' => 0, 'boundary' => bin2hex(random_bytes(16))], ['boundary']);
        $this->_resetState();
    }

    public function epoch(int $scope): int
    {
        $this->revision($scope);
        return $this->epochs[$scope];
    }

    public function invalidate(int $scope): void
    {
        $db = $this->resource->getConnection();
        $db->insertOnDuplicate($this->resource->getTableName(self::STATE),
            ['scope_id' => $scope, 'epoch' => 1, 'boundary' => ''],
            ['epoch' => new \Zend_Db_Expr('epoch + 1')]);
        $this->_resetState();
    }

    public function prefetch(int $store, array $ids): void
    {
        $missing = array_diff_key(array_fill_keys($ids, null), $this->rows[$store] ?? []);
        if (!$missing) {
            return;
        }
        $db = $this->resource->getConnection();
        $rows = $db->fetchAssoc($db->select()->from($this->resource->getTableName(self::INDEX),
            ['rule_id', 'version', 'targets'])->where('store_id = ?', $store)
            ->where('epoch = ?', $this->epoch(0))->where('rule_id IN (?)', array_keys($missing)));
        $this->rows[$store] = ($this->rows[$store] ?? []) + $rows + $missing;
    }

    public function lookup(int $store, array $rule): ?array
    {
        if (!$store || empty($rule['version']) || !empty($rule['_preview'])) {
            return null;
        }
        $id = $rule['rule_id'];
        if (!array_key_exists($id, $this->rows[$store] ?? [])) {
            $this->prefetch($store, [$id]);
        }
        $row = $this->rows[$store][$id];
        if (!$row || (int)$row['version'] !== (int)$rule['version']) {
            return null;
        }
        if (isset($this->decoded[$store][$id])) {
            return $this->decoded[$store][$id];
        }
        [$products, $categories] = json_decode($row['targets'], true, 4, JSON_THROW_ON_ERROR);
        $targets = [array_fill_keys($products, true), array_fill_keys($categories, true)];
        if (count($products) + count($categories) <= 2048) {
            $this->decoded[$store][$id] = $targets;
        }
        return $targets;
    }

    public function put(int $store, array $rule, array $targets, int $epoch): void
    {
        $this->resource->getConnection()->insertOnDuplicate($this->resource->getTableName(self::INDEX), [
            'rule_id' => $rule['rule_id'], 'store_id' => $store, 'version' => $rule['version'],
            'epoch' => $epoch, 'targets' => json_encode(array_map('array_keys', $targets), JSON_THROW_ON_ERROR)
        ], ['epoch', 'version', 'targets']);
        unset($this->rows[$store][$rule['rule_id']], $this->decoded[$store][$rule['rule_id']]);
    }

    public function valid(int $store): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchPairs($db->select()->from($this->resource->getTableName(self::INDEX),
            ['rule_id', 'version'])->where('store_id = ?', $store)->where('epoch = ?', $this->epoch(0)));
    }

    public function _resetState(): void
    {
        $this->epochs = $this->rows = $this->decoded = [];
        $this->revision = null;
    }
}
