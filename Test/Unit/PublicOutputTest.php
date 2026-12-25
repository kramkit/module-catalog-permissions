<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Unit;

use KramKit\CatalogPermissions\Model\Catalog;
use KramKit\CatalogPermissions\Model\Policies;
use KramKit\CatalogPermissions\Model\Policy;
use KramKit\CatalogPermissions\Model\PublicOutput\GuestCatalog;
use KramKit\CatalogPermissions\Model\PublicOutput\StaticSitemaps;
use KramKit\CatalogPermissions\Model\RuleRepository;
use KramKit\CatalogPermissions\Model\TargetIndex;
use KramKit\CatalogPermissions\Plugin\PublicOutput\Feed;
use KramKit\CatalogPermissions\Plugin\PublicOutput\LlmsFingerprint;
use KramKit\CatalogPermissions\Plugin\PublicOutput\SitemapCatalog;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Module\Manager;
use Magento\Sitemap\Model\ResourceModel\Catalog\Category;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class PublicOutputTest extends TestCase
{
    public function testSitemapFiltersHiddenItemsAndKeepsPriceProtectedUrlsAndManualEntries(): void
    {
        [$catalog] = $this->catalog();
        $plugin = new SitemapCatalog($catalog);
        $category = $this->createStub(Category::class);
        $categories = [95 => new DataObject(['id' => 95]), 96 => new DataObject(['id' => 96])];
        self::assertSame([96], array_keys($plugin->afterGetCollection($category, $categories, 4)));

        $products = (static function (): \Generator {
            yield 4 => new DataObject(['id' => 10]);
            yield 5 => new DataObject(['id' => 11]);
            yield 6 => new DataObject(['id' => 12]);
            yield 7 => new DataObject(['url' => 'cms-help']);
        })();
        $filtered = $plugin->afterGetCollection(new \stdClass(), $products, '4');
        self::assertInstanceOf(\Generator::class, $filtered);
        self::assertSame([5, 6, 7], array_keys(iterator_to_array($filtered)));
    }

    public function testFeedExcludesRestrictedOffersAndVariantsAndSignsTheResult(): void
    {
        [$catalog, $entities] = $this->catalog();
        $plugin = new Feed($catalog, $entities, $this->createStub(ResourceConnection::class));
        $products = [];
        foreach ([10, 11, 12, 13, 14, 15] as $id) {
            $products[] = [
                'entity_id' => $id,
                'parent_sku' => $id === 15 ? 'private-parent' : '',
                'parent_id' => $id === 15 ? 10 : 0,
                'category_ids' => [95, 96],
                'parent_category_ids' => [],
            ];
        }
        $summary = $plugin->aroundInspect(
            new \stdClass(),
            static fn (iterable $rows): array => ['rows' => iterator_to_array($rows)],
            $products,
            ['store_id' => 4],
            static function (): void {
            }
        );

        self::assertSame([12, 14], array_column($summary['rows'], 'entity_id'));
        self::assertSame([96], $summary['rows'][0]['category_ids']);
        $plugin->beforeDownload(new \stdClass(), ['summary' => $summary, 'profile_id' => 7], 'feed');
        $summary['catalog_permissions']['fingerprint'] = 'previous-policy';
        $this->expectException(LocalizedException::class);
        $plugin->beforeDownload(new \stdClass(), ['summary' => $summary, 'profile_id' => 7], 'feed');
    }

    public function testLlmsFingerprintChangesWhenGuestPolicyChanges(): void
    {
        [$catalog] = $this->catalog();
        $fingerprint = new LlmsFingerprint($catalog);
        $current = $fingerprint->afterFingerprint(new \stdClass(), 'publication-settings', 4);
        self::assertNotSame('publication-settings', $current);
        self::assertSame($current, $fingerprint->afterFingerprint(new \stdClass(), 'publication-settings', 4));
    }

    public function testInvalidationRemovesOnlyRichSitemapFilesForTheAffectedStore(): void
    {
        $files = [
            'sitemap/kramkit/rich-4.xml',
            'sitemap/kramkit/rich-4-1760000000-0123456789abcdef-1.xml',
            'sitemap/kramkit/rich-4-1760000000-0123456789abcdef-2.xml',
            'sitemap/kramkit/rich-4-notes.xml',
            'sitemap/kramkit/rich-40.xml',
            'sitemap/kramkit/sitemap-0123456789ab.xsl',
        ];
        $directory = $this->createStub(WriteInterface::class);
        $directory->method('isDirectory')->willReturn(true);
        $directory->method('read')->willReturnCallback(static function () use (&$files): array {
            return array_values($files);
        });
        $directory->method('isFile')->willReturnCallback(static function (string $path) use (&$files): bool {
            return in_array($path, $files, true);
        });
        $directory->method('delete')->willReturnCallback(static function (string $path) use (&$files): bool {
            $files = array_diff($files, [$path]);
            return true;
        });
        $filesystem = $this->createStub(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($directory);
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturnCallback(static fn (string $name): bool => $name === 'KramKit_SeoSuite');
        $locks = $this->createMock(LockManagerInterface::class);
        $locks->expects(self::once())->method('lock')->with('kramkit_cp_sitemaps_4', 30)->willReturn(true);
        $locks->expects(self::once())->method('unlock')->with('kramkit_cp_sitemaps_4')->willReturn(true);

        (new StaticSitemaps(
            $filesystem,
            $this->createStub(ResourceConnection::class),
            $this->createStub(StoreManagerInterface::class),
            $modules,
            $locks
        ))->invalidate([4]);

        self::assertSame([
            'sitemap/kramkit/rich-4-notes.xml',
            'sitemap/kramkit/rich-40.xml',
            'sitemap/kramkit/sitemap-0123456789ab.xsl',
        ], array_values($files));
    }

    /** @return array{GuestCatalog, Catalog} */
    private function catalog(): array
    {
        $entities = $this->createStub(Catalog::class);
        $entities->method('targets')->willReturnCallback(static fn (array $rule): array => match ($rule['action']) {
            'hide' => [[10 => true], [95 => true]],
            'price' => [[11 => true], []],
            'cart' => [[13 => true], []],
        });
        $rules = [];
        foreach ([1 => 'hide', 2 => 'price', 3 => 'cart'] as $id => $action) {
            $rules[] = [
                'rule_id' => $id,
                'status' => 'active',
                'priority' => $id,
                'action' => $action,
                'target' => $id === 1 ? 'categories' : 'skus',
                'store_ids' => [4],
                'group_ids' => [0],
            ];
        }
        $policy = new Policy($rules, 4, 0, $entities);
        $policies = $this->createMock(Policies::class);
        $policies->expects(self::atLeastOnce())->method('get')->with(4, 0)->willReturn($policy);
        return [new GuestCatalog(
            $policies,
            $this->createStub(RuleRepository::class),
            $this->createStub(TargetIndex::class)
        ), $entities];
    }
}
