<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Test\Unit;

use KramKit\CatalogPermissions\Model\{Access, CacheInvalidator, Catalog, Memberships, Policies, Policy};
use KramKit\CatalogPermissions\Model\{RuleRepository, RuntimeRules, TargetIndex};
use KramKit\CatalogPermissions\Plugin\GraphQlPage;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\{CacheInterface, ResourceConnection};
use Magento\Framework\App\PageCache\{IdentifierInterface, Kernel};
use Magento\Framework\App\Request\Http as Request;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\TestCase;

class PerformanceTest extends TestCase
{
    private function definition(int $id, array $stores = [], array $groups = []): array
    {
        return ['rule_id' => $id, 'priority' => $id, 'version' => 2, 'action' => 'hide', 'status' => 'active',
            'target' => 'skus', 'store_ids' => $stores, 'group_ids' => $groups];
    }

    public function testCacheLookupRequiresNoTargetsAndFirstProductBatchesOnlyApplicableRules(): void
    {
        $catalog = $this->createMock(Catalog::class);
        $called = false;
        $catalog->expects(self::once())->method('prefetch')->with(2, [1, 3]);
        $catalog->expects(self::exactly(2))->method('targets')->willReturnCallback(
            static function (array $rule) use (&$called): array {
                $called = true;
                return [[$rule['rule_id'] => true], []];
            }
        );
        $rules = [$this->definition(1), $this->definition(2, [3]), $this->definition(3, [], [1]),
            ['action' => 'allow', 'target' => 'all'] + $this->definition(4), $this->definition(5)];
        $policy = new Policy($rules, 2, 1, $catalog, defer: true);
        self::assertNotEmpty($policy->fingerprint());
        self::assertSame('allow', $policy->action(0));
        self::assertFalse($called);
        self::assertSame('hide', $policy->action(1));
        self::assertSame('allow', $policy->action(2));
        self::assertSame([false, [1, 3]], $policy->filter(false, false));
        self::assertTrue($called);
    }

    public function testCustomerConditionsRunBeforeSelectingCatalogDefaultAndNeverApplyToGuests(): void
    {
        $tree = ['join' => 'all', 'items' => [
            ['field' => 'customer.group_id', 'op' => 'eq', 'value' => '1']
        ]];
        $other = $tree;
        $other['items'][0]['value'] = '2';
        $catalog = $this->createMock(Catalog::class);
        $catalog->expects(self::once())->method('matchingCustomerRules')
            ->with([1 => $other, 2 => $tree], 2, 11)->willReturn([2 => true]);
        $catalog->expects(self::never())->method('targets');
        $catalog->expects(self::never())->method('prefetch');
        $rules = [
            ['target' => 'all', 'customer_conditions' => $other] + $this->definition(1),
            ['target' => 'all', 'action' => 'allow', 'customer_conditions' => $tree] + $this->definition(2),
            ['target' => 'all'] + $this->definition(3)
        ];
        $buyer = new Policy($rules, 2, 1, $catalog, customerId: 11, defer: true);
        $guest = new Policy($rules, 2, 0, $catalog, defer: true);
        self::assertSame(2, $buyer->rule(0)['rule_id']);
        self::assertSame('allow', $buyer->action(7));
        self::assertSame('hide', $guest->action(7));
    }

