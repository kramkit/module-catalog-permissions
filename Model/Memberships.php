<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

class Memberships implements ResetAfterRequestInterface
{
    private const TABLE = 'kramkit_catalog_permission_member';

    private array $prefetched = [];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly CacheInvalidator $cache,
        private readonly \Magento\Customer\Model\Config\Share $sharing
    ) {
    }

    public function all(): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->resource->getTableName(self::TABLE))
            ->order(['website_id', 'customer_id']));
    }

    /** Resolve the signed-in buyer and their website assignment in a single database snapshot. */
    public function groupWithMembership(int $store, int $customerId): int
    {
        $this->prefetched = [];
        if ($customerId <= 0) {
            return 0;
        }
        $db = $this->resource->getConnection();
        $row = $db->fetchRow($db->select()
            ->from(['c' => $this->resource->getTableName('customer_entity')], ['group_id'])
            ->joinLeft(['s' => $this->resource->getTableName('store')], $db->quoteInto('s.store_id = ?', $store), [])
            ->joinLeft(['m' => $this->resource->getTableName(self::TABLE)],
                'm.website_id = s.website_id AND m.customer_id = c.entity_id', ['company', 'role'])
            ->where('c.entity_id = ?', $customerId));
        if (!$row) {
            throw new NoSuchEntityException(__('The customer account is unavailable.'));
        }
        if (!$db->getTransactionLevel()) {
            $this->prefetched[$store][$customerId] = $row['company'] === null
                ? [] : ['company' => $row['company'], 'role' => $row['role']];
        }
        return (int)$row['group_id'];
    }

    public function _resetState(): void
    {
        $this->prefetched = [];
    }

    public function forBuyer(int $store, int $customerId): array
    {
        if (!$customerId) {
            return [];
        }
        $db = $this->resource->getConnection();
        if (isset($this->prefetched[$store][$customerId]) && !$db->getTransactionLevel()) {
            $membership = $this->prefetched[$store][$customerId];
            $this->prefetched = [];
            return $membership;
        }
        return $db->fetchRow($db->select()->from(['m' => $this->resource->getTableName(self::TABLE)], ['company','role'])
            ->join(['s' => $this->resource->getTableName('store')], 's.website_id = m.website_id', [])
            ->where('s.store_id = ?', $store)->where('m.customer_id = ?', $customerId)) ?: [];
    }

    public static function code(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $value)) {
            throw new LocalizedException(__('Use a code of up to 64 letters, numbers, dots, underscores or hyphens.'));
        }
        return $value;
    }

    public function assign(int $websiteId, int $customerId, string $company, string $role): void
    {
        $db = $this->resource->getConnection();
        $stores = $db->fetchCol($db->select()->from($this->resource->getTableName('store'), 'store_id')
            ->where('website_id = ?', $websiteId));
        $website = $db->fetchOne($db->select()->from($this->resource->getTableName('customer_entity'), 'website_id')
            ->where('entity_id = ?', $customerId));
        if ($websiteId < 1 || !$stores || $customerId < 1 || $website === false
            || ($company !== '' && $this->sharing->isWebsiteScope() && (int)$website !== $websiteId)) {
            throw new LocalizedException(__('Choose an existing website and customer.'));
        }
        $table = $this->resource->getTableName(self::TABLE);
        if ($company === '') {
            $db->delete($table, ['website_id = ?' => $websiteId, 'customer_id = ?' => $customerId]);
        } else {
            $db->insertOnDuplicate($table, [
                'website_id' => $websiteId, 'customer_id' => $customerId,
                'company' => self::code($company), 'role' => self::code($role)
            ], ['company', 'role']);
        }
        $this->prefetched = [];
        $this->cache->membershipChanged();
    }
}
