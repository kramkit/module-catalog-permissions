<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Performance;

use KramKit\CatalogPermissions\Model\Catalog;
use KramKit\CatalogPermissions\Model\Policy;

require dirname(__DIR__) . '/bootstrap.php';

const PRODUCT_COUNT = 1_000_000;
const GROUP_COUNT = 50;
const RULE_COUNT = 500;
const ROUNDS = 5;
const LOOKUPS = 8192;
const CATEGORY_COUNT = 128;

final class FixtureCatalog extends Catalog
{
    public function __construct(private readonly array $memberships)
    {
    }

    public function prefetch(int $store, array $ruleIds): void
    {
        // This fixture generates product targets directly in memory.
    }

    public function membership(int $store, int $customer): array
    {
        return $this->memberships[$store][$customer] ?? [];
    }

    public function accepts(array $rule, int $store, int $customerId, array $membership): bool
    {
        return (!$rule['customer_ids'] || in_array($customerId, $rule['customer_ids'], true))
            && (!$rule['companies'] || in_array($membership['company'] ?? '', $rule['companies'], true))
            && (!$rule['roles'] || in_array($membership['role'] ?? '', $rule['roles'], true));
    }

    public function targets(array $rule): array
    {
        $products = [];
        foreach ($rule['ranges'] as [$first, $last]) {
            for ($id = $first; $id <= $last; ++$id) {
                $products[$id] = true;
            }
        }
        return [$products, array_fill_keys($rule['categories'], true)];
    }
}

function rules(): array
{
    $base = [
        'version' => 1, 'status' => 'active', 'target' => 'skus', 'store_ids' => [], 'group_ids' => [],
        'customer_ids' => [], 'companies' => [], 'roles' => [], 'conditions' => [], 'customer_conditions' => [],
        'ranges' => [], 'categories' => [], 'starts_at' => '', 'ends_at' => '',
    ];
    $overlap = ['ranges' => [[1, 12], [250_001, 250_048]]];
    $rules = [
        ['rule_id' => 1, 'priority' => 0, 'action' => 'allow', 'group_ids' => [0]] + $overlap + $base,
        [
            'rule_id' => 2, 'priority' => 0, 'action' => 'allow', 'group_ids' => [7],
            'companies' => ['north-distribution'], 'roles' => ['buyer'],
        ] + $overlap + $base,
        ['rule_id' => 3, 'priority' => 0, 'action' => 'price'] + $overlap + $base,
        [
            'rule_id' => 4, 'priority' => 0, 'action' => 'cart', 'customer_ids' => [13, 23],
            'ranges' => [[13, 32]],
        ] + $base,
    ];
    for ($id = 5; $id <= RULE_COUNT - 3; ++$id) {
        $first = 1 + ($id * 7919) % (PRODUCT_COUNT - 1024);
        $size = [24, 128, 384, 1024][$id % 4];
        $shared = 1 + ($id % 16) * 48;
        $target = match ($id % 7) {
            0 => 'all',
            1, 2, 3 => 'categories',
            default => 'skus',
        };
        $category = 1 + ($id * 19) % (CATEGORY_COUNT - 2);
        $rules[] = [
            'rule_id' => $id,
            'priority' => 10 + $id % 70,
            'status' => match ($id % 21) {
                0 => 'draft',
                1 => 'disabled',
                default => 'active',
            },
            'action' => ['hide', 'allow', 'price', 'cart', 'hide', 'allow'][$id % 6],
            'target' => $target,
            'store_ids' => match ($id % 5) {
                0 => [1],
                1 => [2],
                default => [],
            },
            'group_ids' => match ($id % 7) {
                1 => [0, $id % GROUP_COUNT],
                2 => range($id % 5, GROUP_COUNT - 1, 5),
                default => [],
            },
            'companies' => $id % 17 === 0 ? ['north-distribution'] : [],
            'roles' => $id % 19 === 0 ? ['buyer'] : [],
            'conditions' => $target === 'all'
                ? ['join' => 'all', 'items' => [['field' => 'product.type_id', 'op' => 'eq', 'value' => 'simple']]]
                : [],
            'ranges' => [[$first, $first + $size - 1], [$shared, $shared + 79]],
            'categories' => $target === 'categories' ? [$category, $category + 1, $category + 2] : [],
            'starts_at' => $id % 23 === 0 ? '2099-01-01 00:00' : '',
            'ends_at' => $id % 29 === 0 ? '2000-01-01 00:00' : '',
        ] + $base;
    }
    $rules[] = ['rule_id' => 498, 'priority' => 100, 'action' => 'price', 'target' => 'all',
        'group_ids' => range(3, GROUP_COUNT - 1, 4)] + $base;
    $rules[] = ['rule_id' => 499, 'priority' => 101, 'action' => 'hide', 'target' => 'all',
        'group_ids' => range(0, GROUP_COUNT - 1, 5)] + $base;
    $rules[] = ['rule_id' => 500, 'priority' => 102, 'action' => 'allow', 'target' => 'all'] + $base;
    return array_reverse($rules);
}

