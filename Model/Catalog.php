<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;

/** Read base assignments directly. Permission-filtered storefront collections cannot build their own policy. */
class Catalog
{
    public function __construct(private readonly ResourceConnection $resource,
        private readonly Conditions $conditions,
        private readonly Memberships $memberships,
        private readonly TargetIndex $index
    )
    {
    }

    public function prefetch(int $store, array $ruleIds): void
    {
        $this->index->prefetch($store, $ruleIds);
    }

    public function productId(string $sku): int
    {
        $db = $this->resource->getConnection();
        $id = $db->fetchOne($db->select()->from($this->table('catalog_product_entity'), 'entity_id')
            ->where('sku = ?', $sku));
        if (!$id) {
            throw new NoSuchEntityException(__('No product was found for this SKU.'));
        }
        return (int)$id;
    }

    public function buyerGroup(int $store, int $customerId): int
    {
        return $this->memberships->groupWithMembership($store, $customerId);
    }

    public function groupForCustomer(int $customerId): int
    {
        if ($customerId <= 0) {
            return 0;
        }
        $db = $this->resource->getConnection();
        $group = $db->fetchOne($db->select()->from($this->table('customer_entity'), 'group_id')
            ->where('entity_id = ?', $customerId));
        if ($group === false) {
            throw new NoSuchEntityException(__('The customer account is unavailable.'));
        }
        return (int)$group;
    }

    /** @return array{0: array<int, true>, 1: array<int, true>} Product and category ID sets. */
    public function targets(array $rule): array
    {
        $store = (int)($rule['_store'] ?? 0);
        return $this->index->lookup($store, $rule) ?? $this->resolve($rule, $store);
    }

    public function accepts(array $rule, int $store, int $customerId, array $membership): bool
    {
        if ((!empty($rule['customer_ids']) && !in_array($customerId, $rule['customer_ids'], true))
            || (!empty($rule['companies']) && !in_array($membership['company'] ?? '', $rule['companies'], true))
            || (!empty($rule['roles']) && !in_array($membership['role'] ?? '', $rule['roles'], true))) {
            return false;
        }
        if (empty($rule['customer_conditions'])) {
            return true;
        }
        return (bool)$this->matchingCustomerRules([$rule['customer_conditions']], $store, $customerId);
    }

    /** Evaluate distinct predicates in bounded batches against a single customer row. */
    public function matchingCustomerRules(array $trees, int $store, int $customerId): array
    {
        if ($customerId <= 0 || !$trees) {
            return [];
        }
        $db = $this->resource->getConnection();
        $conditions = $aliases = $ids = $matches = [];
        foreach ($trees as $id => $tree) {
            $key = serialize($tree);
            $alias = $aliases[$key] ??= 'c' . count($aliases);
            $conditions[$alias] ??= new \Zend_Db_Expr($this->conditions->sql($tree, $store));
            $ids[$alias][] = $id;
        }
        foreach (array_chunk($conditions, 16, true) as $columns) {
            $row = $db->fetchRow($db->select()->from(['e' => $this->table('customer_entity')], $columns)
                ->where('e.entity_id = ?', $customerId));
            foreach ($columns as $alias => $_) {
                // SQL NULL and a missing account both fail the condition.
                if (!empty($row[$alias])) {
                    foreach ($ids[$alias] as $id) {
                        $matches[$id] = true;
                    }
                }
            }
        }
        return $matches;
    }

    public function membership(int $store, int $customer): array
    {
        return $this->memberships->forBuyer($store, $customer);
    }

    public function resolve(array $rule, int $store): array
    {
        $db = $this->resource->getConnection();
        $categories = [];
        $select = $db->select()->from(['e' => $this->table('catalog_product_entity')], 'entity_id');
        if ($rule['target'] === 'categories') {
            $categoryTable = $this->table('catalog_category_entity');
            $paths = $db->fetchCol($db->select()->from($categoryTable, 'path')
                ->where('entity_id IN (?)', $rule['category_ids']));
            if (!$paths) {
                return [[], []];
            }
            $query = $db->select()->from($categoryTable, 'entity_id')->where('path IN (?)', $paths);
            foreach ($paths as $path) {
                $query->orWhere('path LIKE ?', $path . '/%');
            }
            $categories = array_map('intval', $db->fetchCol($query));
            $select->where('e.entity_id IN (?)', $db->select()->from($this->table('catalog_category_product'), 'product_id')
                ->where('category_id IN (?)', $categories));
        } elseif ($rule['target'] === 'skus') {
            $select->where('e.sku IN (?)', $rule['skus']);
        }
        if (!empty($rule['conditions'])) {
            $select->where($this->conditions->sql($rule['conditions'], $store));
            $categories = [];
        }
        $ids = array_fill_keys($db->fetchCol($select), true);
        if (($rule['variants'] ?? 'linked') === 'exact') {
            return [$ids, array_fill_keys($categories, true)];
        }
        // Restrict both sides of a direct option relationship without walking into unrelated siblings.
        $relation = $this->table('catalog_product_relation');
        foreach (array_chunk(array_keys($ids), 5000) as $chunk) {
            $query = $db->select()->from($relation, ['parent_id', 'child_id'])
                ->where('parent_id IN (?)', $chunk)->orWhere('child_id IN (?)', $chunk);
            foreach ($db->fetchAll($query) as $link) {
                $ids[(int)$link['parent_id']] = $ids[(int)$link['child_id']] = true;
            }
        }
        return [$ids, array_fill_keys($categories, true)];
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
