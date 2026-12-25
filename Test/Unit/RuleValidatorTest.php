<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Unit;

use KramKit\CatalogPermissions\Model\RuleValidator;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RuleValidatorTest extends TestCase
{
    public function testNormalizesGuestGroupAndUnicodeSkus(): void
    {
        $validator = $this->validator([[1], [0, 2], ['ABC', '東京']]);
        $rule = $validator->normalize([
            'name' => '  Wholesale  ', 'target' => 'skus', 'action' => 'price',
            'store_ids' => '1, 1', 'group_ids' => ['0', '2', '0'],
            'skus' => " ABC\n東京\nABC\n", 'priority' => '0',
        ]);
        self::assertSame('Wholesale', $rule['name']);
        self::assertSame('draft', $rule['status']);
        self::assertSame(0, $rule['priority']);
        self::assertSame([1], $rule['store_ids']);
        self::assertSame([0, 2], $rule['group_ids']);
        self::assertSame(['ABC', '東京'], $rule['skus']);
        self::assertSame([], $rule['category_ids']);
    }

    public function testCategoryTargetsAreValidatedAndIrrelevantFieldsDiscarded(): void
    {
        $rule = $this->validator([[3, 4]])->normalize([
            'name' => 'Category', 'target' => 'categories', 'action' => 'hide',
            'category_ids' => '3 4 3', 'skus' => ['ignored'], 'status' => 'active',
        ]);
        self::assertSame([3, 4], $rule['category_ids']);
        self::assertSame([], $rule['skus']);
        self::assertSame(100, $rule['priority']);
    }

    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInputs(array $changes): void
    {
        $this->expectException(LocalizedException::class);
        $this->validator([])->normalize($changes + ['name' => 'Rule', 'target' => 'all', 'action' => 'allow']);
    }

    public static function invalidInputs(): array
    {
        return [
            'empty name' => [['name' => '  ']],
            'long name' => [['name' => str_repeat('é', 151)]],
            'invalid status' => [['status' => 'pending']],
            'invalid action' => [['action' => 'deny']],
            'invalid target' => [['target' => 'products']],
            'empty category' => [['target' => 'categories']],
            'empty SKU' => [['target' => 'skus', 'skus' => " \n"]],
            'store zero' => [['store_ids' => [0]]],
            'negative group' => [['group_ids' => [-1]]],
            'fractional priority' => [['priority' => '1.5']],
            'priority out of range' => [['priority' => 100000]],
            'oversized SKU' => [['target' => 'skus', 'skus' => [str_repeat('é', 65)]]],
            'too many IDs' => [['group_ids' => array_fill(0, 5001, 0)]],
        ];
    }

    public function testUnknownSkuIsRejected(): void
    {
        $this->expectException(LocalizedException::class);
        $this->validator([['ABC']])->normalize([
            'name' => 'Rule', 'target' => 'skus', 'action' => 'cart', 'skus' => ['ABC', 'Missing'],
        ]);
    }

    public function testScopeAcceptsGuestButRequiresExistingStoreAndGroup(): void
    {
        $this->validator([[1], [0]])->assertScope(1, 0);
        $this->expectException(LocalizedException::class);
        $this->validator([[1], [0]])->assertScope(1, 2);
    }

    /** @param array<int, array> $results Results for successive existence queries. */
    private function validator(array $results): RuleValidator
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $db = $this->createStub(AdapterInterface::class);
        $db->method('select')->willReturn($select);
        if ($results) {
            $db->method('fetchCol')->willReturnOnConsecutiveCalls(...$results);
        }
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($db);
        $resource->method('getTableName')->willReturnArgument(0);
        return new RuleValidator($resource);
    }
}
