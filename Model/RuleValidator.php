<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

class RuleValidator
{
    public function __construct(private readonly ResourceConnection $resource, private readonly ?Conditions $trees = null)
    {
    }

    public function normalize(array $input): array
    {
        $name = trim(is_string($input['name'] ?? null) ? $input['name'] : '');
        if ($name === '' || mb_strlen($name) > 150) {
            throw new LocalizedException(__('Enter a rule name of up to 150 characters.'));
        }
        $target = $this->choice($input['target'] ?? null, ['all', 'categories', 'skus']);
        $storeIds = $this->ids($input['store_ids'] ?? [], 1);
        $groupIds = $this->ids($input['group_ids'] ?? [], 0);
        $categoryIds = $target === 'categories' ? $this->ids($input['category_ids'] ?? [], 1) : [];
        $skus = $target === 'skus' ? $this->skus($input['skus'] ?? []) : [];
        if (($target === 'categories' && !$categoryIds) || ($target === 'skus' && !$skus)) {
            throw new LocalizedException(__('Select at least one target for this rule.'));
        }
        $this->assertExist('store', 'store_id', $storeIds);
        $this->assertExist('customer_group', 'customer_group_id', $groupIds);
        $this->assertExist('catalog_category_entity', 'entity_id', $categoryIds);
        $this->assertExist('catalog_product_entity', 'sku', $skus);
        $customers = $this->ids($input['customer_ids'] ?? [], 1);
        $this->assertExist('customer_entity', 'entity_id', $customers);
        $start = $this->date($input['starts_at'] ?? '');
        $end = $this->date($input['ends_at'] ?? '');
        if ($start && $end && $start >= $end) {
            throw new LocalizedException(__('End time must follow start time.'));
        }
        $cta = $this->choice($input['cta'] ?? 'default', ['default', 'login', 'quote', 'wholesale', 'custom', 'private']);
        $path = $input['path'] ?? '';
        $message = $input['message'] ?? '';
        $external = $input['external_id'] ?? '';
        if (!is_string($path) || strlen($path) > 255
            || ($path !== '' && (!preg_match('~^[a-zA-Z0-9_][a-zA-Z0-9_./-]*$~D', $path) || str_contains($path, '..')))
            || (!$path && !in_array($cta, ['default', 'login', 'private'], true))
        ) {
            throw new LocalizedException(__('Enter a store-relative URL path without a scheme, query or leading slash.'));
        }
        if (!is_string($message) || mb_strlen($message) > 500 || !is_string($external)
            || ($external !== '' && !preg_match('/^[A-Za-z0-9_.:-]{1,96}$/D', $external))) {
            throw new LocalizedException(__('Check the notice (500 characters) and external reference (96 code characters).'));
        }
        $trees = $this->trees ?? new Conditions($this->resource);
        $normalized = [
            'external_id' => $external,
            'customer_ids' => $customers,
            'companies' => $this->codes($input['companies'] ?? []),
            'roles' => $this->codes($input['roles'] ?? []),
            'starts_at' => $start, 'ends_at' => $end,
            'variants' => $this->choice($input['variants'] ?? 'linked', ['linked', 'exact']),
            'conditions' => $trees->normalize($input['conditions'] ?? [], 'product'),
            'customer_conditions' => $trees->normalize($input['customer_conditions'] ?? [], 'customer'),
            'message' => trim($message), 'cta' => $cta, 'path' => $path,
            'rule_id' => $this->number($input['rule_id'] ?? 0),
            'version' => $this->number($input['version'] ?? 0),
            'name' => $name,
            'status' => $this->choice($input['status'] ?? 'draft', ['draft', 'active', 'disabled']),
            'priority' => $this->number($input['priority'] ?? 100, 0, 99999),
            'store_ids' => $storeIds,
            'group_ids' => $groupIds,
            'target' => $target,
            'category_ids' => $categoryIds,
            'skus' => $skus,
            'action' => $this->choice($input['action'] ?? null, ['hide', 'price', 'cart', 'allow']),
        ];
        if ($cta === 'private' && ($target !== 'all' || $groupIds !== [0] || $normalized['action'] !== 'hide'
            || $normalized['priority'] !== 0 || $normalized['conditions'] || $normalized['customer_conditions']
            || $customers || $normalized['companies'] || $normalized['roles'])) {
            throw new LocalizedException(__('Private storefront access requires Guests only, Hide Product, all products, priority zero and no additional conditions.'));
        }
        return $normalized;
    }

    private function codes(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
        }
        if (!is_array($value) || count($value) > 5000) {
            throw new LocalizedException(__('Enter up to 5,000 codes.'));
        }
        return array_values(array_unique(array_map([Memberships::class, 'code'], $value)));
    }

    private function date(mixed $value): string
    {
        if ($value === '') {
            return '';
        }
        $value = is_string($value) ? str_replace('T', ' ', $value) : '';
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $value, new \DateTimeZone('UTC'));
        if (!$parsed || $parsed->format('Y-m-d H:i') !== $value) {
            throw new LocalizedException(__('Enter a valid UTC date and time to the minute.'));
        }
        return $value;
    }

    public function assertScope(int $storeId, int $groupId): void
    {
        $this->assertExist('store', 'store_id', [$this->number($storeId, 1)]);
        $this->assertExist('customer_group', 'customer_group_id', [$this->number($groupId)]);
    }

    private function choice(mixed $value, array $choices): string
    {
        if (!in_array($value, $choices, true)) {
            throw new LocalizedException(__('Choose a valid status, target and action.'));
        }
        return $value;
    }

    private function number(mixed $value, int $min = 0, int $max = 4294967295): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/^\d+$/D', (string)$value)
            || (int)$value < $min || (int)$value > $max
        ) {
            throw new LocalizedException(__('Enter a whole number from %1 to %2.', $min, $max));
        }
        return (int)$value;
    }

    private function ids(mixed $raw, int $min): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY);
        }
        if (!is_array($raw) || count($raw) > 5000) {
            throw new LocalizedException(__('Select up to 5,000 IDs per field.'));
        }
        $result = [];
        foreach ($raw as $id) {
            if ($id !== '') {
                $result[] = $this->number($id, $min);
            }
        }
        return array_values(array_unique($result));
    }

    private function skus(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/\R/u', $raw);
        }
        if (!is_array($raw) || count($raw) > 5000) {
            throw new LocalizedException(__('Enter up to 5,000 SKUs, one per line.'));
        }
        $result = [];
        foreach ($raw as $sku) {
            if (!is_string($sku) || mb_strlen(trim($sku)) > 64) {
                throw new LocalizedException(__('Each SKU must be text of up to 64 characters.'));
            }
            if (trim($sku) !== '') {
                $result[] = trim($sku);
            }
        }
        return array_values(array_unique($result));
    }

    private function assertExist(string $table, string $field, array $values): void
    {
        if (!$values) {
            return;
        }
        $db = $this->resource->getConnection();
        $found = $db->fetchCol($db->select()->from($this->resource->getTableName($table), [$field])
            ->where($field . ' IN (?)', $values));
        $missing = array_diff($values, $found);
        if ($missing) {
            throw new LocalizedException(__('Unknown %1 value: %2. Check spelling and case.', $field, reset($missing)));
        }
    }
}
