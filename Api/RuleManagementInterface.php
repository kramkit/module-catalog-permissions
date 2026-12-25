<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Api;

use KramKit\CatalogPermissions\Api\Data\RuleInterface;

/** @api */
interface RuleManagementInterface
{
    /**
     * Load a rule by its local ID.
     *
     * @param int $ruleId
     * @return \KramKit\CatalogPermissions\Api\Data\RuleInterface
     */
    public function get(int $ruleId): RuleInterface;

    /**
     * List rules in their evaluation order.
     *
     * @param int $page
     * @param int $pageSize
     * @return \KramKit\CatalogPermissions\Api\Data\RuleInterface[]
     */
    public function getList(int $page = 1, int $pageSize = 100): array;

    /**
     * Create a rule or replace a rule using its local ID and current edit version.
     *
     * @param \KramKit\CatalogPermissions\Api\Data\RuleInterface $rule
     * @return \KramKit\CatalogPermissions\Api\Data\RuleInterface
     */
    public function save(RuleInterface $rule): RuleInterface;

    /**
     * Delete a rule using its local ID and current edit version.
     *
     * @param int $ruleId
     * @param int $version
     * @return bool
     */
    public function delete(int $ruleId, int $version): bool;

    /**
     * Replace or create rules by stable external ID in one batch.
     *
     * @param \KramKit\CatalogPermissions\Api\Data\RuleInterface[] $rules
     * @return \KramKit\CatalogPermissions\Api\Data\RuleInterface[]
     */
    public function synchronize(array $rules): array;

    /** @return string */
    public function exportCsv(): string;

    /**
     * Import a native rule CSV.
     *
     * @param string $csv
     * @return int
     */
    public function importCsv(string $csv): int;
}
