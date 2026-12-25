<?php
declare(strict_types=1);

use KramKit\CatalogPermissions\Model\Access;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\PageCache\Kernel;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\PageCache\Model\Config;
use Magento\Store\Model\StoreManagerInterface;

// Read the built-in page cache without dispatching a controller or returning cached HTML.
if (PHP_SAPI !== 'cli' || $argc !== 5 || !preg_match('/^kkload[a-z0-9_]{5,45}$/D', (string)getenv('PERMISSIONS_TEST_DB'))) {
    exit(2);
}
[, $root, $route, $scope, $code] = $argv;
$profile = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
$expected = getenv('PERMISSIONS_TEST_DB');
$deployment = require $root . '/app/etc/env.php';
if (($deployment['db']['connection']['default']['dbname'] ?? null) !== $expected
    || !in_array($route, ['category', 'product'], true)
    || !in_array($scope, ['website', 'store'], true)
    || !preg_match('/^[A-Za-z0-9_]+$/D', $code)
    || !preg_match('~^http://127\.0\.0\.1:([1-9][0-9]{3,4})$~D', $profile['origin'], $match)
    || (int)$match[1] > 65535
    || !preg_match('~^/(?!/)[^\s#]+$~D', $profile[$route])) {
    exit(2);
}
$path = $profile[$route];
$query = (string)parse_url($path, PHP_URL_QUERY);
parse_str($query, $_GET);
$_REQUEST = $_GET;
$_SERVER = [
    'MAGE_RUN_TYPE' => $scope, 'MAGE_RUN_CODE' => $code,
    'SERVER_NAME' => '127.0.0.1', 'SERVER_PORT' => $match[1], 'HTTP_HOST' => '127.0.0.1:' . $match[1],
    'REQUEST_URI' => $path, 'QUERY_STRING' => $query, 'REQUEST_METHOD' => 'GET',
    'SCRIPT_NAME' => '/index.php', 'SCRIPT_FILENAME' => $root . '/pub/index.php'
] + $_SERVER;
require $root . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('frontend');
$om->configure($om->get(ConfigLoaderInterface::class)->load('frontend'));
$store = $om->get(StoreManagerInterface::class)->getStore();
$config = $om->get(Config::class);
$access = $om->get(Access::class);
if ($om->get(State::class)->getMode() !== State::MODE_PRODUCTION
    || $om->get(ResourceConnection::class)->getConnection()->fetchOne('SELECT DATABASE()') !== $expected
    || $store->getCode() !== $profile['store'] || !$store->isActive()
    || rtrim($store->getBaseUrl('web', false), '/') !== $profile['origin']
    || $store->getConfig('catalog/search/opensearch_index_prefix') !== $expected
    || !$config->isEnabled() || $config->getType() !== Config::BUILT_IN
    || !$access->hasRules() || $access->group() !== 0) {
    exit(2);
}
$response = $om->get(Kernel::class)->load();
if (!$response) {
    exit(1);
}
$body = (string)$response->getBody();
if ($response->getHttpResponseCode() !== 200 || !str_contains($body, $profile['notice'])
    || ($route === 'product' && str_contains($body, $profile['price_marker']))
    || ($route === 'category' && str_contains($body, $profile['hidden']))) {
    exit(3);
}
