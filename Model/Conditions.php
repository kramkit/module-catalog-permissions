<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/** The only SQL identifiers allowed here come from fixed maps or validated EAV metadata. */
class Conditions implements ResetAfterRequestInterface
{
    private const STATIC_FIELDS = [
        'product' => ['sku', 'type_id', 'attribute_set_id', 'entity_id'],
        'customer' => ['entity_id', 'website_id', 'group_id', 'created_at'],
    ];
    private const OPS = ['eq' => '=', 'neq' => '<>', 'gte' => '>=', 'lte' => '<=', 'in' => 'IN',
        'nin' => 'NOT IN', 'contains' => 'LIKE'];
    private array $attributes = [];

    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    public function normalize(mixed $tree, string $scope): array
    {
        if ($tree === '' || $tree === null || $tree === []) {
            return [];
        }
        if (is_string($tree)) {
            if (preg_match('/^\s*\[\s*\]\s*$/D', $tree)) {
                return [];
            }
            $tree = json_decode($tree, true, 24);
        }
        $remaining = 64;
        return $this->group($tree, $scope, 0, $remaining);
    }

    private function group(mixed $tree, string $scope, int $depth, int &$remaining): array
    {
        if ($depth > 5 || !is_array($tree) || !in_array($tree['join'] ?? null, ['all', 'any'], true)
            || !is_array($tree['items'] ?? null) || !array_is_list($tree['items'])
        ) {
            throw new LocalizedException(__('Enter a valid All or Any condition group.'));
        }
        if (!$tree['items'] && $depth === 0) {
            return [];
        }
        if (!$tree['items']) {
            throw new LocalizedException(__('Remove empty nested groups.'));
        }
        $items = [];
        foreach ($tree['items'] as $node) {
            if (--$remaining < 0 || !is_array($node)) {
                throw new LocalizedException(__('Use up to 64 valid conditions per tree.'));
            }
            if (isset($node['join'])) {
                $items[] = $this->group($node, $scope, $depth + 1, $remaining);
                continue;
            }
            $field = $node['field'] ?? '';
            $op = $node['op'] ?? '';
            $value = $node['value'] ?? null;
            if (!is_string($field) || !str_starts_with($field, $scope . '.') || !is_string($op)
                || !isset(self::OPS[$op]) || (!is_string($value) && !is_numeric($value))
                || trim((string)$value) === '' || mb_strlen((string)$value) > 1024
            ) {
                throw new LocalizedException(__('Check the attribute, operator and value of each condition.'));
            }
            $this->metadata($field);
            $items[] = ['field' => $field, 'op' => $op, 'value' => trim((string)$value)];
        }
        return ['join' => $tree['join'], 'items' => $items];
    }

    private function metadata(string $field): array
    {
        if (isset($this->attributes[$field])) {
            return $this->attributes[$field];
        }
        if (!preg_match('/^(product|customer)\.([a-z][a-z0-9_]{0,254})$/D', $field, $parts)) {
            throw new LocalizedException(__('Invalid condition attribute.'));
        }
        [, $scope, $code] = $parts;
        if (in_array($code, self::STATIC_FIELDS[$scope], true)) {
            return $this->attributes[$field] = [$scope, $code, '', 0];
        }
        $db = $this->resource->getConnection();
        $type = $scope === 'product' ? 'catalog_product' : 'customer';
        $select = $db->select()->from(['a' => $this->resource->getTableName('eav_attribute')],
            ['attribute_id', 'backend_type', 'is_user_defined'])
            ->join(['t' => $this->resource->getTableName('eav_entity_type')], 'a.entity_type_id = t.entity_type_id', [])
            ->where('t.entity_type_code = ?', $type)->where('a.attribute_code = ?', $code);
        $row = $db->fetchRow($select);
        if (!$row || ($scope === 'customer' && !$row['is_user_defined'])
            || !in_array($row['backend_type'], ['int', 'varchar', 'decimal', 'text', 'datetime'], true)
        ) {
            throw new LocalizedException(__('Unavailable attribute %1. Review the condition.', $field));
        }
        return $this->attributes[$field] = [$scope, $code, $row['backend_type'], (int)$row['attribute_id']];
    }

    /** Compile a predicate against the caller's entity table aliased as e. */
    public function sql(array $tree, int $store): string
    {
        $db = $this->resource->getConnection();
        $parts = [];
        foreach ($tree['items'] as $item) {
            if (isset($item['join'])) {
                $parts[] = $this->sql($item, $store);
                continue;
            }
            [$scope, $code, $backend, $id] = $this->metadata($item['field']);
            $expr = 'e.' . $code;
            if ($backend) {
                $product = $scope === 'product';
                $table = $this->resource->getTableName(($product ? 'catalog_product' : 'customer') . '_entity_' . $backend);
                $sub = $db->select()->from(['v' => $table], 'value')->where('v.entity_id = e.entity_id')
                    ->where('v.attribute_id = ?', $id)->limit(1);
                if ($product) {
                    $sub->where('v.store_id IN (?)', [0, $store])->order('v.store_id DESC');
                }
                $expr = '(' . $sub . ')';
            }
            $op = $item['op'];
            $value = $item['value'];
            $right = match ($op) {
                'in', 'nin' => '(' . $db->quote(array_map('trim', explode(',', $value))) . ')',
                'contains' => $db->quote('%' . strtr($value, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%') . " ESCAPE '!'",
                default => $db->quote($value),
            };
            $parts[] = $expr . ' ' . self::OPS[$op] . ' ' . $right;
        }
        return '(' . implode($tree['join'] === 'all' ? ' AND ' : ' OR ', $parts) . ')';
    }

    public function _resetState(): void
    {
        $this->attributes = [];
    }
}
