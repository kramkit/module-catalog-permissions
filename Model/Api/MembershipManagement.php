<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model\Api;

use KramKit\CatalogPermissions\Api\Data\MembershipInterface;
use KramKit\CatalogPermissions\Api\Data\MembershipInterfaceFactory;
use KramKit\CatalogPermissions\Api\MembershipManagementInterface;
use KramKit\CatalogPermissions\Model\Memberships;

class MembershipManagement implements MembershipManagementInterface
{
    public function __construct(
        private readonly Memberships $memberships,
        private readonly MembershipInterfaceFactory $factory
    ) {
    }

    public function getList(): array
    {
        $memberships = [];
        foreach ($this->memberships->all() as $row) {
            $memberships[] = $this->factory->create(['data' => [
                'website_id' => (int)$row['website_id'],
                'customer_id' => (int)$row['customer_id'],
                'company' => (string)$row['company'],
                'role' => (string)$row['role'],
            ]]);
        }
        return $memberships;
    }

    public function assign(MembershipInterface $membership): bool
    {
        $this->memberships->assign(
            $membership->getWebsiteId(),
            $membership->getCustomerId(),
            $membership->getCompany(),
            $membership->getRole()
        );
        return true;
    }

    public function delete(int $websiteId, int $customerId): bool
    {
        $this->memberships->assign($websiteId, $customerId, '', '');
        return true;
    }
}