/** @return array{0: array, 1: array} Policy contexts and synthetic company assignments. */
function buyerFixtures(): array
{
    $audiences = $memberships = [];
    foreach ([1, 2] as $store) {
        for ($group = 0; $group < GROUP_COUNT; ++$group) {
            $audiences[] = [$store, $group, $group];
            if ($group && ($group + $store) % 4 !== 0) {
                $memberships[$store][$group] = [
                    'company' => $group % 2 ? 'north-distribution' : 'south-logistics',
                    'role' => $group % 3 ? 'buyer' : 'approver',
                ];
            }
        }
        $memberships[$store][7] = ['company' => 'north-distribution', 'role' => 'buyer'];
        $audiences[] = [$store, 7, 107];
        $memberships[$store][107] = ['company' => 'north-distribution', 'role' => 'approver'];
        $audiences[] = [$store, 7, 207];
    }
    return [$audiences, $memberships];
}

/** Choose the earliest applicable rule directly for each product or category probe. */
function referenceRule(array $ranked, int $id, bool $category): array
{
    foreach ($ranked as $rule) {
        if ($category) {
            if ($rule['conditions'] || $rule['target'] === 'skus'
                || ($rule['action'] !== 'hide' && $rule['action'] !== 'allow')
            ) {
                continue;
            }
            if ($rule['target'] === 'all' || in_array($id, $rule['categories'], true)) {
                return $rule;
            }
            continue;
        }
        if ($rule['target'] === 'all' && !$rule['conditions']) {
            return $rule;
        }
        foreach ($rule['ranges'] as [$first, $last]) {
            if ($id >= $first && $id <= $last) {
                return $rule;
            }
        }
    }
    return ['rule_id' => 0, 'action' => 'allow'];
}

function referenceAudience(array $ordered, int $store, int $group, int $customer, array $member, string $clock): array
{
    $applies = static fn (array $values, int|string $value): bool => $values === [] || in_array($value, $values, true);
    return array_filter($ordered, static fn (array $rule): bool =>
        $rule['status'] === 'active'
        && ($rule['starts_at'] === '' || $rule['starts_at'] <= $clock)
        && ($rule['ends_at'] === '' || $clock < $rule['ends_at'])
        && $applies($rule['store_ids'], $store)
        && $applies($rule['group_ids'], $group)
        && $applies($rule['customer_ids'], $customer)
        && $applies($rule['companies'], $member['company'] ?? '')
        && $applies($rule['roles'], $member['role'] ?? '')
    );
}

function assertDecision(bool $expected, bool $actual, string $surface, int $store, int $group, int $customer, int $id): void
{
    if ($expected !== $actual) {
        throw new \RuntimeException("Incorrect $surface result for store $store, group $group, customer $customer, ID $id.");
    }
}

