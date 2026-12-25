<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model\PublicOutput;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Module\Manager;
use Magento\Store\Model\StoreManagerInterface;

class StaticSitemaps implements ObserverInterface
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly ResourceConnection $resource,
        private readonly StoreManagerInterface $stores,
        private readonly Manager $modules,
        private readonly LockManagerInterface $locks
    ) {
    }

    public function execute(Observer $observer): void
    {
        $this->invalidate((array)$observer->getEvent()->getData('store_ids'));
    }

    public function invalidate(array $storeIds): void
    {
        if (!$storeIds) {
            $storeIds = array_keys($this->stores->getStores());
        }
        foreach (array_unique(array_map('intval', $storeIds)) as $storeId) {
            if ($storeId > 0) {
                $this->locked($storeId, fn () => $this->removeStore($storeId));
            }
        }
    }

    public function publish(int $storeId, GuestCatalog $catalog, callable $action): mixed
    {
        return $this->locked($storeId, function () use ($storeId, $catalog, $action): mixed {
            $before = $catalog->fingerprint($catalog->freshPolicy($storeId));
            try {
                $result = $action();
            } finally {
                if ($before !== $catalog->fingerprint($catalog->freshPolicy($storeId))) {
                    $this->removeStore($storeId);
                    throw new LocalizedException(__('Catalog permissions changed during sitemap generation. Generate it again.'));
                }
            }
            return $result;
        });
    }

    private function locked(int $storeId, callable $action): mixed
    {
        $key = 'kramkit_cp_sitemaps_' . $storeId;
        if (!$this->locks->lock($key, 30)) {
            throw new LocalizedException(__('A sitemap update is still running for store %1.', $storeId));
        }
        try {
            return $action();
        } finally {
            $this->locks->unlock($key);
        }
    }

    private function removeStore(int $storeId): void
    {
        if ($this->modules->isEnabled('Magento_Sitemap')) {
            $this->removeNative($storeId);
        }
        if ($this->modules->isEnabled('KramKit_SeoSuite')) {
            $prefix = 'rich-' . $storeId;
            $local = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA, DriverPool::FILE);
            $current = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            foreach ($local === $current ? [$local] : [$local, $current] as $directory) {
                $this->remove(
                    $directory,
                    'sitemap/kramkit',
                    $prefix . '.xml',
                    preg_quote($prefix, '~') . '-[0-9]{10}-[a-f0-9]{16}-[1-9][0-9]{0,4}\.xml'
                );
            }
        }
    }

    private function removeNative(int $storeId): void
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::PUB);
        $connection = $this->resource->getConnection();
        $query = $connection->select()->from($this->resource->getTableName('sitemap'), [
            'sitemap_path', 'sitemap_filename',
        ])->where('store_id = ?', $storeId);
        foreach ($connection->fetchAll($query) as $row) {
            $folder = trim((string)$row['sitemap_path'], '/');
            $name = (string)$row['sitemap_filename'];
            if (!preg_match('~\A[a-zA-Z0-9_.-]+\.xml\z~D', $name)
                || preg_match('~(?:^|/)\.\.(?:/|$)|[\\\\:\x00-\x1f]~', $folder)
            ) {
                continue;
            }
            $prefix = preg_quote(str_replace('.xml', '', $name) . '-' . $storeId, '~');
            $this->remove($directory, $folder, $name, $prefix . '-[1-9][0-9]*\.xml');
        }
    }

    private function remove(WriteInterface $directory, string $folder, string $name, string $partPattern): void
    {
        if (!$directory->isDirectory($folder)) {
            return;
        }
        $index = ($folder === '' ? '' : $folder . '/') . $name;
        $this->deleteFile($directory, $index);
        foreach ($directory->read($folder) as $path) {
            if (preg_match('~\A' . $partPattern . '\z~D', basename($path))) {
                $this->deleteFile($directory, $path);
            }
        }
    }

    private function deleteFile(WriteInterface $directory, string $path): void
    {
        if ($directory->isFile($path) && (!$directory->delete($path) || $directory->isFile($path))) {
            throw new LocalizedException(__('A stale sitemap file could not be removed: %1.', $path));
        }
    }
}
