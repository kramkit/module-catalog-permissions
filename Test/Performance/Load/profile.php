<?php
declare(strict_types=1);

use KramKit\CatalogPermissions\Model\Access;
use KramKit\CatalogPermissions\Model\Catalog;
use KramKit\CatalogPermissions\Model\Api\ProductCards;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\StoreManagerInterface;

// This read-only probe measures warm services in one CLI process, separately from timed HTTP traffic.
if (PHP_SAPI !== 'cli' || $argc !== 3 || !preg_match('/^kkload[a-z0-9_]{5,45}$/D', (string)getenv('PERMISSIONS_TEST_DB'))) {
    exit(2);
}
[, $root, $file] = $argv;
$profile = json_decode(file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);
$expected = getenv('PERMISSIONS_TEST_DB');
$deployment = require $root . '/app/etc/env.php';
if (($deployment['db']['connection']['default']['dbname'] ?? null) !== $expected
    || !preg_match('~^http://127\.0\.0\.1:[1-9][0-9]{3,4}$~D', $profile['origin'])) {
    throw new RuntimeException('Use a dedicated loopback test installation.');
}
require $root . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('graphql');
$om->configure($om->get(ConfigLoaderInterface::class)->load('graphql'));
$db = $om->get(ResourceConnection::class)->getConnection();
$stores = $om->get(StoreManagerInterface::class);
$stores->setCurrentStore($profile['store']);
$store = $stores->getStore();
$id = (int)$store->getId();
if (!$id || $db->fetchOne('SELECT DATABASE()') !== $expected
    || $om->get(State::class)->getMode() !== State::MODE_PRODUCTION
    || rtrim($store->getBaseUrl('web', false), '/') !== $profile['origin']
    || $store->getConfig('catalog/search/opensearch_index_prefix') !== $expected) {
    throw new RuntimeException('Check the isolated store, search prefix, database and production mode.');
}
$access = $om->get(Access::class);
if ($access->group() !== 0 || !$access->hasRules()) {
    throw new RuntimeException('Enable the seeded guest rules before profiling.');
}
$cards = $om->get(ProductCards::class);
// The constructor with no bulk finder uses Magento's individual product URLs as the reference.
$single = new ProductCards($access, $om->get(CollectionFactory::class), $om->get(Visibility::class),
    $om->get(\Magento\Catalog\Model\Product\Media\Config::class));
$small = $profile['skus'];
$products = $om->get(CollectionFactory::class)->create()->addStoreFilter($id)
    ->addAttributeToFilter('status', Status::STATUS_ENABLED)
    ->addAttributeToFilter('visibility', ['in' => $om->get(Visibility::class)->getVisibleInSiteIds()])
    ->addAttributeToFilter('sku', ['nin' => $small])->setOrder('entity_id', 'ASC')->setPageSize(46);
$large = array_merge($small, $products->getColumnValues('sku'));
$profiler = $db->getProfiler();
$result = [];
$buyer = (int)$db->fetchOne($db->select()->from(
    $om->get(ResourceConnection::class)->getTableName('customer_entity'), 'entity_id'
)->where('email = ?', 'load-north@example.invalid')->where('website_id = ?', $store->getWebsiteId()));
$catalog = $om->get(Catalog::class);
$profiler->clear();
$profiler->setEnabled(true);
try {
    $group = method_exists($catalog, 'buyerGroup')
        ? $catalog->buyerGroup($id, $buyer) : $catalog->groupForCustomer($buyer);
    $membership = $catalog->membership($id, $buyer);
} finally {
    $profiler->setEnabled(false);
}
if ($group !== 1 || ($membership['company'] ?? '') !== 'North' || ($membership['role'] ?? '') !== 'buyer') {
    throw new RuntimeException('Unexpected buyer context in the seeded installation.');
}
$result['buyer_sql_count'] = count($profiler->getQueryProfiles() ?: []);
$selection = array_fill_keys(['sku', 'action', 'price_visible', 'purchase_allowed', 'description'], true);
$decisions = ['PRICE', 'CART', 'ALLOW'];
foreach ([$small, $large] as $skus) {
    if (count($skus) === 4 && isset($result['4_full'])) {
        break;
    }
    $reference = $single->get($skus, $id);
    if (array_slice(array_column($reference, 'action'), 0, 3) !== $decisions
        || in_array($small[1], array_column($reference, 'sku'), true) || $reference[0]['description'] !== null) {
        throw new RuntimeException('Unexpected guest card visibility or price disclosure.');
    }
    foreach (['full' => null, 'selected' => $selection] as $name => $fields) {
        $times = $statements = $rewrites = [];
        $project = static fn (array $row): array => $fields === null ? $row : array_intersect_key($row, $fields);
        $expectedRows = array_map($project, $reference);
        for ($i = 0; $i < 11; ++$i) {
            $profiler->clear();
            $profiler->setEnabled(true);
            try {
                $start = hrtime(true);
                $rows = $cards->get($skus, $id, $fields);
                $times[] = (hrtime(true) - $start) / 1e6;
            } finally {
                $profiler->setEnabled(false);
            }
            if (array_map($project, $rows) !== $expectedRows) {
                throw new RuntimeException('The projected cards differ from the full result.');
            }
            $queries = $profiler->getQueryProfiles() ?: [];
            if (!$queries) {
                throw new RuntimeException('Database profiling is unavailable.');
            }
            $statements[] = count($queries);
            $rewrites[] = count(array_filter($queries, static fn ($q) =>
                (bool)preg_match('/\bFROM\s+`?\w*url_rewrite`?\s/i', $q->getQuery())));
        }
        sort($times);
        sort($statements);
        sort($rewrites);
        $result[count($skus) . '_' . $name] = [
            'cards' => count($reference), 'samples' => count($times), 'p50_ms' => round($times[5], 3),
            'p50_sql_count' => $statements[5], 'p50_rewrite_selects' => $rewrites[5],
            'result_digest' => hash('sha256', json_encode($expectedRows, JSON_THROW_ON_ERROR))
        ];
    }
}
$profiler->clear();
$times = [];
$product = (int)$products->getFirstItem()->getId();
for ($round = 0; $round < 11; ++$round) {
    $start = hrtime(true);
    for ($i = 0; $i < 1000; ++$i) {
        $access->action($product);
        $access->cacheVariation();
        $access->hasHiddenPrices();
    }
    $times[] = (hrtime(true) - $start) / 1e6;
}
sort($times);
$result['repeated_access'] = ['rounds' => 11, 'iterations' => 1000, 'p50_ms' => round($times[5], 3)];
echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
