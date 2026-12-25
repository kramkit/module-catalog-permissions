<?php
declare(strict_types=1);

use KramKit\CatalogPermissions\Model\Policies;
use KramKit\ProductFeed\Model\Analysis;
use KramKit\ProductFeed\Model\Catalog\Reader;
use KramKit\ProductFeed\Model\Channel\Auditor;
use KramKit\ProductFeed\Model\Definition;
use KramKit\ProductFeed\Model\Offer;
use KramKit\ProductFeed\Model\Profiles;
use KramKit\ProductFeed\Model\Runner;
use KramKit\SeoSuite\Model\Config as SeoConfig;
use KramKit\SeoSuite\Model\Llms\Collector;
use KramKit\SeoSuite\Model\Llms\Document;
use KramKit\SeoSuite\Model\Llms\Publisher;
use KramKit\SeoSuite\Model\Llms\Settings;
use KramKit\SeoSuite\Model\Page\Policy as SeoPolicy;
use KramKit\SeoSuite\Model\Sitemap\Availability;
use KramKit\SeoSuite\Model\Sitemap\EntityExclusions;
use KramKit\SeoSuite\Model\Sitemap\EntityIds;
use KramKit\SeoSuite\Model\Sitemap\HtmlOptions;
use KramKit\SeoSuite\Model\Sitemap\Listing;
use KramKit\SeoSuite\Model\Sitemap\Section;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Sitemap\Model\ResourceModel\Catalog\Batch\Product as BatchSitemapProducts;
use Magento\Sitemap\Model\ResourceModel\Catalog\Product as SitemapProducts;
use Magento\Store\Model\StoreManagerInterface;

$expectedDb = getenv('PERMISSIONS_TEST_DB');
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
if ($expectedDb === false || trim($expectedDb) === '' || $argc !== 7 || !ctype_digit($argv[2]) || (int)$argv[2] < 1) {
    fwrite(STDERR, "Usage: PERMISSIONS_TEST_DB=<name> php public.php <magento-root> <store-id> <allow-sku> <price-sku> <hide-sku> <cart-sku>\n");
    exit(1);
}
[, $root, $storeId, $allowSku, $priceSku, $hideSku, $cartSku] = $argv;
$storeId = (int)$storeId;
$skus = ['allow' => $allowSku, 'price' => $priceSku, 'hide' => $hideSku, 'cart' => $cartSku];
if (count(array_unique($skus)) !== 4 || array_filter($skus, static fn(string $sku): bool => trim($sku) === '')) {
    throw new RuntimeException('Supply four distinct, nonempty fixture SKUs.');
}

require rtrim($root, '/') . '/app/bootstrap.php';
$manager = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$db = $manager->get(ResourceConnection::class)->getConnection();
if ($db->fetchOne('SELECT DATABASE()') !== $expectedDb) {
    throw new RuntimeException('The connected database does not match PERMISSIONS_TEST_DB.');
}
if ($manager->get(DeploymentConfig::class)->get('remote_storage/driver', 'file') !== 'file') {
    throw new RuntimeException('The integration check requires local media storage.');
}
$manager->get(State::class)->setAreaCode(Area::AREA_CRONTAB);
$manager->configure($manager->get(ConfigLoaderInterface::class)->load(Area::AREA_CRONTAB));

$count = 0;
$check = static function (bool $passes, string $name, string $detail = '') use (&$count): void {
    if (!$passes) {
        throw new RuntimeException('Failed: ' . $name . ($detail === '' ? '' : ' (' . $detail . ')'));
    }
    ++$count;
    echo "PASS $name\n";
};
$path = static fn(string $url): string => trim(rawurldecode((string)parse_url($url, PHP_URL_PATH)), '/');
$checkPaths = static function (array $urls, array $paths, array $expected, string $name) use ($path, $check): void {
    $seen = array_fill_keys(array_map($path, $urls), true);
    $actions = array_keys(array_filter($paths, static fn(string $fixturePath): bool => isset($seen[$fixturePath])));
    $check($actions === $expected, $name, 'actual fixture actions: ' . implode(', ', $actions));
};

