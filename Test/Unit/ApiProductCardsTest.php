<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Unit;

use KramKit\CatalogPermissions\Model\Access;
use KramKit\CatalogPermissions\Model\Api\ProductCards;
use KramKit\CatalogPermissions\Model\Catalog;
use KramKit\CatalogPermissions\Model\Policy;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Media\Config as Media;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\DB\Select;
use PHPUnit\Framework\TestCase;

class ApiProductCardsTest extends TestCase
{
    public function testCardsIncludeRedactedPriceProductsAndOmitUnavailableProducts(): void
    {
        $defaults = ['priority' => 10, 'status' => 'active', 'store_ids' => [], 'group_ids' => [], 'target' => 'skus'];
        $rules = [
            ['rule_id' => 1, 'action' => 'hide'] + $defaults,
            ['rule_id' => 2, 'action' => 'price', 'cta' => 'quote', 'path' => 'request-quote'] + $defaults,
        ];
        $catalog = $this->createStub(Catalog::class);
        $catalog->method('targets')->willReturnOnConsecutiveCalls([[1 => true], []], [[2 => true], []]);
        $policy = new Policy($rules, 3, 0, $catalog);
        $access = $this->createStub(Access::class);
        $access->method('storeId')->willReturn(3);
        $access->method('current')->willReturn($policy);
        $media = $this->createStub(Media::class);
        $media->method('getMediaUrl')->willReturn('https://shop.example/media/product.jpg');

        $visibilityIds = [2, 3, 4];
        $visibility = $this->createStub(Visibility::class);
        $visibility->method('getVisibleInSiteIds')->willReturn($visibilityIds);
        $skus = ['price', 'allowed', 'hidden', 'disabled', 'component', 'missing'];
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('addStoreFilter')->with(3)->willReturnSelf();
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->expects($this->exactly(3))->method('addAttributeToFilter')->willReturnCallback(
            static function (string $attribute, mixed $filter) use ($collection, $skus, $visibilityIds): Collection {
                self::assertSame(match ($attribute) {
                    'sku' => ['in' => $skus],
                    'status' => Status::STATUS_ENABLED,
                    'visibility' => ['in' => $visibilityIds],
                }, $filter);
                return $collection;
            }
        );
        $select = $this->createMock(Select::class);
        $select->expects($this->once())->method('where')->with('e.entity_id NOT IN (?)', [1])->willReturnSelf();
        $collection->method('getSelect')->willReturn($select);
        $collection->expects($this->once())->method('setFlag')->with('kramkit_permissions_applied', true);
        $allowed = $this->product(3, 'allowed');
        $price = $this->product(2, 'price');
        $collection->method('getIterator')->willReturn(new \ArrayIterator([
            $allowed,
            $this->product(1, 'hidden'),
            $price,
            $this->product(4, 'disabled', Status::STATUS_DISABLED),
            $this->product(5, 'component', Status::STATUS_ENABLED, Visibility::VISIBILITY_NOT_VISIBLE),
        ]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);

        $urls = $this->createMock(\Magento\UrlRewrite\Model\UrlFinderInterface::class);
        $rewrite = $this->createStub(\Magento\UrlRewrite\Service\V1\Data\UrlRewrite::class);
        $rewrite->method('getEntityId')->willReturn(3);
        $rewrite->method('getRequestPath')->willReturn('allowed.html');
        $category = $this->createStub(\Magento\UrlRewrite\Service\V1\Data\UrlRewrite::class);
        $category->method('getEntityId')->willReturn(3);
        $category->method('getMetadata')->willReturn(['category_id' => 8]);
        $category->method('getRequestPath')->willReturn('category/allowed.html');
        $urls->expects(self::once())->method('findAllByData')->with([
            'entity_type' => 'product', 'entity_id' => [3, 2], 'store_id' => 3,
            'redirect_type' => 0
        ])->willReturn([$category, $rewrite]);
        $cards = (new ProductCards($access, $factory, $visibility, $media, $urls))->get($skus, 3);
        self::assertSame('allowed.html', $allowed->getRequestPath());
        self::assertFalse($price->getRequestPath());
        self::assertSame(['price', 'allowed'], array_column($cards, 'sku'));
        self::assertSame([
            'sku' => 'price',
            'name' => 'Product 東京',
            'description' => null,
            'image_url' => 'https://shop.example/media/product.jpg',
            'url' => 'https://shop.example/price.html',
            'action' => 'PRICE',
            'price_visible' => false,
            'purchase_allowed' => false,
            'cta' => 'QUOTE',
            'cta_path' => 'request-quote',
        ], $cards[0]);
        self::assertSame('Plain short description & details.', $cards[1]['description']);
        self::assertSame('ALLOW', $cards[1]['action']);
        self::assertTrue($cards[1]['price_visible']);
        self::assertTrue($cards[1]['purchase_allowed']);
        self::assertArrayNotHasKey('price', $cards[1]);
    }

    public function testCardsUseOnlyTheActiveStore(): void
    {
        $access = $this->createMock(Access::class);
        $access->method('storeId')->willReturn(3);
        $access->expects($this->never())->method('current');
        $factory = $this->createMock(CollectionFactory::class);
        $factory->expects($this->never())->method('create');
        $cards = new ProductCards($access, $factory, $this->createStub(Visibility::class), $this->createStub(Media::class));
        self::assertSame([], $cards->get(['ABC'], 2));
        self::assertSame([], $cards->get(['ABC'], 0));
    }

    public function testPermissionOnlySelectionSkipsDescriptionsImagesAndUrls(): void
    {
        $access = $this->createStub(Access::class);
        $access->method('storeId')->willReturn(2);
        $access->method('current')->willReturn(new Policy([], 2, 0, $this->createStub(Catalog::class)));
        $media = $this->createMock(Media::class);
        $media->expects(self::never())->method('getMediaUrl');
        $urls = $this->createMock(\Magento\UrlRewrite\Model\UrlFinderInterface::class);
        $urls->expects(self::never())->method('findAllByData');
        $visibility = $this->createStub(Visibility::class);
        $visibility->method('getVisibleInSiteIds')->willReturn([4]);
        $collection = $this->createMock(Collection::class);
        $collection->method('addStoreFilter')->willReturnSelf();
        $collection->expects(self::once())->method('addAttributeToSelect')
            ->with(['status', 'visibility'])->willReturnSelf();
        $collection->method('addAttributeToFilter')->willReturnSelf();
        $items = [];
        foreach (['first', 'second'] as $id => $sku) {
            $product = $this->createPartialMock(Product::class, ['getProductUrl', 'getSku', 'getCategoryId']);
            $product->expects(self::never())->method('getProductUrl');
            $product->method('getSku')->willReturn($sku);
            $items[] = $product->setData([
                'entity_id' => $id + 1, 'status' => 1, 'visibility' => 4, 'small_image' => 'item.jpg'
            ]);
        }
        $collection->method('getIterator')->willReturn(new \ArrayIterator($items));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $cards = (new ProductCards($access, $factory, $visibility, $media, $urls))
            ->get(['second', 'first'], 2, ['sku' => true, 'action' => true]);
        self::assertSame(['second', 'first'], array_column($cards, 'sku'));
        self::assertSame(['ALLOW', 'ALLOW'], array_column($cards, 'action'));
    }

    public function testBatchKeepsExistingPathsAndLeavesAmbiguousAndCategoryUrlsToMagento(): void
    {
        $access = $this->createStub(Access::class);
        $access->method('storeId')->willReturn(3);
        $access->method('current')->willReturn(new Policy([], 3, 0, $this->createStub(Catalog::class)));
        $visibility = $this->createStub(Visibility::class);
        $visibility->method('getVisibleInSiteIds')->willReturn([4]);
        $existing = $this->product(1, 'existing')->setRequestPath('original.html');
        $category = $this->product(2, 'category');
        $category->method('getCategoryId')->willReturn(8);
        $ambiguous = $this->product(3, 'ambiguous');
        $direct = $this->product(4, 'direct');
        $collection = $this->createStub(Collection::class);
        $collection->method('addStoreFilter')->willReturnSelf();
        $collection->method('addAttributeToSelect')->willReturnSelf();
        $collection->method('addAttributeToFilter')->willReturnSelf();
        $collection->method('getIterator')->willReturn(new \ArrayIterator([$existing, $category, $ambiguous, $direct]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $rewrites = [];
        foreach ([[3, 'first.html'], [3, 'other.html'], [4, 'direct.html']] as [$id, $path]) {
            $rewrite = $this->createStub(\Magento\UrlRewrite\Service\V1\Data\UrlRewrite::class);
            $rewrite->method('getEntityId')->willReturn($id);
            $rewrite->method('getRequestPath')->willReturn($path);
            $rewrites[] = $rewrite;
        }
        $urls = $this->createMock(\Magento\UrlRewrite\Model\UrlFinderInterface::class);
        $urls->expects(self::once())->method('findAllByData')->with([
            'entity_type' => 'product', 'entity_id' => [3, 4], 'store_id' => 3, 'redirect_type' => 0
        ])->willReturn($rewrites);
        $cards = (new ProductCards($access, $factory, $visibility, $this->createStub(Media::class), $urls))
            ->get(['existing', 'category', 'ambiguous', 'direct'], 3, ['url' => true]);
        self::assertSame('original.html', $existing->getRequestPath());
        self::assertNull($category->getRequestPath());
        self::assertNull($ambiguous->getRequestPath());
        self::assertSame('direct.html', $direct->getRequestPath());
        self::assertSame('https://shop.example/ambiguous.html', $cards[2]['url']);
    }

    private function product(
        int $id,
        string $sku,
        int $status = Status::STATUS_ENABLED,
        int $visibility = Visibility::VISIBILITY_BOTH
    ): Product {
        $product = $this->createPartialMock(Product::class, ['getProductUrl', 'getSku', 'getCategoryId']);
        $product->expects($this->once())->method('getSku')->willReturn($sku);
        $product->method('getProductUrl')->willReturn('https://shop.example/' . $sku . '.html');
        return $product->setData([
            'entity_id' => $id,
            'sku' => $sku,
            'name' => 'Product 東京',
            'short_description' => '<b>Plain</b> short description &amp; details.',
            'small_image' => '/product.jpg',
            'status' => $status,
            'visibility' => $visibility,
            'price' => 123.45,
            'final_price' => 100,
        ]);
    }
}