    public function testBuyerSnapshotIsConsumedOnlyForItsStoreAndCustomerAndClearedOnReset(): void
    {
        $select = $this->createStub(\Magento\Framework\DB\Select::class);
        foreach (['from', 'join', 'joinLeft', 'where'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $db = $this->createMock(AdapterInterface::class);
        $db->method('select')->willReturn($select);
        $db->method('quoteInto')->willReturn('s.store_id = 2');
        $db->method('getTransactionLevel')->willReturn(0);
        $buyer = ['company' => 'North', 'role' => 'buyer'];
        $viewer = ['company' => 'North', 'role' => 'viewer'];
        $group = ['group_id' => '1'];
        $db->expects(self::exactly(6))->method('fetchRow')->willReturnOnConsecutiveCalls(
            $group + $buyer, false, false, $viewer, $group + $buyer, $viewer
        );
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($db);
        $resource->method('getTableName')->willReturnArgument(0);
        $members = new Memberships($resource, $this->createStub(CacheInvalidator::class),
            $this->createStub(\Magento\Customer\Model\Config\Share::class));
        self::assertSame(1, $members->groupWithMembership(2, 11));
        self::assertSame([], $members->forBuyer(3, 11));
        self::assertSame([], $members->forBuyer(2, 12));
        self::assertSame($buyer, $members->forBuyer(2, 11));
        self::assertSame($viewer, $members->forBuyer(2, 11));
        self::assertSame(1, $members->groupWithMembership(2, 11));
        $members->_resetState();
        self::assertSame($viewer, $members->forBuyer(2, 11));
    }

    public function testEligibilityIsReusedOnlyWithinAStoreAndGeneration(): void
    {
        $generation = 1;
        $cache = $this->createStub(CacheInvalidator::class);
        $cache->method('generation')->willReturnCallback(static function () use (&$generation): int {
            return $generation;
        });
        $config = $this->createMock(\Magento\Framework\App\Config\ScopeConfigInterface::class);
        $config->expects(self::exactly(4))->method('isSetFlag')->willReturn(true, false, true, false);
        $repo = $this->createStub(RuleRepository::class);
        $repo->method('generation')->willReturn(0);
        $repo->method('all')->willReturn([['target' => 'all'] + $this->definition(1)]);
        $policies = new Policies($repo, $this->createStub(Catalog::class), $cache, $config);
        self::assertTrue($policies->hasActiveRules(2));
        $buyer = $policies->get(2, 1, 10);
        self::assertSame('hide', $buyer->action(12));
        self::assertSame($buyer, $policies->get(2, 1, 10));
        self::assertNotSame($buyer, $policies->get(2, 1, 11));
        self::assertSame('allow', $policies->get(3, 1, 10)->action(12));
        ++$generation;
        self::assertNotSame($buyer, $policies->get(2, 1, 10));
        $policies->_resetState();
        self::assertSame('allow', $policies->get(2, 1, 10)->action(12));
    }

    public function testPriceFlagsDoNotExpandUnrelatedOrCatalogWideTargets(): void
    {
        $catalog = $this->createMock(Catalog::class);
        $catalog->expects(self::never())->method('targets');
        $catalog->expects(self::never())->method('prefetch');
        $hide = $this->definition(1);
        $regular = new Policy([$hide], 2, 1, $catalog, defer: true);
        self::assertFalse($regular->hasHiddenPrices());
        self::assertFalse($regular->hasHiddenPrices());
        $all = ['target' => 'all', 'action' => 'price'] + $this->definition(2);
        self::assertTrue((new Policy([$hide, $all], 2, 1, $catalog, defer: true))->hasHiddenPrices());
        $blocked = ['target' => 'all'] + $hide;
        self::assertFalse((new Policy([$blocked, $all], 2, 1, $catalog, defer: true))->hasHiddenPrices());
    }

    public function testSameRevisionDifferentAssignmentsInvalidatePublicOutput(): void
    {
        $make = function (int $target): Policy {
            $catalog = $this->createStub(Catalog::class);
            $catalog->method('targets')->willReturn([[$target => true], []]);
            return new Policy([$this->definition(1)], 1, 0, $catalog, defer: true);
        };
        $first = $make(2);
        self::assertSame($first->outputFingerprint(), $make(2)->outputFingerprint());
        self::assertNotSame($first->outputFingerprint(), $make(3)->outputFingerprint());
    }

    public function testGroupCacheKeysUseStoreAndCommittedRevisionAndBypassTransactions(): void
    {
        $data = [];
        $revision = 'revision1';
        $level = 0;
        $index = $this->createStub(TargetIndex::class);
        $index->method('revision')->willReturnCallback(static function () use (&$revision): string {
            return $revision;
        });
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturnCallback(static function ($key) use (&$data) {
            return $data[$key] ?? false;
        });
        $cache->method('save')->willReturnCallback(static function ($value, $key) use (&$data): bool {
            $data[$key] = $value;
            return true;
        });
        $db = $this->createStub(AdapterInterface::class);
        $db->method('getTransactionLevel')->willReturnCallback(static function () use (&$level): int {
            return $level;
        });
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($db);
        $repo = $this->createMock(RuleRepository::class);
        $repo->expects(self::exactly(5))->method('activeDefinitions')->willReturn([
            $this->definition(1, [1], [1]), $this->definition(2, [2]), $this->definition(3)
        ]);
        $runtime = new RuntimeRules($repo, $index, $resource, $cache);
        self::assertSame([1, 3], array_column($runtime->candidates(1, 1), 'rule_id'));
        self::assertSame([1, 3], array_column($runtime->candidates(1, 1), 'rule_id'));
        self::assertSame([3], array_column($runtime->candidates(1, 0), 'rule_id'));
        self::assertSame([2, 3], array_column($runtime->candidates(2, 1), 'rule_id'));
        $level = 1;
        $revision = 'revision2';
        $runtime->candidates(1, 1);
        self::assertCount(3, $data);
        $level = 0;
        $runtime->candidates(1, 1);
        self::assertCount(4, $data);
    }

    public function testGraphQlCacheSeparatesAccountsAndRolesAndRejectsUnverifiedTokens(): void
    {
        $identity = 12;
        $role = 'buyer';
        $access = $this->createStub(Access::class);
        $access->method('storeId')->willReturn(2);
        $access->method('hasStoreRules')->willReturn(true);
        $access->method('cacheVariation')->willReturnCallback(static function () use (&$role) {
            return 'same-store-' . $role;
        });
        $user = $this->createStub(UserContextInterface::class);
        $user->method('getUserType')->willReturnCallback(static function () use (&$identity) {
            return $identity ? UserContextInterface::USER_TYPE_CUSTOMER : UserContextInterface::USER_TYPE_GUEST;
        });
        $user->method('getUserId')->willReturnCallback(static function () use (&$identity) {
            return $identity;
        });
        $request = $this->createStub(Request::class);
        $request->method('isGet')->willReturn(true);
        $request->method('getContent')->willReturn('');
        $request->method('getHeader')->willReturnCallback(static fn ($header) =>
            $header === 'Authorization' ? 'Bearer fixture' : false);
        $access->method('group')->willReturn(7);
        $context = $this->createMock(\Magento\Framework\App\Http\Context::class);
        $context->expects(self::once())->method('setValue')->with('customer_group', '7', 0);
        $plugin = new GraphQlPage($access, $request, $user, $context);
        $identifier = $this->createStub(IdentifierInterface::class);
        $kernel = $this->createStub(Kernel::class);
        $key = $plugin->afterGetValue($identifier, 'native');
        self::assertSame('hit', $plugin->aroundLoad($kernel, static fn () => 'hit'));
        $role = 'viewer';
        self::assertNotSame($key, $plugin->afterGetValue($identifier, 'native'));
        $role = 'buyer';
        $identity = 13;
        self::assertNotSame($key, $plugin->afterGetValue($identifier, 'native'));
        $identity = 0;
        self::assertFalse($plugin->aroundLoad($kernel, static fn () => 'hit'));
    }

    public function testBrokenCacheFallsBackToStoreRules(): void
    {
        $index = $this->createStub(TargetIndex::class);
        $index->method('revision')->willReturn('revision');
        $cache = $this->createStub(CacheInterface::class);
        $cache->method('load')->willReturn('{"truncated":');
        $cache->method('save')->willThrowException(new \RuntimeException('Storage unavailable'));
        $db = $this->createStub(AdapterInterface::class);
        $db->method('getTransactionLevel')->willReturn(0);
        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($db);
        $repo = $this->createStub(RuleRepository::class);
        $repo->method('activeDefinitions')->willReturn([$this->definition(1, [2])]);
        $runtime = new RuntimeRules($repo, $index, $resource, $cache);
        self::assertTrue($runtime->active(2));
        self::assertFalse($runtime->active(1));
        self::assertSame([1], array_column($runtime->candidates(2, 0), 'rule_id'));
    }

    public function testOnlySuccessfulCacheableGetCanPopulateProtectedGraphQlCache(): void
    {
        $access = $this->createStub(Access::class);
        $access->method('storeId')->willReturn(2);
        $access->method('hasStoreRules')->willReturn(true);
        $user = $this->createStub(UserContextInterface::class);
        $user->method('getUserType')->willReturn(UserContextInterface::USER_TYPE_GUEST);
        $request = $this->createStub(Request::class);
        $request->method('getHeader')->willReturn(false);
        $request->method('isGet')->willReturn(true);
        $body = '';
        $request->method('getContent')->willReturnCallback(static function () use (&$body) {
            return $body;
        });
        $context = $this->createStub(\Magento\Framework\App\Http\Context::class);
        $plugin = new GraphQlPage($access, $request, $user, $context);
        $kernel = $this->createStub(Kernel::class);
        foreach ([
            [200, '{"data":{"products":[]}}', 0],
            [200, '{"data":{"products":[]},"errors":[{"message":"error"}]}', 1],
            [200, 'invalid', 1],
            [404, '{"data":{}}', 1],
        ] as [$status, $content, $blocked]) {
            $response = $this->createMock(\Magento\Framework\App\Response\Http::class);
            $response->method('getHttpResponseCode')->willReturn($status);
            $response->method('getHeader')->willReturn(
                \Laminas\Http\Header\CacheControl::fromString('Cache-Control: public, s-maxage=60')
            );
            $response->method('getContent')->willReturn($content);
            $response->expects(self::exactly($blocked))->method('setNoCacheHeaders');
            $plugin->beforeProcess($kernel, $response);
        }
        $body = '{"query":"{storeConfig{code}}"}';
        self::assertFalse($plugin->aroundLoad($kernel, static fn () => 'hit'));
    }
}