$db->query('SET TRANSACTION READ ONLY');
$db->beginTransaction();
try {
    $modules = $manager->get(Manager::class);
    foreach (['KramKit_CatalogPermissions', 'Magento_Sitemap', 'KramKit_SeoSuite', 'KramKit_ProductFeed'] as $module) {
        $check($modules->isEnabled($module), $module . ' is enabled');
    }
    $stores = $manager->get(StoreManagerInterface::class);
    $store = $stores->getStore($storeId);
    $check((bool)$store->isActive(), 'Active storefront store view');
    $stores->setCurrentStore($storeId);
    $policy = $manager->get(Policies::class)->get($storeId, 0);
    $products = $manager->get(ProductRepositoryInterface::class);
    $visible = $manager->get(Visibility::class)->getVisibleInSiteIds();

    $settings = $manager->get(Settings::class);
    $seoConfig = $manager->get(SeoConfig::class);
    $html = $manager->get(HtmlOptions::class);
    $xmlPolicy = $manager->get(SeoPolicy::class);
    $base = Publisher::baseUrl($store);
    $check(in_array(Section::Products, $html->sections($storeId), true), 'SEO HTML product section is enabled');
    $check(
        $settings->enabled($storeId, Document::Index) && !$settings->flag('links_only', $storeId)
            && !$settings->flag('only_salable', $storeId) && $settings->value('products', $storeId) !== '0',
        'LLMS product collection is enabled without stock exclusions'
    );
    $limitValue = $settings->value('limit_products', $storeId);
    $limit = $limitValue === '' ? $settings->limit($storeId) : min(50000, (int)$limitValue);
    $nativeProductCount = $manager->get(CollectionFactory::class)->create()
        ->setStoreId($storeId)->addStoreFilter($storeId)
        ->addAttributeToFilter('status', Status::STATUS_ENABLED)
        ->addAttributeToFilter('visibility', ['in' => $visible])->getSize();
    $check($limit >= $nativeProductCount && $nativeProductCount >= 4, 'LLMS limit covers the public product fixtures');

    $ids = $paths = [];
    $excludedLlms = EntityIds::parse($settings->value('exclude_products', $storeId));
    $excludedHtml = $html->excluded(Section::Products, $storeId);
    $seoXmlEnabled = $seoConfig->enabled($storeId) && $seoConfig->flag('sitemap/xml', $storeId);
    $excludedXml = $seoXmlEnabled ? EntityIds::parse($seoConfig->value('sitemap/xml_exclude_products', $storeId)) : [];
    foreach ($skus as $action => $sku) {
        $product = $products->get($sku, false, $storeId);
        $id = $ids[$action] = (int)$product->getId();
        $check(
            (int)$product->getStatus() === Status::STATUS_ENABLED
                && in_array((int)$product->getVisibility(), $visible, true)
                && in_array((int)$store->getWebsiteId(), array_map('intval', $product->getWebsiteIds()), true),
            $action . ' fixture has native storefront visibility'
        );
        $check($policy->action($id) === $action, $action . ' fixture has the expected guest policy');
        $url = (string)$product->getUrlModel()->getUrl($product, ['_ignore_category' => true, '_nosid' => true]);
        $paths[$action] = $path($url);
        $seoContext = [
            'id' => $id,
            'type' => 'product',
            'identifier' => $product->getData('identifier'),
            'path' => '/' . ltrim(substr($url, strlen($base)), '/'),
            'set' => (int)$product->getAttributeSetId(),
            'filters' => [],
            'sku' => $sku,
            'categories' => array_map('intval', $product->getCategoryIds()),
        ];
        $check(
            !in_array($id, $excludedHtml, true) && !in_array($id, $excludedLlms, true) && !in_array($id, $excludedXml, true)
                && !array_intersect(
                    $seoXmlEnabled ? ['html', 'llms', 'xml'] : ['html', 'llms'],
                    explode(',', (string)$product->getData(EntityExclusions::ATTRIBUTE))
                )
                && $xmlPolicy->eligible(
                    $seoContext,
                    $url,
                    $base,
                    $storeId,
                    (string)$product->getData('kramkit_seo_robots'),
                    (string)$product->getData('kramkit_seo_canonical')
                ),
            $action . ' fixture has no independent SEO exclusion'
        );
    }
    $check(count(array_unique($ids)) === 4 && count(array_unique($paths)) === 4 && !in_array('', $paths, true), 'Distinct fixture IDs and paths');
    if ($seoXmlEnabled && $seoConfig->flag('sitemap/xml_only_salable', $storeId)) {
        $salable = $manager->get(Availability::class)->forProducts(array_values($ids), $storeId);
        foreach ($ids as $action => $id) {
            $check(($salable[$id] ?? false) === true, $action . ' fixture passes the SEO XML stock filter');
        }
    }

    $sitemapActions = static function (iterable $items) use ($ids): array {
        $fixtures = array_fill_keys($ids, true);
        $seen = [];
        foreach ($items as $item) {
            $id = (int)$item->getId();
            if (isset($fixtures[$id])) {
                $seen[$id] = true;
            }
        }
        return array_keys(array_filter($ids, static fn(int $id): bool => isset($seen[$id])));
    };
    $expectedSitemap = ['allow', 'price', 'cart'];
    $native = $manager->get(SitemapProducts::class)->getCollection($storeId);
    $check(is_array($native) && $sitemapActions($native) === $expectedSitemap, 'Magento native sitemap product collection');
    unset($native);
    $batch = $manager->get(BatchSitemapProducts::class)->getCollection($storeId);
    $check($batch instanceof Generator && $sitemapActions($batch) === $expectedSitemap, 'Magento batch sitemap product collection');

    $listing = $manager->get(Listing::class);
    $page = 1;
    $links = [];
    do {
        $htmlPage = $listing->getPage(Section::Products, $page++, $storeId, (int)$store->getRootCategoryId());
        if ($htmlPage === null) {
            throw new RuntimeException('A page is missing from the SEO Suite HTML product directory.');
        }
        array_push($links, ...array_column($htmlPage->links, 'url'));
    } while ($page <= $htmlPage->lastPage);
    $checkPaths($links, $paths, $expectedSitemap, 'SEO Suite HTML product directory');

    $llms = $manager->get(Collector::class)->get($store);
    $checkPaths(array_column($llms['products'] ?? [], 'url'), $paths, ['allow', 'cart'], 'SEO Suite LLMS products');
    foreach ($llms as $entries) {
        $checkPaths(
            array_column($entries, 'url'),
            array_intersect_key($paths, ['price' => true, 'hide' => true]),
            [],
            'LLMS section omits restricted fixture links'
        );
    }

    $feedInput = [
        'name' => 'Read-only public integration preview',
        'store_id' => $storeId,
        'channel' => 'custom',
        'format' => 'jsonl',
        'layout' => '{"fields":{"id":"id","price":"price"}}',
    ];
    $feedDefinition = $manager->get(Profiles::class)->validate($feedInput);
    $definition = $manager->get(Definition::class);
    $reader = $manager->get(Reader::class);
    // Establish that the same catalog and feed code would otherwise produce each fixture offer.
    $baseline = new Analysis($manager->get(Offer::class), $manager->get(Auditor::class), $definition);
    $runner = $manager->get(Runner::class);
    foreach ($skus as $action => $sku) {
        $rows = $reader->rows($storeId, $definition->attributes($feedDefinition), 50, $sku);
        $unrestricted = $baseline->inspect($rows, $feedDefinition, static function (): void {}, true, true);
        $offer = $unrestricted['samples'][0] ?? [];
        $check(
            $unrestricted['counts']['scanned'] === 1 && $unrestricted['counts']['eligible'] === 1
                && ($offer['entity_id'] ?? null) === $ids[$action]
                && ($offer['row']['id'] ?? null) === $sku && ($offer['row']['price'] ?? '') !== '',
            $action . ' fixture is feed-eligible before permission filtering',
            implode(', ', array_keys($unrestricted['codes']))
        );
        $preview = $runner->preview($feedInput, $sku);
        $expectedOffers = $action === 'allow' ? 1 : 0;
        $check(
            $preview['sku'] === $sku && $preview['counts']['scanned'] === $expectedOffers
                && $preview['counts']['eligible'] === $expectedOffers
                && array_column($preview['samples'], 'sku') === ($expectedOffers ? [$sku] : []),
            $action . ' fixture in the guest feed preview'
        );
    }
} finally {
    $db->rollBack();
}
echo "$count public-output checks passed.\n";
