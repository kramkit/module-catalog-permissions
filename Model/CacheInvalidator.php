<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\PageCache\Model\Config;

class CacheInvalidator implements ObserverInterface
{
    private int $generation = 0;

    public function __construct(
        private readonly TypeListInterface $types,
        private readonly ManagerInterface $events,
        private readonly TargetIndex $index,
        private readonly Config $config,
        private readonly ResourceConnection $resource
    ) {
    }

    public function execute(Observer $observer): void
    {
        $this->clean();
    }

    public function generation(): int
    {
        return $this->generation;
    }

    /** Called in the same transaction as rule changes. A failed preflight rolls the changes back. */
    public function queue(array $stores): int
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('kramkit_catalog_permission_refresh');
        $db->insert($table, ['stores' => json_encode($stores, JSON_THROW_ON_ERROR)]);
        $id = (int)$db->lastInsertId($table);
        // Change the cache key atomically with the rule, before post-commit work.
        $this->index->rotateRules();
        $this->events->dispatch('kramkit_permissions_changed', ['store_ids' => $stores]);
        return $id;
    }

    public function pending(?int $id = null): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('kramkit_catalog_permission_refresh');
        $query = $db->select()->from($table)->order('refresh_id')->limit(100);
        if ($id !== null) {
            $query->where('refresh_id = ?', $id);
        }
        foreach ($db->fetchAll($query) as $row) {
            try {
                $this->clean(json_decode($row['stores'], true, 4, JSON_THROW_ON_ERROR));
                $db->delete($table, ['refresh_id = ?' => (int)$row['refresh_id']]);
            } catch (\Throwable $error) {
                throw new LocalizedException(
                    __('The rules were saved. Cache refresh is pending. Run catalog permission verification with --reindex.'),
                    $error instanceof \Exception ? $error : null
                );
            }
        }
    }

    public function membershipChanged(): void
    {
        // Only this buyer changes audience. Old keys are unreachable and public exports are unchanged.
        ++$this->generation;
    }

    public function clean(array $stores = []): void
    {
        ++$this->generation;
        // Scoped changes rotate application keys. Purge external pages on first activation as well.
        foreach ($stores as $store) {
            $this->index->invalidate((int)$store);
        }
        if (!$stores || (int)$this->config->getType() === Config::VARNISH) {
            $available = $this->types->getTypeLabels();
            foreach (['block_html', 'graphql_query_resolver_result', 'full_page'] as $type) {
                if (isset($available[$type])) {
                    $this->types->cleanType($type);
                }
            }
            $this->events->dispatch('adminhtml_cache_refresh_type', ['type' => 'full_page']);
        }
        $this->events->dispatch('kramkit_permissions_changed', ['store_ids' => $stores]);
    }
}
