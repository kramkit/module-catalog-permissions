<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Unit;

use KramKit\CatalogPermissions\Model\RuleRepository;
use KramKit\CatalogPermissions\Model\Transfer;
use Magento\Framework\Exception\InputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ApiTransferTest extends TestCase
{
    public function testRoundTripMaintainsUnicodeMultilineTextAndStableIdentity(): void
    {
        $repository = $this->createMock(RuleRepository::class);
        $repository->method('all')->willReturn([
            15 => [
                'rule_id' => 15,
                'version' => 4,
                'external_id' => 'PIM:15',
                'name' => '=Imported, 東京',
                'target' => 'skus',
                'skus' => ['00-東京', 'A,B'],
                'status' => 'active',
                'group_ids' => [0, 2],
                'message' => "'Keep \"quotes\"\nand line breaks.",
                'conditions' => [],
                'action' => 'price',
            ],
            19 => ['rule_id' => 19, 'version' => 3, 'name' => 'Local', 'target' => 'all', 'action' => 'allow'],
        ]);
        $repository->expects($this->once())->method('saveMany')->willReturnCallback(
            static function (array $rules): array {
                self::assertCount(2, $rules);
                self::assertArrayNotHasKey('rule_id', $rules[0]);
                self::assertArrayNotHasKey('version', $rules[0]);
                self::assertSame('PIM:15', $rules[0]['external_id']);
                self::assertSame('=Imported, 東京', $rules[0]['name']);
                self::assertSame(['00-東京', 'A,B'], $rules[0]['skus']);
                self::assertSame([0, 2], $rules[0]['group_ids']);
                self::assertSame("'Keep \"quotes\"\nand line breaks.", $rules[0]['message']);
                self::assertSame('', $rules[0]['conditions']);
                self::assertSame('19', $rules[1]['rule_id']);
                self::assertSame('3', $rules[1]['version']);
                return $rules;
            }
        );
        $transfer = new Transfer($repository);
        $csv = $transfer->export();
        self::assertStringContainsString("'=Imported", $csv);
        self::assertSame(2, $transfer->import("\xef\xbb\xbf" . $csv));
    }

    public function testLegacyConversionProducesAReviewableDraft(): void
    {
        $repository = $this->createMock(RuleRepository::class);
        $repository->expects($this->once())->method('saveMany')->willReturnCallback(
            static function (array $rules): array {
                self::assertSame('ERP-1', $rules[0]['external_id']);
                self::assertSame('Supplies', $rules[0]['name']);
                self::assertSame('draft', $rules[0]['status']);
                self::assertSame(['東京', 'ABC'], $rules[0]['skus']);
                self::assertSame('price', $rules[0]['action']);
                return $rules;
            }
        );
        $transfer = new Transfer($repository);
        $native = $transfer->convertLegacyCsv(
            "Key,Label,Items,Active\r\nERP-1,Supplies,\"[\"\"東京\"\",\"\"ABC\"\"]\",1\r\n",
            ['external_id' => 'Key', 'name' => 'Label', 'skus' => 'Items'],
            ['target' => 'skus', 'action' => 'price']
        );
        self::assertSame(1, $transfer->import($native));
    }

    #[DataProvider('invalidCsv')]
    public function testInvalidInputPreventsAllWrites(string $csv): void
    {
        $repository = $this->createMock(RuleRepository::class);
        $repository->expects($this->never())->method('saveMany');
        $this->expectException(InputException::class);
        (new Transfer($repository))->import($csv);
    }

    public static function invalidCsv(): array
    {
        return [
            'incorrect header without any data' => ["id,title,state\n"],
            'missing identity' => ["name,target,action\nRule,all,allow\n"],
            'malformed JSON list' => ["external_id,name,target,action,skus\nPIM-1,Rule,skus,hide,{}\n"],
            'missing last cell' => ["external_id,name,target,action\nPIM-1,Rule,all\n"],
            'duplicate header' => ["external_id,name,name,target,action\nPIM-1,Rule,Rule,all,hide\n"],
            'unclosed quote after a valid row' => [
                "external_id,name,target,action,message\nPIM-1,Rule,all,allow,Good\nPIM-2,Other,all,hide,\"Bad",
            ],
            'invalid UTF-8' => ["external_id,name,target,action\nPIM-1,\xff,all,hide\n"],
        ];
    }
}
