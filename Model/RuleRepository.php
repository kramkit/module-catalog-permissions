<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

class RuleRepository implements ResetAfterRequestInterface
{
    private const TABLE = 'kramkit_catalog_permission_rule';
    private ?array $rules = null;
    private int $generation = 0;

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly RuleValidator $validator,
        private readonly CacheInvalidator $cache,
        private readonly History $history
    ) {
    }

    public function all(): array
    {
        return $this->rules ??= $this->readDefinitions(false);
    }

    /** Fetch a fresh snapshot after reading the committed cache revision. */
    public function activeDefinitions(): array
    {
        return $this->readDefinitions(true);
    }

    private function readDefinitions(bool $active): array
    {
        $db = $this->resource->getConnection();
        $query = $db->select()->from($this->resource->getTableName(self::TABLE))
            ->order(['priority ASC', 'rule_id ASC']);
        if ($active) {
            $query->where('status = ?', 'active');
        }
        $rules = [];
        foreach ($db->fetchAll($query) as $row) {
            $definition = json_decode($row['definition'], true, 32, JSON_THROW_ON_ERROR);
            unset($row['definition']);
            $row['external_id'] ??= '';
            foreach (['rule_id', 'priority', 'version'] as $field) {
                $row[$field] = (int)$row[$field];
            }
            $rules[$row['rule_id']] = $row + $definition + [
                'customer_ids' => [], 'companies' => [], 'roles' => [],
                'conditions' => [], 'customer_conditions' => [], 'variants' => 'linked',
                'starts_at' => '', 'ends_at' => '', 'message' => '', 'cta' => 'default', 'path' => ''
            ];
        }
        return $rules;
    }

    public function get(int $id): array
    {
        return $this->all()[$id] ?? throw new NoSuchEntityException(__('The rule no longer exists.'));
    }

    public function save(array $data): array
    {
        return $this->write([$data], false)[0];
    }

    public function saveMany(array $rules): array
    {
        return $this->write($rules, true);
    }

    public function bulk(array $idToVersion, string $status): void
    {
        if (!$idToVersion || !in_array($status, ['active', 'disabled', 'draft'], true)) {
            throw new LocalizedException(__('Select rules and a valid status.'));
        }
        $rows = [];
        foreach ($idToVersion as $id => $version) {
            $rows[] = ['status' => $status, 'version' => $version] + $this->get((int)$id);
        }
        $this->write($rows, false);
    }

    public function restore(int $historyId, int $expectedCurrentVersion): array
    {
        $rule = $this->history->snapshot($historyId);
        $rule['version'] = $expectedCurrentVersion;
        if (!$expectedCurrentVersion) {
            if (isset($this->all()[$rule['rule_id']])) {
                $this->checkWrite(0);
            }
            // Deleted IDs stay retired so a stale editor cannot overwrite a restored rule.
            $rule['rule_id'] = 0;
            $rule['status'] = 'draft';
        }
        return $this->write([$rule], false, true)[0];
    }

    private function write(array $batch, bool $sync, bool $restore = false): array
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $results = $seen = $changed = [];
        $nested = $db->getTransactionLevel() > 0;
        $nested ? $db->query('SAVEPOINT kk_permission_write') : $db->beginTransaction();
        try {
            $this->_resetState();
            $current = $this->all();
            $identifiers = [];
            foreach ($current as $id => $row) {
                if ($row['external_id'] !== '') {
                    $identifiers[strtolower($row['external_id'])] = $id;
                }
            }
            foreach ($batch as $input) {
                $rule = $this->validator->normalize($input);
                $external = strtolower($rule['external_id']);
                $mapped = $identifiers[$external] ?? 0;
                if ($sync && $mapped && !$rule['rule_id'] && !$rule['version']) {
                    $rule['rule_id'] = $mapped;
                    $rule['version'] = $current[$mapped]['version'];
                }
                $id = $rule['rule_id'];
                if (($mapped && $mapped !== $id) || ($external !== '' && isset($seen['e' . $external]))
                    || ($id && isset($seen['r' . $id]))) {
                    throw new LocalizedException(__('Duplicate or conflicting rule reference.'));
                }
                $seen['e' . $external] = $seen['r' . $id] = true;
                $old = $id ? $this->get($id) : null;
                if ($rule['version'] !== ($old['version'] ?? 0)) {
                    $this->checkWrite(0);
                }
                if ($sync && $old && $old == $rule) {
                    $results[] = $old;
                    continue;
                }
                $row = array_intersect_key($rule, array_flip(['name', 'priority', 'status', 'external_id']));
                $row['definition'] = json_encode(array_diff_key($rule, $row, ['rule_id' => true, 'version' => true]),
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                $row['external_id'] = $external === '' ? null : $rule['external_id'];
                $row['version'] = $rule['version'] + 1;
                if ($old) {
                    $this->checkWrite($db->update($table, $row, [
                        'rule_id = ?' => $id, 'version = ?' => $rule['version']
                    ]));
                    if ($old['version'] === 1) {
                        $this->history->append('previous', $old);
                    }
                } else {
                    $db->insert($table, $row);
                    $rule['rule_id'] = (int)$db->lastInsertId($table);
                }
                $rule['version'] = $row['version'];
                $this->history->append($restore ? 'restore' : ($old ? 'update' : 'create'), $rule);
                $results[] = $rule;
                $changed[] = $old;
                $changed[] = $rule;
            }
            $refresh = $this->queue($changed);
            $nested ? $db->query('RELEASE SAVEPOINT kk_permission_write') : $db->commit();
        } catch (\Throwable $error) {
            $nested ? $db->query('ROLLBACK TO SAVEPOINT kk_permission_write') : $db->rollBack();
            throw $error;
        } finally {
            $this->_resetState();
        }
        if ($refresh && !$nested) {
            $this->cache->pending($refresh);
        }
        return $results;
    }

    public function delete(int $id, int $version): void
    {
        $old = $this->get($id);
        $db = $this->resource->getConnection();
        $nested = $db->getTransactionLevel() > 0;
        $nested ? $db->query('SAVEPOINT kk_permission_write') : $db->beginTransaction();
        try {
            $this->checkWrite($db->delete($this->resource->getTableName(self::TABLE), [
                'rule_id = ?' => $id, 'version = ?' => $version
            ]));
            $db->delete($this->resource->getTableName('kramkit_catalog_permission_index'), ['rule_id = ?' => $id]);
            $this->history->append('delete', $old);
            $refresh = $this->queue([$old]);
            $nested ? $db->query('RELEASE SAVEPOINT kk_permission_write') : $db->commit();
        } catch (\Throwable $error) {
            $nested ? $db->query('ROLLBACK TO SAVEPOINT kk_permission_write') : $db->rollBack();
            throw $error;
        } finally {
            $this->_resetState();
        }
        if ($refresh && !$nested) {
            $this->cache->pending($refresh);
        }
    }

    private function queue(array $changed): ?int
    {
        $stores = [];
        foreach ($changed as $rule) {
            if (($rule['status'] ?? '') !== 'active') {
                continue;
            }
            if (!$rule['store_ids']) {
                return $this->cache->queue([]);
            }
            $stores = array_merge($stores, $rule['store_ids']);
        }
        return $stores ? $this->cache->queue(array_values(array_unique($stores))) : null;
    }

    private function checkWrite(int $count): void
    {
        if ($count !== 1) {
            throw new LocalizedException(__('Another editor changed this rule. Reload it before continuing.'));
        }
    }

    public function generation(): int
    {
        return $this->generation;
    }

    public function _resetState(): void
    {
        $this->rules = null;
        ++$this->generation;
    }
}
