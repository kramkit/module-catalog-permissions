<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model\Api\Data;

use KramKit\CatalogPermissions\Api\Data\MembershipInterface;
use Magento\Framework\Api\AbstractSimpleObject;

class Membership extends AbstractSimpleObject implements MembershipInterface
{
    public function getWebsiteId(): int
    {
        return $this->_get('website_id') ?? 0;
    }

    public function setWebsiteId(int $value): void
    {
        $this->setData('website_id', $value);
    }

    public function getCustomerId(): int
    {
        return $this->_get('customer_id') ?? 0;
    }

    public function setCustomerId(int $value): void
    {
        $this->setData('customer_id', $value);
    }

    public function getCompany(): string
    {
        return $this->_get('company') ?? '';
    }

    public function setCompany(string $value): void
    {
        $this->setData('company', $value);
    }

    public function getRole(): string
    {
        return $this->_get('role') ?? '';
    }

    public function setRole(string $value): void
    {
        $this->setData('role', $value);
    }
}
