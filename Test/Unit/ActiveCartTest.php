<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Unit;

use KramKit\CatalogPermissions\Model\Access;
use KramKit\CatalogPermissions\Model\Policy;
use KramKit\CatalogPermissions\Plugin\ActiveCart;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\QuoteRepository\LoadHandler;
use PHPUnit\Framework\TestCase;

class ActiveCartTest extends TestCase
{
    public function testMissingLineForcesTotalsRefreshEvenWhenTheCollectionIsEmpty(): void
    {
        $access = $this->createStub(Access::class);
        $policy = $this->createStub(Policy::class);
        $policy->method('hasRules')->willReturn(true);
        $access->method('current')->willReturn($policy);
        $quote = $this->createMock(Quote::class);
        $quote->method('getIsActive')->willReturn(true);
        $quote->method('getItemsCount')->willReturn(1);
        $quote->method('getAllVisibleItems')->willReturn([]);
        $quote->method('getItemsCollection')->willReturn([]);
        $quote->expects(self::once())->method('setData')->with('kramkit_catalog_changed', true);
        $quote->expects(self::once())->method('__call')->with('setTotalsCollectedFlag', [false])->willReturnSelf();
        $quote->expects(self::once())->method('collectTotals')->willReturnSelf();
        (new ActiveCart($access, $this->createStub(ResourceConnection::class)))->beforeLoad($this->createStub(LoadHandler::class), $quote);
    }

    public function testNativeCartIsUntouchedWithoutRules(): void
    {
        $access = $this->createStub(Access::class);
        $access->method('current')->willReturn($this->createStub(Policy::class));
        $quote = $this->createMock(Quote::class);
        $quote->method('getIsActive')->willReturn(true);
        $quote->expects(self::never())->method('getItemsCollection');
        $quote->expects(self::never())->method('collectTotals');
        (new ActiveCart($access, $this->createStub(ResourceConnection::class)))->beforeLoad($this->createStub(LoadHandler::class), $quote);
    }

    public function testMissingRestrictedOptionRemovesItsParentEvenWhenTheVisibleCountMatches(): void
    {
        $policy = $this->createStub(Policy::class);
        $policy->method('hasRules')->willReturn(true);
        $policy->method('action')->willReturnCallback(static fn (int $id) => $id === 17 ? 'price' : 'allow');
        $access = $this->createMock(Access::class);
        $access->expects(self::once())->method('current')->willReturn($policy);
        $parent = $this->createMock(Item::class);
        $parent->method('getId')->willReturn(5);
        $parent->method('getProductType')->willReturn('configurable');
        $parent->expects(self::atLeastOnce())->method('isDeleted')->with(true);
        $quote = $this->createMock(Quote::class);
        $quote->method('getIsActive')->willReturn(true);
        $quote->method('getItemsCount')->willReturn(1);
        $quote->method('getId')->willReturn(9);
        $quote->method('getAllVisibleItems')->willReturn([$parent]);
        $quote->method('getItemsCollection')->willReturn([$parent]);
        $quote->expects(self::once())->method('setData')->with('kramkit_catalog_changed', true);
        $quote->method('__call')->willReturnSelf();
        $quote->expects(self::once())->method('collectTotals');
        $query = $this->createStub(Select::class);
        $query->method('from')->willReturnSelf();
        $query->method('where')->willReturnSelf();
        $db = $this->createMock(AdapterInterface::class);
        $db->method('select')->willReturn($query);
        $db->expects(self::once())->method('fetchAll')->with($query)
            ->willReturn([['parent_item_id' => 5, 'product_id' => 17]]);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($db);
        (new ActiveCart($access, $resource))->beforeLoad($this->createStub(LoadHandler::class), $quote);
    }
}
