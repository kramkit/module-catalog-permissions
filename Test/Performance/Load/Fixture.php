<?php
declare(strict_types=1);

use KramKit\CatalogPermissions\Model\{Memberships, Rebuild, RuleRepository};
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Framework\App\{Bootstrap, Cache\TypeListInterface, ResourceConnection, State};
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\StoreManagerInterface;

// All fixture writes belong to a disposable, isolated Magento installation.
if (PHP_SAPI !== 'cli' || $argc !== 3 || !preg_match('/^kkload[a-z0-9_]{5,45}$/D', (string)getenv('PERMISSIONS_TEST_DB'))) {
    exit(2);
}
[, $root, $operation] = $argv;
$profile = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
$expected = getenv('PERMISSIONS_TEST_DB');
$deployment = require rtrim($root, '/') . '/app/etc/env.php';
if (($deployment['db']['connection']['default']['dbname'] ?? null) !== $expected
    || !preg_match('~^http://127\.0\.0\.1:[1-9][0-9]{3,4}$~D', $profile['origin'])) {
    throw new RuntimeException('Use a dedicated local Magento database and loopback origin.');
}
require rtrim($root, '/') . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');
$om->configure($om->get(ConfigLoaderInterface::class)->load('adminhtml'));
$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$stores = $om->get(StoreManagerInterface::class);
$store = $stores->getStore($profile['store']);
$storeId = (int)$store->getId();
$website = (int)$store->getWebsiteId();
if ($om->get(State::class)->getMode() !== State::MODE_PRODUCTION
    || $db->fetchOne('SELECT DATABASE()') !== $expected || !$storeId || !$store->isActive()
    || rtrim($store->getBaseUrl('web', false), '/') !== $profile['origin']
    || $store->getConfig('catalog/search/opensearch_index_prefix') !== $expected) {
    throw new RuntimeException('Check production mode, the database, store URL and isolated OpenSearch prefix.');
}
$table = static fn(string $code): string => $resource->getTableName($code);
$customers = $om->get(CustomerRepositoryInterface::class);
$members = $om->get(Memberships::class);
$repo = $om->get(RuleRepository::class);
$cache = $om->get(TypeListInterface::class);
$password = (string)getenv('PERMISSIONS_TEST_PASSWORD');
$groups = $db->fetchCol($db->select()->from($table('customer_group'), 'customer_group_id')->order('customer_group_id'));
$skus = $profile['skus'];
$skuPool = $db->fetchCol($db->select()->from(['e' => $table('catalog_product_entity')], 'sku')
    ->join(['w' => $table('catalog_product_website')], 'w.product_id=e.entity_id', [])
    ->where('w.website_id = ?', $website)->order('e.entity_id')->limit(50000));
