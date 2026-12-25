<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Unit;

use KramKit\CatalogPermissions\Model\Api\CartSummary;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Total;
use Magento\Quote\Model\Quote\Address\TotalFactory;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Payment;
use Magento\Quote\Model\Quote\QuantityCollector;
use Magento\Quote\Model\Shipping;
use Magento\Quote\Model\ShippingAssignment;
use Magento\Quote\Model\ShippingAssignmentFactory;
use Magento\Quote\Model\ShippingFactory;
use Magento\Store\Model\Store;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CartSummaryTest extends TestCase
{
    private Quote $quote;
    private Item $item;
    private Address $address;
    private AdapterInterface $db;
    private QuantityCollector $quantities;
    private TotalFactory $totals;
    private ResourceConnection $resource;

    protected function setUp(): void
    {
        $this->quote = $this->createStub(Quote::class);
        $this->quote->method('getId')->willReturn(19);
        $this->quote->method('getStore')->willReturn($this->createStub(Store::class));
        $this->quote->method('getPayment')->willReturn($this->createStub(Payment::class));
        $this->item = $this->createStub(Item::class);
        $this->item->method('getId')->willReturn(2);
        $this->item->method('getProduct')->willReturn($this->createStub(Product::class));
        $this->quote->method('getAllVisibleItems')->willReturn([$this->item]);
        $this->address = $this->createStub(Address::class);
        $this->quote->method('getShippingAddress')->willReturn($this->address);
        $this->quote->method('getAllAddresses')->willReturn([$this->createStub(Address::class), $this->address]);
        $this->db = $this->createStub(AdapterInterface::class);
        $this->db->method('quoteIdentifier')->willReturnArgument(0);
        $this->resource = $this->createStub(ResourceConnection::class);
        $this->resource->method('getTableName')->willReturnArgument(0);
        $this->resource->method('getConnection')->willReturn($this->db);
        $this->quantities = $this->createMock(QuantityCollector::class);
        $this->totals = $this->createMock(TotalFactory::class);
    }

    private function summary(bool $enabled = true): CartSummary
    {
        $shipping = $this->createStub(ShippingFactory::class);
        $shipping->method('create')->willReturn((new \ReflectionClass(Shipping::class))->newInstanceWithoutConstructor());
        $assignments = $this->createStub(ShippingAssignmentFactory::class);
        $assignments->method('create')->willReturn((new \ReflectionClass(ShippingAssignment::class))->newInstanceWithoutConstructor());
        return new CartSummary($this->resource, $this->quantities, $this->totals, $shipping, $assignments, $enabled);
    }

    public function testPlainReadUsesNativeCollectorsAndReplacesTheOldSubtotal(): void
    {
        $this->item->method('getProductType')->willReturn('simple');
        $this->db->method('fetchOne')->willReturn('0');
        $total = new Total([], new Json());
        $subtotal = $this->createMock(Total\Subtotal::class);
        $grand = $this->createMock(Total\Grand::class);
        $subtotal->expects(self::once())->method('setCode')->with('subtotal')->willReturnSelf();
        $grand->expects(self::once())->method('setCode')->with('grand_total')->willReturnSelf();
        $subtotal->expects(self::once())->method('collect')->willReturnCallback(
            function ($quote, $assignment, $amount) {
                self::assertSame([$this->item], $assignment->getItems());
                self::assertSame($this->address, $assignment->getShipping()->getAddress());
                $amount->setSubtotal(30)->setBaseSubtotal(30);
            }
        );
        $grand->expects(self::once())->method('collect')->willReturnCallback(
            static function ($quote, $assignment, $amount) use ($grand) {
                $amount->setGrandTotal(30)->setBaseGrandTotal(30);
                return $grand;
            }
        );
        $this->totals->expects(self::exactly(3))->method('create')->willReturnOnConsecutiveCalls(
            $total, $subtotal, $grand
        );
        $this->quantities->expects(self::once())->method('collectItemsQtys')->with($this->quote);
        self::assertTrue($this->summary()->refresh($this->quote));
        self::assertSame(30, $total->getSubtotalWithDiscount());
        self::assertSame(30, $total->getBaseSubtotalInclTax());
    }

    public static function adjustments(): array
    {
        return [
            'multi-shipping' => ['quote', 'getIsMultiShipping', true],
            'coupon' => ['quote', 'getCouponCode', 'SAVE10'],
            'applied rule' => ['quote', 'getAppliedRuleIds', '1'],
            'forced recalculation' => ['quote', 'getTriggerRecollect', true],
            'currency conversion' => ['quote', 'getQuoteCurrencyCode', 'EUR'],
            'free custom price' => ['item', 'getCustomPrice', 0],
            'original custom price' => ['item', 'getOriginalCustomPrice', '22.50'],
            'item tax' => ['item', 'getTaxAmount', '0.01'],
            'item discount' => ['item', 'getDiscountAmount', '3.00'],
        ];
    }

    #[DataProvider('adjustments')]
    public function testAdjustedViewsNeverUsePartialTotals(string $entity, string $method, mixed $value): void
    {
        $this->item->method('getProductType')->willReturn('simple');
        $this->{$entity}->method('__call')->willReturnCallback(
            static fn (string $called) => $called === $method ? $value : null
        );
        $this->totals->expects(self::never())->method('create');
        $this->quantities->expects(self::never())->method('collectItemsQtys');
        self::assertFalse($this->summary()->refresh($this->quote));
    }

    public function testAdjustedOrCompositeCartsRequireTheFullPipeline(): void
    {
        $this->item->method('getProductType')->willReturnOnConsecutiveCalls('configurable', 'simple', 'simple');
        $this->address->method('getCountryId')->willReturnOnConsecutiveCalls('IE', null);
        $this->db->method('fetchOne')->willReturn('1');
        $this->totals->expects(self::never())->method('create');
        $this->quantities->expects(self::never())->method('collectItemsQtys');
        self::assertFalse($this->summary(false)->refresh($this->quote));
        self::assertFalse($this->summary()->refresh($this->quote));
        self::assertFalse($this->summary()->refresh($this->quote));
        self::assertFalse($this->summary()->refresh($this->quote));
    }
}
