<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Performance;

use KramKit\CatalogPermissions\Model\CacheInvalidator;
use KramKit\CatalogPermissions\Model\Catalog;
use KramKit\CatalogPermissions\Model\Conditions;
use KramKit\CatalogPermissions\Model\History;
use KramKit\CatalogPermissions\Model\Memberships;
use KramKit\CatalogPermissions\Model\Policies;
use KramKit\CatalogPermissions\Model\Rebuild;
use KramKit\CatalogPermissions\Model\RuleRepository;
use KramKit\CatalogPermissions\Model\RuleValidator;
use KramKit\CatalogPermissions\Model\TargetIndex;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\Pdo\Mysql;
use Magento\Framework\DB\Logger\Quiet;
use Magento\Webapi\Model\Authorization\GuestUserContext;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$database = getenv('PERMISSIONS_TEST_DB');
if (!is_string($database) || $database === '' || $argc !== 2) {
    fwrite(STDERR, "Use PERMISSIONS_TEST_DB=<exact disposable database> php Database.php <disposable Magento root>.\n");
    exit(1);
}
$root = rtrim($argv[1], '/');
$deployment = require $root . '/app/etc/env.php';
$configuration = $deployment['db']['connection']['default'] ?? [];
if (($configuration['dbname'] ?? null) !== $database) {
    throw new \RuntimeException('The Magento configuration does not name the disposable database.');
}

require $root . '/app/bootstrap.php';
require dirname(__DIR__) . '/bootstrap.php';

const PRODUCTS = 1_000_000;
const RULES = 500;
const GROUPS = 50;
const ROUNDS = 2;

class SingleSessionAdapter extends Mysql
{
    private bool $opened = false;

    protected function _connect()
    {
        // A transparent retry on another connection would lose all temporary-table shadows.
        if ($this->opened && !$this->_connection) {
            throw new \RuntimeException('The isolated database connection was lost. Reconnection is disabled.');
        }
        parent::_connect();
        $this->opened = true;
    }
}

final class TemporaryResource extends ResourceConnection
{
    public function __construct(private readonly SingleSessionAdapter $db, private readonly array $names)
    {
    }

    public function getConnection($resourceName = self::DEFAULT_CONNECTION): SingleSessionAdapter
    {
        if ($resourceName !== self::DEFAULT_CONNECTION) {
            throw new \RuntimeException('Only the benchmark connection is available.');
        }
        return $this->db;
    }

    public function getTableName($modelEntity, $connectionName = self::DEFAULT_CONNECTION): string
    {
        if ($connectionName !== self::DEFAULT_CONNECTION || !is_string($modelEntity) || !isset($this->names[$modelEntity])) {
            throw new \RuntimeException('The requested table is outside the benchmark fixtures.');
        }
        return $this->names[$modelEntity];
    }
}

final class NoCacheInvalidation extends CacheInvalidator
{
    public function __construct()
    {
    }

    public function clean(array $stores = []): void
    {
        throw new \RuntimeException('Unexpected cache invalidation in the database benchmark.');
    }
}

final class EnabledFixtureScope implements ScopeConfigInterface
{
    public function getValue($path, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null)
    {
        return $path === 'catalog/kramkit_catalogpermissions/enabled' && $scopeType === 'store' && $scopeCode === 1;
    }

    public function isSetFlag($path, $scopeType = self::SCOPE_TYPE_DEFAULT, $scopeCode = null): bool
    {
        return $this->getValue($path, $scopeType, $scopeCode);
    }
}

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new \RuntimeException($message);
    }
}

