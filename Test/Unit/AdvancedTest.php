<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Unit;

use KramKit\CatalogPermissions\Model\{Access, Catalog, Conditions, Policy, RuleValidator};
use KramKit\CatalogPermissions\Plugin\SearchFilter;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AdvancedTest extends TestCase
{
    private function validator(): RuleValidator
    {
        return new RuleValidator($this->createStub(ResourceConnection::class));
    }

    public function testEmptyEditorAndNestedImportAreEquivalent(): void
    {
        $rule = $this->validator()->normalize(['name' => 'Private offers', 'target' => 'all', 'action' => 'price',
            'customer_conditions' => '[]', 'conditions' => '{"join":"any","items":[]}',
            'starts_at' => '2028-02-29T08:15', 'ends_at' => '2028-03-01 00:00',
            'roles' => 'buyer, reviewer, buyer', 'companies' => ['East', 'West'], 'variants' => 'exact']);
        self::assertSame([], $rule['customer_conditions']);
        self::assertSame([], $rule['conditions']);
        self::assertSame(['buyer', 'reviewer'], $rule['roles']);
        self::assertSame(['East', 'West'], $rule['companies']);
        self::assertFalse(Policy::withinWindow($rule, '2028-02-29 08:14'));
        self::assertTrue(Policy::withinWindow($rule, '2028-02-29 08:15'));
        self::assertFalse(Policy::withinWindow($rule, '2028-03-01 00:00'));
    }

    public function testProductAndCustomerTreesAreSeparated(): void
    {
        $conditions = new Conditions($this->createStub(ResourceConnection::class));
        $tree = ['join' => 'all', 'items' => [
            ['join' => 'any', 'items' => [['field' => 'product.type_id', 'op' => 'in', 'value' => 'simple,bundle']]],
            ['field' => 'product.attribute_set_id', 'op' => 'gte', 'value' => '10']
        ]];
        self::assertSame($tree, $conditions->normalize(json_encode($tree), 'product'));
        $this->expectException(LocalizedException::class);
        $conditions->normalize($tree, 'customer');
    }

    public static function invalidValues(): array
    {
        return [
            [['cta' => 'quote', 'path' => '//example.invalid']],
            [['cta' => 'custom', 'path' => 'account/../index']],
            [['cta' => 'private']],
            [['starts_at' => '2027-02-29 17:30']],
            [['starts_at' => '2027-01-01 08:00', 'ends_at' => '2027-01-01 08:00']],
            [['companies' => ['Bad Company']]],
            [['conditions' => '{}']],
            [['conditions' => '[null]']],
            [['conditions' => '{"join":"all","items":[{"join":"any","items":[]}]}']],
            [['conditions' => ['join' => 'all', 'items' => array_fill(0, 65,
                ['field' => 'product.sku', 'op' => 'eq', 'value' => 'test'])]]],
        ];
    }

    #[DataProvider('invalidValues')]
    public function testInvalidInputCannotBroadenAudience(array $input): void
    {
        $this->expectException(LocalizedException::class);
        $this->validator()->normalize($input + ['name' => 'T', 'target' => 'all', 'action' => 'hide']);
    }

    public function testCompanyRoleAndScheduleDetermineWinningRule(): void
    {
        $catalog = $this->createStub(Catalog::class);
        $catalog->method('membership')->willReturnCallback(fn (int $store, int $id) =>
            ['company' => $id === 10 ? 'North' : 'South', 'role' => 'buyer']);
        $catalog->method('accepts')->willReturnCallback(fn ($rule, $store, $id, $member) =>
            in_array($member['company'] ?? '', $rule['companies'], true));
        $base = ['store_ids' => [], 'group_ids' => [], 'target' => 'all', 'status' => 'active', 'version' => 1];
        $rules = [
            ['rule_id' => 1, 'priority' => 5, 'action' => 'cart', 'ends_at' => '2000-01-01 00:00'] + $base,
            ['rule_id' => 2, 'priority' => 10, 'action' => 'allow', 'companies' => ['North']] + $base,
            ['rule_id' => 3, 'priority' => 20, 'action' => 'hide'] + $base
        ];
        $north = new Policy($rules, 2, 1, $catalog, 42, 10, 3);
        $south = new Policy($rules, 2, 1, $catalog, 42, 11, 3);
        self::assertNotSame($north->fingerprint(), $south->fingerprint());
        self::assertSame([2, 3], array_column($north->matches(), 'rule_id'));
        self::assertSame('allow', $north->action(42));
        self::assertSame([true, false, true], $north->overlap(42));
        self::assertSame('hide', $south->action(42));
        self::assertSame([true, true, false], $south->overlap(42));
    }

    public function testElasticSuiteAppliesConstraintsBeforeAggregations(): void
    {
        $access = $this->createStub(Access::class);
        $access->method('filter')->willReturnCallback(fn (bool $categories) => $categories ? [true, []] : [false, [23]]);
        $plugin = new SearchFilter($access);
        $request = new class {
            public string $index = 'shop_default_catalog_product';
            public function getIndex(): string
            {
                return $this->index;
            }
        };
        $source = ['aggregations' => ['color' => []], 'query' => ['match_all' => new \stdClass()]];
        $result = $plugin->afterBuildSearchRequest($this, $source, $request);
        self::assertSame(['23'], $result['query']['bool']['must_not'][0]['ids']['values']);
        self::assertSame($source['query'], $result['query']['bool']['must'][0]);
        self::assertSame($source['aggregations'], $result['aggregations']);
        $request->index = 'catalog_category';
        self::assertArrayHasKey('match_none',
            $plugin->afterBuildSearchRequest($this, $source, $request)['query']['bool']['filter'][0]);
        $request->index = 'cms_page';
        self::assertSame($source, $plugin->afterBuildSearchRequest($this, $source, $request));
    }
}