$pool = array_values(array_diff($skuPool, $skus));
$identities = ['north' => ['North', 'buyer'], 'south' => ['South', 'buyer'], 'viewer' => ['North', 'viewer']];
$mail = static fn(string $name): string => 'load-' . $name . '@example.invalid';
$configPath = 'catalog/kramkit_catalogpermissions/enabled';
if ($operation === 'seed') {
    if ($repo->all() || $db->fetchOne($db->select()->from($table('customer_entity'), 'COUNT(*)'))
        || $db->fetchOne($db->select()->from($table('core_config_data'), 'COUNT(*)')->where('path = ?', $configPath))
        || count($groups) > $profile['groups'] || $profile['groups'] > 100 || $profile['groups'] < 2
        || !in_array(1, $groups) || count($skus) !== 4 || count(array_unique($skus)) !== 4
        || array_diff($skus, $skuPool) || count($pool) < 16 || strlen($password) < 16
        || $profile['rules'] < 5 || $profile['rules'] > 500) {
        throw new RuntimeException('Use an empty permissions and customer fixture with compatible catalog data.');
    }
    while (count($groups) < $profile['groups']) {
        $db->insert($table('customer_group'), ['customer_group_code' => 'Load ' . count($groups), 'tax_class_id' => 3]);
        $groups[] = (int)$db->lastInsertId($table('customer_group'));
    }
    foreach ($identities as $name => [$company, $role]) {
        $customer = $om->get(CustomerInterfaceFactory::class)->create();
        $customer->setEmail($mail($name))->setFirstname('Sample')->setLastname(ucfirst($name))
            ->setGroupId(1)->setStoreId($storeId)->setWebsiteId($website);
        $customer = $customers->save($customer, $om->get(EncryptorInterface::class)->getHash($password, true));
        $members->assign($website, (int)$customer->getId(), $company, $role);
    }
    $batch = [
        ['skus' => [$skus[0]], 'group_ids' => [0], 'action' => 'price', 'message' => $profile['notice'], 'cta' => 'login'],
        ['skus' => [$skus[1]], 'group_ids' => [0], 'action' => 'hide'],
        ['skus' => [$skus[2]], 'group_ids' => [0], 'action' => 'cart'],
        ['skus' => [$skus[0]], 'group_ids' => [1], 'action' => 'allow', 'companies' => ['North'], 'roles' => ['buyer']],
        ['skus' => [$skus[0]], 'group_ids' => [1], 'action' => 'hide'],
    ];
    for ($i = count($batch); $i < $profile['rules']; ++$i) {
        $targets = [];
        for ($j = 0; $j < 16; ++$j) {
            $targets[] = $pool[($i * 37 + $j) % count($pool)];
        }
        $batch[] = ['skus' => $targets, 'group_ids' => [(int)$groups[$i % count($groups)]],
            'action' => ['cart', 'hide', 'price', 'allow'][intdiv($i, count($groups)) % 4]];
    }
    foreach ($batch as $i => &$rule) {
        $rule += ['external_id' => 'load-' . $i, 'name' => 'Load fixture ' . $i, 'priority' => $i,
            'store_ids' => [$storeId], 'target' => 'skus', 'variants' => 'exact', 'status' => 'active'];
    }
    unset($rule);
    $repo->saveMany($batch);
    $om->get(Rebuild::class)->execute();
}
$rules = $repo->all();
if (count($rules) !== $profile['rules'] || count($groups) !== $profile['groups']
    || count($identities) !== (int)$db->fetchOne($db->select()->from($table('customer_entity'), 'COUNT(*)'))) {
    throw new RuntimeException('Fixture counts do not match the test profile.');
}
foreach ($rules as $rule) {
    if (!str_starts_with($rule['external_id'], 'load-') || $rule['store_ids'] !== [$storeId] || $rule['status'] !== 'active') {
        throw new RuntimeException('Unrelated rules found.');
    }
}
if (in_array($operation, ['baseline', 'active', 'restore'], true)) {
    $writer = $om->get(WriterInterface::class);
    if ($operation === 'restore') {
        $writer->delete($configPath, 'stores', $storeId);
    } else {
        $writer->save($configPath, $operation === 'active' ? '1' : '0', 'stores', $storeId);
    }
    foreach (['config', 'block_html', 'full_page', 'graphql_query_resolver_result'] as $type) {
        $cache->cleanType($type);
    }
} elseif (in_array($operation, ['close-exception', 'open-exception'], true)) {
    $exceptions = array_filter($rules, static fn (array $rule): bool => $rule['external_id'] === 'load-3');
    $exception = reset($exceptions);
    if (count($exceptions) !== 1 || $exception['companies'] !== ['North'] || $exception['roles'] !== ['buyer']
        || $exception['skus'] !== [$skus[0]] || $exception['group_ids'] !== [1]
        || !in_array($exception['action'], ['allow', 'hide'], true)) {
        throw new RuntimeException('Unexpected catalog exception fixture.');
    }
    $action = $operation === 'open-exception' ? 'allow' : 'hide';
    if ($exception['action'] !== $action) {
        $repo->save(['action' => $action] + $exception);
    }
} elseif (in_array($operation, ['revoke', 'grant'], true)) {
    $north = $customers->get($mail('north'), $website);
    $members->assign($website, (int)$north->getId(), 'North', $operation === 'revoke' ? 'viewer' : 'buyer');
} elseif (!in_array($operation, ['seed', 'inspect'], true)) {
    throw new RuntimeException('Unknown fixture operation.');
}
echo json_encode(['operation' => $operation, 'rules' => count($rules), 'groups' => count($groups),
    'website_skus_sampled' => count($skuPool), 'mode' => $om->get(State::class)->getMode(),
    'php' => PHP_VERSION, 'magento' => $om->get(\Magento\Framework\App\ProductMetadataInterface::class)->getVersion()
], JSON_THROW_ON_ERROR) . PHP_EOL;
