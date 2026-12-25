<?php
declare(strict_types=1);

use KramKit\CatalogPermissions\Model\Catalog;
use KramKit\CatalogPermissions\Model\Policies;
use KramKit\CatalogPermissions\Model\RuleRepository;
use KramKit\CatalogPermissions\Model\Simulator;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteManagement;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Model\Order;
use Magento\Store\Model\StoreManagerInterface;

if (PHP_SAPI !== 'cli' || getenv('PERMISSIONS_TEST_DB') === false || $argc !== 5) {
    exit("Use a disposable database. See docs/Verification.md for the test command.\n");
}
[, $root, $store, $sku, $otherSku] = $argv;
$store = (int)$store;
require rtrim($root, '/') . '/app/bootstrap.php';
$manager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$manager->get(State::class)->setAreaCode('frontend');
$manager->configure($manager->get(ConfigLoaderInterface::class)->load('frontend'));
$manager->get(StoreManagerInterface::class)->setCurrentStore($store);
$db = $manager->get(ResourceConnection::class)->getConnection();
if ($db->fetchOne('SELECT DATABASE()') !== getenv('PERMISSIONS_TEST_DB')) {
    throw new RuntimeException('The connected database does not match the disposable test database.');
}
$rules = $manager->get(RuleRepository::class);
$policies = $manager->get(Policies::class);
$simulator = $manager->get(Simulator::class);
$catalog = $manager->get(Catalog::class);
if (!$policies->enabled($store) || $policies->hasActiveRules($store)) {
    throw new RuntimeException('Start with enforcement on and no active rules for this store.');
}
$product = $manager->get(ProductRepositoryInterface::class)->get($sku, false, $store);
$id = (int)$product->getId();
$other = $catalog->productId($otherSku);
$collection = static fn () => $manager->get(CollectionFactory::class)->create()
    ->setStoreId($store)->addIdFilter([$id, $other]);
$count = 0;
$check = static function (bool $valid, string $label) use (&$count): void {
    if (!$valid) {
        throw new RuntimeException('Failed: ' . $label);
    }
    ++$count;
    echo "PASS $label\n";
};
$denied = static function (callable $action, string $message) use ($check): void {
    try {
        $action();
    } catch (LocalizedException $e) {
        $check(str_contains($e->getMessage(), $message), $message . " (" . $e->getMessage() . ")");
        return;
    }
    throw new RuntimeException('Expected rejection: ' . $message);
};
$db->beginTransaction();
try {
    $initial = $rules->all();
    $check((int)$collection()->getSize() === 2, 'Native collection');
    $quote = $manager->create(Quote::class)->setStoreId($store)->setCustomerIsGuest(true);
    $check($quote->addProduct($product, 1) instanceof Quote\Item, 'Native add before activation');
    $rule = $rules->save([
        'name' => 'Wholesale · Montréal', 'target' => 'skus', 'skus' => [$sku],
        'priority' => 20, 'action' => 'cart', 'store_ids' => [$store], 'group_ids' => [0]
    ]);
    $check($rule['version'] === 1 && $rules->get($rule['rule_id'])['name'] === $rule['name'], 'Draft round trip');
    $check($policies->get($store, 0)->action($id) === 'allow', 'Draft has no live effect');
    $check($simulator->run($store, 0, $sku, $rule)['action'] === 'cart', 'Unsaved preview');
    $rule['status'] = 'active';
    $live = $rules->save($rule);
    $check($live['version'] === 2, 'Activation version');
    $denied(static fn () => $rules->save($rule), 'Another editor');
    $denied(static fn () => $rules->delete($rule['rule_id'], 1), 'Another editor');
    $check($policies->get($store, 0)->action($id) === 'cart', 'Guest restriction');
    $check($policies->get($store, 1)->action($id) === 'allow', 'Customer group isolation');
    $check($policies->get(0, 0)->action($id) === 'allow', 'Admin store isolation');
    $denied(static fn () => $quote->addProduct($product, 1), 'unavailable for purchase');
    $denied(static fn () => $manager->get(QuoteManagement::class)->submit($quote), 'unavailable for purchase');
    $check(!$quote->getReservedOrderId(), 'No order number reserved');
    $order = $manager->create(Order::class)->setStoreId($store)->setCustomerIsGuest(true);
    $order->setItems([$manager->create(Order\Item::class)->setProductId($id)->setSku($sku)->setQtyOrdered(1)]);
    $denied(static fn () => $manager->get(OrderManagementInterface::class)->place($order), 'unavailable for purchase');
    $live['action'] = 'hide';
    $hidden = $rules->save($live);
    $check((int)$collection()->getSize() === 1, 'Filtered count');
    $check(array_map('intval', $collection()->getAllIds()) === [$other], 'Filtered IDs');
    $check(array_map('intval', array_keys($collection()->getItems())) === [$other], 'Filtered entity load');
    $allow = $rules->save([
        'name' => 'Exception', 'target' => 'skus', 'skus' => [$sku], 'priority' => 5, 'status' => 'active',
        'action' => 'allow', 'store_ids' => [$store], 'group_ids' => [0]
    ]);
    $check($policies->get($store, 0)->action($id) === 'allow', 'Earlier exception');
    $check(count($simulator->run($store, 0, $sku)['matches']) === 2, 'Explanation retains both matches');
    $rules->delete($allow['rule_id'], $allow['version']);
    $rules->delete($hidden['rule_id'], $hidden['version']);
    $check($rules->all() === $initial && (int)$collection()->getSize() === 2, 'Removal restores native behavior');
} finally {
    $db->rollBack();
    $rules->_resetState();
}
$check($rules->all() === $initial, 'Rollback verified');
echo "$count checks passed.\n";
