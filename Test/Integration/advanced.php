<?php
declare(strict_types=1);

use KramKit\CatalogPermissions\Model\{Catalog, Checks, History, Impact, Memberships, Policies, Rebuild, RuleRepository,
    Simulator, TargetIndex, Transfer};
use Magento\Framework\App\{Bootstrap, ResourceConnection, State};
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\StoreManagerInterface;

if (PHP_SAPI !== 'cli' || !getenv('PERMISSIONS_TEST_DB') || $argc !== 5) {
    exit("Supply a disposable Magento root, store ID and two unrelated SKUs. See docs/Verification.md.\n");
}
[, $root, $store, $sku, $other] = $argv;
$store = (int)$store;
require rtrim($root, '/') . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('frontend');
$om->configure($om->get(ConfigLoaderInterface::class)->load('frontend'));
$om->get(StoreManagerInterface::class)->setCurrentStore($store);
$website = (int)$om->get(StoreManagerInterface::class)->getStore()->getWebsiteId();
$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$rules = $om->get(RuleRepository::class);
if ($db->fetchOne('SELECT DATABASE()') !== getenv('PERMISSIONS_TEST_DB') || $rules->all()) {
    throw new RuntimeException('Use a disposable database with no catalog permission rules.');
}
$count = 0;
$check = static function (bool $ok, string $case) use (&$count): void {
    if (!$ok) {
        throw new RuntimeException('Failed: ' . $case);
    }
    ++$count;
    echo "PASS $case\n";
};
$reject = static function (callable $attempt, string $case) use ($check): void {
    try {
        $attempt();
    } catch (LocalizedException) {
        $check(true, $case);
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $case);
};
$catalog = $om->get(Catalog::class);
$policies = $om->get(Policies::class);
$sim = $om->get(Simulator::class);
$index = $om->get(Rebuild::class);
$members = $om->get(Memberships::class);
$impact = $om->get(Impact::class);
$checks = $om->get(Checks::class);
$transfer = $om->get(Transfer::class);
$history = $om->get(History::class);
$first = $catalog->productId($sku);
$second = $catalog->productId($other);
$db->beginTransaction();
try {
    $buyers = [];
    foreach (['north', 'south', 'observer'] as $name) {
        $table = $resource->getTableName('customer_entity');
        $db->insert($table, ['website_id' => $website, 'group_id' => 1, 'store_id' => $store,
            'email' => 'sample-' . bin2hex(random_bytes(6)) . '@example.invalid', 'firstname' => 'Test', 'lastname' => $name]);
        $buyers[] = (int)$db->lastInsertId($table);
    }
    [$north, $south, $observer] = $buyers;
    $check($catalog->buyerGroup($store, $north) === 1 && $members->forBuyer($store, $north) === [],
        'A buyer without a company keeps the account group');
    $members->assign($website, $north, 'North', 'buyer');
    $members->assign($website, $south, 'South', 'buyer');
    $members->assign($website, $observer, 'North', 'viewer');
    $check($catalog->buyerGroup($store, $north) === 1 && $members->forBuyer($store, $north)['role'] === 'buyer',
        'Group lookup and website membership agree after assignment');
    $otherStore = $db->fetchOne($db->select()->from($resource->getTableName('store'), 'store_id')
        ->where('website_id <> ?', $website)->where('website_id > 0')->limit(1));
    if ($otherStore) {
        $check($members->forBuyer((int)$otherStore, $north) === []
            && $members->forBuyer($store, $north)['role'] === 'buyer', 'Membership stays on its assigned website');
    }
    $base = ['name' => 'Test catalog', 'status' => 'active', 'store_ids' => [$store], 'target' => 'skus',
        'skus' => [$sku], 'variants' => 'exact', 'action' => 'hide', 'external_id' => 'TEST-01'];
    $exception = ['priority' => 10, 'companies' => ['North'], 'roles' => ['buyer'], 'action' => 'allow',
        'customer_conditions' => ['join' => 'all', 'items' => [
            ['field' => 'customer.group_id', 'op' => 'eq', 'value' => '1']
        ]], 'external_id' => 'TEST-02'] + $base;
    $predicates = [];
    foreach (range(0, 18) as $value) {
        $predicates[$value] = ['join' => 'all', 'items' => [
            ['field' => 'customer.group_id', 'op' => 'eq', 'value' => (string)$value]
        ]];
    }
    $predicates[20] = $predicates[1];
    $predicates[21] = ['join' => 'any', 'items' => [$predicates[0], $predicates[1]]];
    $check($catalog->matchingCustomerRules($predicates, $store, $north) == [1 => true, 20 => true, 21 => true],
        'Customer filters preserve nested conditions and duplicate matches across batches');
    $check(!$catalog->matchingCustomerRules($predicates, $store, 0), 'Guests cannot match customer predicates');
    [$blocked, $allowed] = $rules->saveMany([$base, $exception]);
    $check($policies->get($store, 1, $north)->action($first) === 'allow', 'Company and role exception');
    $check($policies->get($store, 1, $south)->action($first) === 'hide', 'Peer company remains denied');
    $check($policies->get($store, 1, $observer)->action($first) === 'hide', 'Viewer role remains denied');
    $check($policies->get($store, 0)->action($first) === 'hide', 'Guest cannot use company rule');
    $context = $om->get(\KramKit\CatalogPermissions\Api\BuyerContextInterface::class)->forProduct($first);
    $check(!$context['customer_id'] && !$context['price_visible'] && !$context['can_buy']
        && $context['company'] === '', 'Contract price provider receives a restricted guest context');
    $check($policies->get($store, 1, $south)->action($second) === 'allow', 'Exact SKU does not affect sibling');
    $wishlistTable = $resource->getTableName('wishlist');
    $db->insert($wishlistTable, ['customer_id' => $south, 'sharing_code' => bin2hex(random_bytes(12))]);
    $wishlistId = $db->lastInsertId($wishlistTable);
    foreach ([$first, $second] as $product) {
        $db->insert($resource->getTableName('wishlist_item'),
            ['wishlist_id' => $wishlistId, 'store_id' => $store, 'product_id' => $product, 'qty' => 1]);
        $db->insert($resource->getTableName('wishlist_item_option'), [
            'wishlist_item_id' => $db->lastInsertId($resource->getTableName('wishlist_item')),
            'product_id' => $product, 'code' => 'info_buyRequest', 'value' => json_encode(['product' => $product])
        ]);
        $db->insert($resource->getTableName('catalog_compare_item'),
            ['customer_id' => $south, 'store_id' => $store, 'product_id' => $product]);
    }
    $wishlist = $om->create(\Magento\Wishlist\Model\ResourceModel\Item\Collection::class)->addCustomerIdFilter($south);
    $check((int)$wishlist->getSize() === 1 && (int)$wishlist->getFirstItem()->getProductId() === $second,
        'Saved wishlist count and items apply guest policy before paging');
    $compare = $om->create(\Magento\Catalog\Model\ResourceModel\Product\Compare\Item\Collection::class)
        ->useProductItem()->setStoreId($store)->setCustomerId($south);
    $check((int)$compare->getSize() === 1 && (int)$compare->getFirstItem()->getId() === $second,
        'Compare list filters a hidden product');
    $quote = $om->create(\Magento\Quote\Model\Quote::class)->setStoreId($store)->setCustomerIsGuest(1);
    $cart = $om->create(\Magento\Checkout\Model\Cart::class)->setQuote($quote);
    $line = $om->create(\Magento\Sales\Model\Order\Item::class)->setProductId($first)
        ->setProductType('simple')->setQtyOrdered(1)->setProductOptions(['info_buyRequest' => []]);
    try {
        $cart->addOrderItem($line);
        throw new RuntimeException('Reorder unexpectedly accepted a hidden product.');
    } catch (LocalizedException $e) {
        $check(str_contains($e->getMessage(), 'unavailable for purchase') && !$quote->getAllItems(),
            'Reorder rejects a newly restricted line before adding it');
    }
    foreach (['configurable', 'grouped', 'bundle'] as $type) {
        $parentSku = $type . '-' . bin2hex(random_bytes(8));
        $entity = $resource->getTableName('catalog_product_entity');
        $db->insert($entity, ['attribute_set_id' => 4, 'type_id' => $type, 'sku' => $parentSku]);
        $db->insert($resource->getTableName('catalog_product_relation'),
            ['parent_id' => $db->lastInsertId($entity), 'child_id' => $first]);
        $check($sim->run($store, 0, $parentSku, ['variants' => 'linked'] + $blocked)['action'] === 'hide'
            && $sim->run($store, 0, $parentSku, $blocked)['action'] === 'allow',
            "Linked and exact targeting for a $type parent");
    }
    $check($sim->run($store, 1, $sku, null, $north)['action'] === 'allow', 'Customer simulation');
    $reject(fn () => $sim->run($store, 0, $sku, null, $north), 'Group mismatch');
    $check($rules->saveMany([$base, $exception])[0]['version'] === 1, 'Idempotent synchronization');
    $reject(fn () => $rules->saveMany([['action' => 'cart'] + $base, ['action' => 'bad'] + $exception]),
        'Invalid second row');
    $check($rules->get($blocked['rule_id'])['action'] === 'hide', 'Failed batch rolls back');
    $check($transfer->import($transfer->export()) === 2 && $rules->get($allowed['rule_id'])['version'] === 1,
        'CSV transfer retains rule identity');
    $check($index->execute() === 2 && $index->execute() === 0, 'Incremental target rebuild');
    $check($policies->get($store, 1, $south)->action($first) === 'hide', 'Indexed policy matches direct evaluation');
    $draft = ['action' => 'price', 'skus' => [$other]] + $blocked;
    $check($sim->run($store, 0, $other, $draft)['action'] === 'price', 'Preview bypasses indexed live version');
    $diff = $impact->compare($store, 0, $draft);
    $check($diff['exposed'] === 1 && $diff['price_hidden'] === 1 && $diff['unblocked'] === 1,
        'Whole-catalog before and after counts');
    $check($impact->compare($store, 1, $blocked, $north)['shadowed'], 'Fully shadowed rule');
    $check(count($impact->matrix($sku)) >= 2, 'Store and group matrix');
    $checks->save($store, 1, $north, $sku, 'allow');
    $check($checks->run()[0]['passed'], 'Saved buyer assertion');
    $members->assign($website, $north, 'North', 'viewer');
    $check(!$checks->run()[0]['passed'] && $policies->get($store, 1, $north)->action($first) === 'hide',
        'Membership refresh immediately revokes purchase');
    $checks->delete((int)$checks->all()[0]['check_id']);
    $saved = $rules->save($draft);
    $check($index->execute() === 1, 'Only the changed rule rebuilds');
    $old = array_values(array_filter($history->recent(), fn ($r) =>
        (int)$r['rule_id'] === $blocked['rule_id'] && (int)$r['version'] === 1))[0];
    $reject(fn () => $rules->restore((int)$old['history_id'], 1), 'Stale restore');
    $restored = $rules->restore((int)$old['history_id'], $saved['version']);
    $check($restored['version'] === 3 && $restored['action'] === 'hide', 'Versioned history restore');
    $rules->bulk([$restored['rule_id'] => 3, $allowed['rule_id'] => 1], 'disabled');
    $check(!$policies->get($store, 0)->hasRules(), 'Atomic bulk disable');
    $conditional = ['name' => 'Attributes', 'status' => 'active', 'action' => 'cart', 'store_ids' => [$store],
        'target' => 'all', 'variants' => 'exact', 'conditions' => ['join' => 'all', 'items' => [
            ['field' => 'product.sku', 'op' => 'eq', 'value' => $sku],
            ['join' => 'any', 'items' => [
                ['field' => 'product.type_id', 'op' => 'in', 'value' => 'simple,virtual'],
                ['field' => 'product.status', 'op' => 'eq', 'value' => 1]
            ]]
        ]]];
    $rules->save($conditional);
    $check($policies->get($store, 0)->action($first) === 'cart'
        && $policies->get($store, 0)->action($second) === 'allow', 'Nested product condition tree');
    $check($sim->run($store, 0, $other, ['starts_at' => '2099-01-01T00:00', 'skus' => [$other]] + $base)
        ['action'] === 'allow', 'Future rule stays dormant');
    $reject(fn () => $rules->save(['path' => '//outside.example', 'cta' => 'custom'] + $base), 'External redirect');
    $reject(fn () => $rules->save(['customer_conditions' => ['join' => 'all', 'items' => [
        ['field' => 'customer.password_hash', 'op' => 'eq', 'value' => 'x']
    ]]] + $base), 'Restricted customer field');
} finally {
    $db->rollBack();
    $rules->_resetState();
    $om->get(TargetIndex::class)->_resetState();
}
$check($rules->all() === [], 'Test transaction rolled back');
echo "$count advanced checks passed.\n";
