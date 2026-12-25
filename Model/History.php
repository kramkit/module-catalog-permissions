<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;

class History
{
    private const TABLE = 'kramkit_catalog_permission_history';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly UserContextInterface $user
    ) {
    }

    public function append(string $event, array $rule): void
    {
        $actor = match ((int)$this->user->getUserType()) {
            UserContextInterface::USER_TYPE_ADMIN => 'Admin',
            UserContextInterface::USER_TYPE_INTEGRATION => 'Integration',
            default => 'System',
        };
        $this->resource->getConnection()->insert($this->resource->getTableName(self::TABLE), [
            'rule_id' => $rule['rule_id'], 'event' => $event, 'name' => $rule['name'],
            'version' => $rule['version'], 'actor' => $actor . ' #' . (int)$this->user->getUserId(),
            'snapshot' => json_encode($rule, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
        ]);
    }

    public function recent(): array
    {
        $db = $this->resource->getConnection();
        return $db->fetchAll($db->select()->from($this->resource->getTableName(self::TABLE),
            ['history_id', 'rule_id', 'name', 'event', 'actor', 'version', 'created_at'])
            ->order('history_id DESC')->limit(200));
    }

    public function snapshot(int $id): array
    {
        $db = $this->resource->getConnection();
        $row = $db->fetchOne($db->select()->from($this->resource->getTableName(self::TABLE), 'snapshot')
            ->where('history_id = ?', $id));
        if (!$row) {
            throw new NoSuchEntityException(__('Unknown history entry.'));
        }
        return json_decode($row, true, 32, JSON_THROW_ON_ERROR);
    }
}
