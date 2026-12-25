<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Api;

use KramKit\CatalogPermissions\Api\Data\MembershipInterface;

/** @api */
interface MembershipManagementInterface
{
    /** @return \KramKit\CatalogPermissions\Api\Data\MembershipInterface[] */
    public function getList(): array;

    /**
     * Assign company and role for an existing customer and website.
     *
     * @param \KramKit\CatalogPermissions\Api\Data\MembershipInterface $membership
     * @return bool
     */
    public function assign(MembershipInterface $membership): bool;

    /**
     * Remove the mapping for a customer and website.
     *
     * @param int $websiteId
     * @param int $customerId
     * @return bool
     */
    public function delete(int $websiteId, int $customerId): bool;
}
