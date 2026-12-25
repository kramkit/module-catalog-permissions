<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Unit;

use KramKit\CatalogPermissions\Model\Api\CartSummary;
use KramKit\CatalogPermissions\Plugin\CartAddresses;
use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Framework\Webapi\Rest\Request;
use Magento\Quote\Model\Quote;
use PHPUnit\Framework\TestCase;

class CartAddressesTest extends TestCase
{
    private function lookups(string $path = '/V1/carts/mine', bool $get = true): CartAddresses
    {
        $request = $this->createStub(Request::class);
        $request->method('isGet')->willReturn($get);
        $request->method('getPathInfo')->willReturn($path);
        return new CartAddresses($request, $this->createStub(CartSummary::class));
    }

    private function quote(callable $during): Quote
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('__call')->with('getCustomerId', [])->willReturn(12);
        $quote->expects(self::once())->method('collectTotals')->willReturnCallback($during);
        return $quote;
    }

    public function testOnlyMissingDefaultsForTheCurrentBuyerAreReusedInsideOnePass(): void
    {
        $accounts = $this->createStub(AccountManagementInterface::class);
        $plugin = $this->lookups();
        $calls = [];
        $fetch = static function ($id) use (&$calls) {
            $calls[] = (int)$id;
            return null;
        };
        $plugin->collect($this->quote(static function () use ($plugin, $accounts, $fetch) {
            foreach ([12, '12', 29, 29] as $id) {
                self::assertNull($plugin->aroundGetDefaultBillingAddress($accounts, $fetch, $id));
            }
            foreach ([12, 12] as $id) {
                self::assertNull($plugin->aroundGetDefaultShippingAddress($accounts, $fetch, $id));
            }
        }));
        $plugin->aroundGetDefaultBillingAddress($accounts, $fetch, 12);
        self::assertSame([12, 29, 29, 12, 12], $calls);
    }

    public function testAddressesAreNeverSharedAndExceptionsClearThePass(): void
    {
        $accounts = $this->createStub(AccountManagementInterface::class);
        $plugin = $this->lookups();
        $first = $this->createStub(AddressInterface::class);
        $second = $this->createStub(AddressInterface::class);
        try {
            $plugin->collect($this->quote(static function () use ($plugin, $accounts, $first, $second) {
                $plugin->aroundGetDefaultShippingAddress($accounts, static fn () => null, 12);
                foreach ([$first, $second] as $address) {
                    self::assertSame($address, $plugin->aroundGetDefaultBillingAddress(
                        $accounts, static fn () => $address, 12
                    ));
                }
                throw new \RuntimeException('Collector failed');
            }));
            self::fail('Expected the collector failure.');
        } catch (\RuntimeException $failure) {
            self::assertSame('Collector failed', $failure->getMessage());
        }
        self::assertSame($first, $plugin->aroundGetDefaultShippingAddress($accounts, static fn () => $first, 12));
    }

    public function testTotalsEndpointsAndWritesUseEveryLookup(): void
    {
        $accounts = $this->createStub(AccountManagementInterface::class);
        foreach ([$this->lookups('/V1/carts/mine/totals'), $this->lookups('/V1/carts/mine', false)] as $plugin) {
            $plugin->collect($this->quote(static function () use ($plugin, $accounts) {
                $address = $plugin->aroundGetDefaultBillingAddress($accounts, static fn () => null, 12);
                self::assertNull($address);
                self::assertSame('changed', $plugin->aroundGetDefaultBillingAddress(
                    $accounts, static fn () => 'changed', 12
                ));
            }));
        }
    }
}
