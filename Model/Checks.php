<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

class Checks
{
    private const TABLE = 'kramkit_catalog_permission_check';

    public function __construct(private readonly ResourceConnection $resource, private readonly Simulator $simulator)
    {
    }

    public function all(): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->resource->getTableName(self::TABLE))->order('check_id'));
    }

    public function save(int $store, int $group, int $customerId, string $sku, string $expected): void
    {
        if (!in_array($expected, ['allow', 'hide', 'price', 'cart'], true) || $customerId < 0) {
            throw new LocalizedException(__('Enter a valid buyer and expected permission.'));
        }
        $this->simulator->run($store, $group, $sku, null, $customerId);
        $this->resource->getConnection()->insert($this->resource->getTableName(self::TABLE), [
            'store_id' => $store, 'group_id' => $group, 'customer_id' => $customerId,
            'sku' => trim($sku), 'expected' => $expected
        ]);
    }

    public function delete(int $id): void
    {
        $this->resource->getConnection()->delete($this->resource->getTableName(self::TABLE), ['check_id = ?' => $id]);
    }

    public function run(): array
    {
        $rows = $this->all();
        foreach ($rows as &$row) {
            try {
                $result = $this->simulator->run((int)$row['store_id'], (int)$row['group_id'], $row['sku'],
                    null, (int)$row['customer_id']);
                $row['actual'] = $result['enabled'] ? $result['action'] : 'allow';
            } catch (LocalizedException) {
                $row['actual'] = 'invalid';
            }
            $row['passed'] = $row['actual'] === $row['expected'];
        }
        return $rows;
    }
}
