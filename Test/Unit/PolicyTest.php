<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Unit;

use KramKit\CatalogPermissions\Model\Catalog;
use KramKit\CatalogPermissions\Model\Policy;
use PHPUnit\Framework\TestCase;

class PolicyTest extends TestCase
{
    public function testPriorityAndRuleIdResolveOverlaps(): void
    {
        $catalog = $this->createStub(Catalog::class);
        $catalog->method('targets')->willReturnCallback(static fn (array $rule): array => match ($rule['rule_id']) {
            1 => [[10 => true, 11 => true], []],
            2 => [[10 => true, 12 => true], []],
            default => [[], []],
        });
        $policy = new Policy([
            self::rule(3, 20, 'all', 'price'),
            self::rule(2, 10, 'skus', 'hide'),
            self::rule(1, 10, 'skus', 'allow'),
        ], 1, 0, $catalog);

        self::assertSame('allow', $policy->action(10));
        self::assertSame('allow', $policy->action(11));
        self::assertSame('hide', $policy->action(12));
        self::assertSame('price', $policy->action(99));
        self::assertTrue($policy->hasHiddenPrices());
        self::assertSame([false, [12]], $policy->filter(false, false));
        self::assertSame([true, [10, 11]], $policy->filter(false, true));
    }

    public function testOnlyActiveRulesForTheStoreAndGroupApplyIncludingGuests(): void
    {
        $catalog = $this->createMock(Catalog::class);
        $catalog->expects(self::never())->method('targets');
        $rules = [
            self::rule(1, 1, 'all', 'hide', ['status' => 'draft']),
            self::rule(2, 2, 'all', 'hide', ['status' => 'disabled']),
            self::rule(3, 3, 'all', 'hide', ['store_ids' => [2]]),
            self::rule(4, 4, 'all', 'hide', ['group_ids' => [1]]),
            self::rule(5, 5, 'all', 'cart', ['store_ids' => [1], 'group_ids' => [0]]),
        ];
        $guest = new Policy($rules, 1, 0, $catalog);
        self::assertTrue($guest->hasRules());
        self::assertSame('cart', $guest->action(10));
        self::assertFalse($guest->hasHiddenPrices());
        self::assertSame([false, []], $guest->filter(false, true));

        $member = new Policy($rules, 1, 1, $catalog);
        self::assertSame('hide', $member->action(10));
        $otherStore = new Policy($rules, 3, 2, $catalog);
        self::assertFalse($otherStore->hasRules());
        self::assertSame('allow', $otherStore->action(10));
    }

    public function testCategoryDecisionsAndApiPriceFilteringAreIndependent(): void
    {
        $catalog = $this->createStub(Catalog::class);
        $catalog->method('targets')->willReturnCallback(static fn (array $rule): array => match ($rule['rule_id']) {
            1 => [[10 => true], [4 => true, 5 => true]],
            2 => [[11 => true], [5 => true, 6 => true]],
            3 => [[12 => true], []],
        });
        $policy = new Policy([
            self::rule(1, 1, 'categories', 'hide'),
            self::rule(2, 2, 'categories', 'allow'),
            self::rule(3, 3, 'skus', 'price'),
            self::rule(4, 4, 'all', 'hide'),
        ], 1, 0, $catalog);
        self::assertTrue($policy->categoryHidden(4));
        self::assertTrue($policy->categoryHidden(5));
        self::assertFalse($policy->categoryHidden(6));
        self::assertTrue($policy->categoryHidden(7));
        self::assertSame([true, [6]], $policy->filter(true, false));
        self::assertSame('price', $policy->action(12));
        self::assertSame([true, [11, 12]], $policy->filter(false, false));
        self::assertSame([true, [11]], $policy->filter(false, true));
    }

    public function testTraceIncludesAllMatchingRulesInPriorityOrder(): void
    {
        $catalog = $this->createStub(Catalog::class);
        $catalog->method('targets')->willReturnCallback(static fn (array $rule): array =>
            [$rule['rule_id'] === 1 ? [10 => true] : [11 => true], []]);
        $rules = [
            self::rule(4, 4, 'all', 'hide'),
            self::rule(2, 2, 'skus', 'price'),
            self::rule(1, 1, 'skus', 'allow'),
            self::rule(3, 3, 'all', 'cart'),
            self::rule(5, 0, 'all', 'hide', ['status' => 'draft']),
        ];
        $policy = new Policy($rules, 1, 0, $catalog, 10);
        self::assertSame('allow', $policy->action(10));
        self::assertSame([1, 3, 4], array_column($policy->matches(), 'rule_id'));
    }

    public function testPriceIsExcludedFromApiButCartRestrictionIsVisible(): void
    {
        $catalog = $this->createStub(Catalog::class);
        $catalog->method('targets')->willReturnCallback(static fn (array $rule): array =>
            [$rule['rule_id'] === 1 ? [10 => true] : [20 => true], []]);
        $policy = new Policy([
            self::rule(1, 1, 'skus', 'price'),
            self::rule(2, 2, 'skus', 'cart'),
        ], 1, 0, $catalog);

        self::assertTrue($policy->hasHiddenPrices());
        self::assertSame('allow', $policy->action(30));
        self::assertSame('cart', $policy->action(20));
        self::assertSame([false, []], $policy->filter(false, false));
        self::assertSame([false, [10]], $policy->filter(false, true));
        self::assertSame([false, []], $policy->filter(true, true));
    }

    private static function rule(int $id, int $priority, string $target, string $action, array $extra = []): array
    {
        return $extra + [
            'rule_id' => $id, 'priority' => $priority, 'status' => 'active',
            'store_ids' => [], 'group_ids' => [], 'target' => $target, 'action' => $action,
        ];
    }
}
