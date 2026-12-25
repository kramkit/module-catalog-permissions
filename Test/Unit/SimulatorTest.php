<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Unit;

use KramKit\CatalogPermissions\Model\Catalog;
use KramKit\CatalogPermissions\Model\Policies;
use KramKit\CatalogPermissions\Model\RuleRepository;
use KramKit\CatalogPermissions\Model\RuleValidator;
use KramKit\CatalogPermissions\Model\Simulator;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\TestCase;

class SimulatorTest extends TestCase
{
    public function testDraftReplacesExistingRuleForPreviewWithoutSaving(): void
    {
        $original = self::rule(7, 'hide');
        $draft = self::rule(7, 'price') + ['version' => 1];
        $validator = $this->createMock(RuleValidator::class);
        $validator->expects(self::once())->method('assertScope')->with(1, 0);
        $validator->expects(self::once())->method('normalize')->with($draft)
            ->willReturn(array_replace($draft, ['status' => 'draft']));
        $repository = $this->createMock(RuleRepository::class);
        $repository->expects(self::once())->method('all')->willReturn([7 => $original]);
        $repository->expects(self::never())->method('save');
        $catalog = $this->createMock(Catalog::class);
        $catalog->expects(self::once())->method('productId')->with('ABC')->willReturn(10);
        $policies = $this->createMock(Policies::class);
        $policies->method('enabled')->with(1)->willReturn(true);
        $result = (new Simulator($repository, $validator, $policies, $catalog))->run(1, 0, ' ABC ', $draft);
        self::assertSame('ABC', $result['sku']);
        self::assertTrue($result['enabled']);
        self::assertSame('price', $result['action']);
        self::assertSame([7], array_column($result['matches'], 'rule_id'));
        self::assertSame('active', $result['matches'][0]['status']);
    }

    public function testNewDraftGetsTemporaryIdAndRespectsExistingPriority(): void
    {
        $draft = self::rule(0, 'hide');
        $validator = $this->createMock(RuleValidator::class);
        $validator->expects(self::once())->method('assertScope')->with(2, 0);
        $validator->method('normalize')->with($draft)->willReturn($draft);
        $repository = $this->createStub(RuleRepository::class);
        $repository->method('all')->willReturn([3 => self::rule(3, 'allow')]);
        $catalog = $this->createMock(Catalog::class);
        $catalog->method('productId')->with('ABC')->willReturn(10);
        $policies = $this->createMock(Policies::class);
        $policies->method('enabled')->with(2)->willReturn(false);
        $result = (new Simulator($repository, $validator, $policies, $catalog))->run(2, 0, 'ABC', $draft);
        self::assertFalse($result['enabled']);
        self::assertSame('allow', $result['action']);
        self::assertSame([3, PHP_INT_MAX], array_column($result['matches'], 'rule_id'));
    }

    public function testUnknownSkuStopsBeforeReadingRules(): void
    {
        $validator = $this->createMock(RuleValidator::class);
        $validator->expects(self::once())->method('assertScope')->with(1, 0);
        $catalog = $this->createMock(Catalog::class);
        $catalog->method('productId')->with('Missing')->willThrowException(new NoSuchEntityException(__('Missing')));
        $repository = $this->createMock(RuleRepository::class);
        $repository->expects(self::never())->method('all');
        $this->expectException(NoSuchEntityException::class);
        (new Simulator($repository, $validator, $this->createStub(Policies::class), $catalog))->run(1, 0, 'Missing');
    }

    private static function rule(int $id, string $action): array
    {
        return [
            'rule_id' => $id, 'priority' => 10, 'status' => 'active',
            'store_ids' => [], 'group_ids' => [0], 'target' => 'all', 'action' => $action,
        ];
    }
}