function validate(array $rules, array $audiences, array $memberships, Catalog $catalog): array
{
    $ordered = $rules;
    array_multisort(array_column($ordered, 'priority'), SORT_ASC, SORT_NUMERIC,
        array_column($ordered, 'rule_id'), SORT_ASC, SORT_NUMERIC, $ordered);

    $samples = [1, PRODUCT_COUNT];
    foreach ($rules as $rule) {
        foreach ($rule['ranges'] as [$first, $last]) {
            array_push($samples, max(1, $first - 1), $first, $last, min(PRODUCT_COUNT, $last + 1));
        }
    }
    for ($i = 0; $i < 1024; ++$i) {
        $samples[] = 1 + ($i * 11269 + 13) % PRODUCT_COUNT;
    }
    $samples = array_unique($samples);
    $clock = gmdate('Y-m-d H:i');
    $actions = array_fill_keys(['allow', 'cart', 'hide', 'price'], 0);
    foreach ($audiences as [$store, $group, $customer]) {
        $relevant = referenceAudience($ordered, $store, $group, $customer, $memberships[$store][$customer] ?? [], $clock);
        $policy = new Policy($rules, $store, $group, $catalog, null, $customer);
        [$webIncludes, $webIds] = $policy->filter(false, false);
        [$apiIncludes, $apiIds] = $policy->filter(false, true);
        [$categoryIncludes, $categoryIds] = $policy->filter(true, false);
        $webIds = array_fill_keys($webIds, true);
        $apiIds = array_fill_keys($apiIds, true);
        $categoryIds = array_fill_keys($categoryIds, true);
        $price = false;
        foreach ($samples as $id) {
            $wanted = referenceRule($relevant, $id, false);
            $action = $wanted['action'];
            ++$actions[$action];
            $price = $price || $action === 'price';
            if ($wanted['rule_id'] !== ($policy->rule($id)['rule_id'] ?? 0) || $action !== $policy->action($id)) {
                throw new \RuntimeException("Wrong winning rule for store $store, group $group, customer $customer, SKU $id.");
            }
            assertDecision($action !== 'hide', isset($webIds[$id]) === $webIncludes, 'storefront filter',
                $store, $group, $customer, $id);
            assertDecision($action === 'allow' || $action === 'cart', isset($apiIds[$id]) === $apiIncludes, 'API filter',
                $store, $group, $customer, $id);
        }
        assertDecision($price, $policy->hasHiddenPrices(), 'hidden price flag', $store, $group, $customer, 0);
        for ($id = 1; $id <= CATEGORY_COUNT; ++$id) {
            $hidden = referenceRule($relevant, $id, true)['action'] === 'hide';
            assertDecision($hidden, $policy->categoryHidden($id), 'category decision', $store, $group, $customer, $id);
            assertDecision(!$hidden, isset($categoryIds[$id]) === $categoryIncludes, 'category filter',
                $store, $group, $customer, $id);
        }
    }
    if (in_array(0, $actions, true)) {
        throw new \RuntimeException('The reference sample must cover every action.');
    }
    return [
        'unique_product_probes_per_context' => count($samples),
        'product_cases' => array_sum($actions),
        'category_cases' => count($audiences) * CATEGORY_COUNT,
        'actions' => $actions,
        'mismatches' => 0,
    ];
}

function timings(array $values): array
{
    sort($values, SORT_NUMERIC);
    $count = count($values);
    return [
        'samples' => $count,
        'p50' => round($values[(int)ceil($count * 0.50) - 1], 3),
        'p95' => round($values[(int)ceil($count * 0.95) - 1], 3),
    ];
}

$start = hrtime(true);
$rules = rules();
[$audiences, $memberships] = buyerFixtures();
$catalog = new FixtureCatalog($memberships);
$validationStart = hrtime(true);
$validation = validate($rules, $audiences, $memberships, $catalog);
$validationSeconds = (hrtime(true) - $validationStart) / 1e9;

$builds = $filters = $lookups = [];
$actionCounts = ['allow' => 0, 'cart' => 0, 'hide' => 0, 'price' => 0];
$probeIds = [];
for ($i = 0; $i < LOOKUPS; ++$i) {
    $probeIds[] = $i % 4 === 0 ? 1 + ($i * 149) % 1024 : 1 + ($i * 7919 + 19) % PRODUCT_COUNT;
}
$timedStart = hrtime(true);
for ($round = 0; $round < ROUNDS; ++$round) {
    foreach ($audiences as [$store, $group, $customer]) {
        $started = hrtime(true);
        $policy = new Policy($rules, $store, $group, $catalog, null, $customer);
        $builds[] = (hrtime(true) - $started) / 1e6;

        $started = hrtime(true);
        $policy->filter(false, false);
        $policy->filter(false, true);
        $policy->filter(true, false);
        $filters[] = (hrtime(true) - $started) / 1e6;

        $started = hrtime(true);
        foreach ($probeIds as $id) {
            ++$actionCounts[$policy->action($id)];
        }
        $lookups[] = (hrtime(true) - $started) / LOOKUPS;
        unset($policy);
    }
}
$timedSeconds = (hrtime(true) - $timedStart) / 1e9;

echo json_encode([
    'environment' => ['php' => PHP_VERSION, 'os' => PHP_OS_FAMILY, 'architecture' => php_uname('m'),
        'opcache_cli' => (bool)ini_get('opcache.enable_cli')],
    'scenario' => ['logical_skus' => PRODUCT_COUNT, 'groups' => GROUP_COUNT, 'rules' => count($rules),
        'stores' => 2, 'buyer_store_contexts' => count($audiences), 'rounds' => ROUNDS],
    'correctness' => $validation,
    'policy_build_ms' => timings($builds),
    'three_collection_filters_ms' => timings($filters),
    'lookup_batch_mean_ns_per_action' => timings($lookups),
    'timed_action_counts' => $actionCounts,
    'validation_seconds' => round($validationSeconds, 3),
    'timed_seconds' => round($timedSeconds, 3),
    'total_seconds' => round((hrtime(true) - $start) / 1e9, 3),
    'peak_used_mib' => round(memory_get_peak_usage(false) / 1048576, 3),
    'peak_allocated_mib' => round(memory_get_peak_usage(true) / 1048576, 3),
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