function seedProducts(SingleSessionAdapter $db, string $table): void
{
    $digit = '(' . implode(' UNION ALL ', array_map(static fn (int $n): string => "SELECT $n AS n", range(0, 9))) . ')';
    $digits = implode(' CROSS JOIN ', array_map(static fn (string $alias): string => "$digit $alias", ['a', 'b', 'c', 'd', 'e', 'f']));
    $db->query("INSERT INTO $table (entity_id, sku)
        SELECT id, CONCAT('BENCH-', LPAD(id, 7, '0'))
        FROM (SELECT 1 + a.n + b.n * 10 + c.n * 100 + d.n * 1000 + e.n * 10000 + f.n * 100000 AS id
            FROM $digits) AS numbers
        ORDER BY id");
    check((int)$db->fetchOne("SELECT COUNT(*) FROM $table") === PRODUCTS, 'The fixture product count is incorrect.');
}

function sku(int $id): string
{
    return sprintf('BENCH-%07d', $id);
}

/** Rule IDs increase in priority order, preserving the intended resolution of overlaps. */
function seedRules(SingleSessionAdapter $db, TemporaryResource $resource): array
{
    $rows = $links = $expected = [];
    for ($id = 1; $id <= RULES; ++$id) {
        $start = 10_000 + $id * 1900;
        $targets = array_merge(range($start, $start + 63), range(1 + $id % 16, 8 + $id % 16));
        $action = ['hide', 'price', 'cart', 'allow'][$id % 4];
        $groups = $id % 5 === 0 ? [] : range($id % 10, GROUPS - 1, 10);
        $linked = $id % 8 === 0;
        $definition = [
            'store_ids' => [1], 'group_ids' => $groups, 'target' => 'skus', 'action' => $action,
            'category_ids' => [], 'skus' => array_map(sku(...), $targets), 'variants' => $linked ? 'linked' : 'exact',
        ];
        $rows[] = [
            'rule_id' => $id, 'version' => 1, 'name' => "Benchmark rule $id", 'status' => 'active',
            'priority' => $id, 'definition' => json_encode($definition, JSON_THROW_ON_ERROR),
        ];
        if ($linked) {
            $links[] = ['parent_id' => $start, 'child_id' => 990_000 + $id];
            $targets[] = 990_000 + $id;
        }
        $expected[$id] = ['groups' => $groups, 'action' => $action, 'targets' => $targets];
    }
    $db->insertMultiple($resource->getTableName('catalog_product_relation'), $links);
    foreach (array_chunk($rows, 50) as $batch) {
        $db->insertMultiple($resource->getTableName('kramkit_catalog_permission_rule'), $batch);
    }
    return $expected;
}

function summarize(array $samples): array
{
    sort($samples, SORT_NUMERIC);
    $count = count($samples);
    return [
        'samples' => $count,
        'p50' => round($samples[(int)ceil($count * .50) - 1], 3),
        'p95' => round($samples[(int)ceil($count * .95) - 1], 3),
    ];
}

function benchPolicies(Policies $policies, RuleRepository $rules, TargetIndex $index, array $cases): array
{
    $probes = [1, 24, 999, PRODUCTS];
    foreach ($cases as $case) {
        $probes[] = $case['targets'][0];
        $probes[] = $case['targets'][array_key_last($case['targets'])];
    }
    $probes = array_values(array_unique($probes));
    $times = [];
    $checked = 0;
    for ($round = 0; $round < ROUNDS; ++$round) {
        for ($group = 0; $group < GROUPS; ++$group) {
            $policies->_resetState();
            $rules->_resetState();
            $index->_resetState();
            $started = hrtime(true);
            $policy = $policies->get(1, $group);
            $policy->resolveTargets();
            $times[] = (hrtime(true) - $started) / 1e6;

            $winners = [];
            foreach ($cases as $id => $case) {
                if ($case['groups'] && !in_array($group, $case['groups'], true)) {
                    continue;
                }
                foreach ($case['targets'] as $product) {
                    $winners[$product] ??= $id;
                }
            }
            foreach ($probes as $product) {
                $expected = $winners[$product] ?? 0;
                check(
                    ($policy->rule($product)['rule_id'] ?? 0) === $expected
                    && $policy->action($product) === ($cases[$expected]['action'] ?? 'allow'),
                    "Wrong action or winning rule for group $group and product $product."
                );
                ++$checked;
            }
            unset($policy);
        }
    }
    return ['build_ms' => summarize($times), 'verified_product_cases' => $checked];
}

/** Compare the former per-rule read with the batched predicate path on the same synthetic buyer. */
function benchCustomerRules(SingleSessionAdapter $db, TemporaryResource $resource, Conditions $conditions, Catalog $catalog): array
{
    $table = $resource->getTableName('customer_entity');
    $db->insert($table, ['entity_id' => 1, 'group_id' => 1]);
    $trees = [];
    for ($i = 0; $i < RULES; ++$i) {
        $trees[$i] = ['join' => 'all', 'items' => [
            ['field' => 'customer.group_id', 'op' => 'eq', 'value' => (string)($i % 19)]
        ]];
    }
    $expected = array_fill_keys(range(1, RULES - 1, 19), true);
    $samples = [];
    for ($round = 0; $round < 10; ++$round) {
        foreach ($round % 2 ? ['batch', 'individual'] : ['individual', 'batch'] as $mode) {
            $start = hrtime(true);
            if ($mode === 'batch') {
                $matches = $catalog->matchingCustomerRules($trees, 1, 1);
            } else {
                $matches = [];
                foreach ($trees as $id => $tree) {
                    if ($db->fetchOne($db->select()->from(['e' => $table], 'entity_id')
                        ->where('e.entity_id = ?', 1)->where($conditions->sql($tree, 1)))) {
                        $matches[$id] = true;
                    }
                }
            }
            $samples[$mode][] = (hrtime(true) - $start) / 1e6;
            check($matches == $expected, 'Unexpected customer predicate matches.');
        }
    }
    return ['rules' => RULES, 'distinct' => 19, 'matches' => count($expected),
        'individual_ms' => summarize($samples['individual']), 'batch_ms' => summarize($samples['batch'])];
}

$tableDefinitions = [
    'customer_entity' => 'entity_id INT UNSIGNED PRIMARY KEY, group_id INT UNSIGNED NOT NULL',
    'catalog_product_entity' => 'entity_id INT UNSIGNED PRIMARY KEY, sku VARCHAR(64) NOT NULL, KEY SKU (sku)',
    'catalog_product_relation' => 'parent_id INT UNSIGNED NOT NULL, child_id INT UNSIGNED NOT NULL,
        PRIMARY KEY (parent_id, child_id), KEY CHILD (child_id)',
    'store' => 'store_id INT UNSIGNED PRIMARY KEY',
    'kramkit_catalog_permission_rule' => "rule_id INT UNSIGNED PRIMARY KEY, version INT UNSIGNED NOT NULL,
        name VARCHAR(150) NOT NULL, status VARCHAR(12) NOT NULL, priority INT UNSIGNED NOT NULL,
        definition MEDIUMTEXT NOT NULL, external_id VARCHAR(96) NULL",
    'kramkit_catalog_permission_index' => 'rule_id INT UNSIGNED NOT NULL, store_id INT UNSIGNED NOT NULL,
        version INT UNSIGNED NOT NULL, epoch INT UNSIGNED NOT NULL, targets MEDIUMTEXT NOT NULL,
        PRIMARY KEY (rule_id, store_id)',
    'kramkit_catalog_permission_state' => 'scope_id INT UNSIGNED PRIMARY KEY, epoch INT UNSIGNED NOT NULL,
        boundary VARCHAR(64) NOT NULL',
];

$prefix = $deployment['db']['table_prefix'] ?? '';
check(is_string($prefix) && preg_match('/^[A-Za-z0-9_]*$/D', $prefix) === 1, 'Invalid Magento table prefix.');
$names = [];
foreach ($tableDefinitions as $name => $_) {
    check(strlen($prefix . $name) <= 64, 'A fixture table name exceeds MySQL limits.');
    $names[$name] = $prefix . $name;
}

$manager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$config = array_intersect_key($configuration, array_flip(['host', 'username', 'password', 'dbname', 'charset']));
$config['driver_options'] = [\PDO::ATTR_PERSISTENT => false];
$db = $manager->create(SingleSessionAdapter::class, ['config' => $config, 'logger' => new Quiet()]);
check($db->fetchOne('SELECT DATABASE()') === $database, 'The connected database is not the disposable database.');
$resource = new TemporaryResource($db, $names);
$created = [];
$started = hrtime(true);
try {
    foreach ($tableDefinitions as $name => $columns) {
        $table = $db->quoteIdentifier($resource->getTableName($name));
        $db->query("CREATE TEMPORARY TABLE $table ($columns) ENGINE=InnoDB");
        $created[] = $table;
    }
    seedProducts($db, $db->quoteIdentifier($resource->getTableName('catalog_product_entity')));
    $db->insert($resource->getTableName('store'), ['store_id' => 1]);
    $db->insert($resource->getTableName('kramkit_catalog_permission_state'), ['scope_id' => 0, 'epoch' => 1, 'boundary' => '']);
    $cases = seedRules($db, $resource);
    $seedSeconds = (hrtime(true) - $started) / 1e9;

    $index = new TargetIndex($resource);
    $cache = new NoCacheInvalidation();
    $conditions = new Conditions($resource);
    $catalog = new Catalog($resource, $conditions, new Memberships($resource, $cache, $manager->get(\Magento\Customer\Model\Config\Share::class)), $index);
    $rules = new RuleRepository($resource, new RuleValidator($resource, $conditions), $cache,
        new History($resource, new GuestUserContext()));
    $factory = new Policies($rules, $catalog, $cache, new EnabledFixtureScope());
    check(count($rules->all()) === RULES, 'The fixture rule count is incorrect.');
    check($catalog->productId(sku(1)) === 1 && $catalog->productId(sku(PRODUCTS)) === PRODUCTS, 'SKU lookup failed.');

    $direct = benchPolicies($factory, $rules, $index, $cases);
    $rebuild = new Rebuild($resource, $rules, $index, $catalog, $cache);
    $rebuildStarted = hrtime(true);
    check($rebuild->execute() === RULES, 'The initial rebuild did not populate every rule target.');
    $rebuildSeconds = (hrtime(true) - $rebuildStarted) / 1e9;
    check($rebuild->execute() === 0, 'A second rebuild unexpectedly repeated indexed work.');

    foreach ($rules->all() as $id => $rule) {
        $cached = $index->lookup(1, $rule);
        check($cached !== null && !$cached[1], "Index lookup failed for rule $id.");
        $productIds = array_keys($cached[0]);
        $expectedIds = $cases[$id]['targets'];
        sort($productIds, SORT_NUMERIC);
        sort($expectedIds, SORT_NUMERIC);
        check($productIds === $expectedIds, "Index returned incorrect product IDs for rule $id.");
    }
    $indexed = benchPolicies($factory, $rules, $index, $cases);

    $result = [
        'products' => PRODUCTS, 'rules' => RULES, 'simulated_groups' => GROUPS, 'synthetic_stores' => 1,
        'php' => PHP_VERSION, 'database_version' => $db->fetchOne('SELECT VERSION()'),
        'seed_seconds' => round($seedSeconds, 3), 'rebuild_seconds' => round($rebuildSeconds, 3),
        'customer_predicates' => benchCustomerRules($db, $resource, $conditions, $catalog),
        'direct_unindexed' => $direct, 'indexed' => $indexed, 'verified_index_rules' => count($cases),
        'peak_php_allocated_mib' => round(memory_get_peak_usage(true) / 1048576, 3),
        'scope' => 'Real Magento database adapter, SKU lookup, direct target resolver, rebuild and policy factory. '
            . 'Synthetic temporary catalog tables and groups. Unflushed database caches. No HTTP, EAV, prices, '
            . 'stock, company lookup, search or cache invalidation.',
    ];
} finally {
    $cleanupError = null;
    foreach (array_reverse($created) as $table) {
        try {
            $db->query("DROP TEMPORARY TABLE $table");
        } catch (\Throwable $error) {
            $cleanupError ??= $error;
        }
    }
    $db->closeConnection();
    if ($cleanupError !== null) {
        throw new \RuntimeException('A temporary-table drop failed. The isolated connection was closed.', 0, $cleanupError);
    }
}

echo json_encode($result + ['temporary_tables_dropped' => count($created)], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
