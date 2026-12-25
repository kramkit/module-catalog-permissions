<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model\Api\Data;

use KramKit\CatalogPermissions\Api\Data\RuleInterface;
use Magento\Framework\Api\AbstractSimpleObject;

class Rule extends AbstractSimpleObject implements RuleInterface
{
    public function getRuleId(): int
    {
        return $this->_get('rule_id') ?? 0;
    }

    public function setRuleId(int $value): void
    {
        $this->setData('rule_id', $value);
    }

    public function getVersion(): int
    {
        return $this->_get('version') ?? 0;
    }

    public function setVersion(int $value): void
    {
        $this->setData('version', $value);
    }

    public function getExternalId(): string
    {
        return $this->_get('external_id') ?? '';
    }

    public function setExternalId(string $value): void
    {
        $this->setData('external_id', $value);
    }

    public function getName(): string
    {
        return $this->_get('name') ?? '';
    }

    public function setName(string $value): void
    {
        $this->setData('name', $value);
    }

    public function getPriority(): int
    {
        return $this->_get('priority') ?? 100;
    }

    public function setPriority(int $value): void
    {
        $this->setData('priority', $value);
    }

    public function getStatus(): string
    {
        return $this->_get('status') ?? 'draft';
    }

    public function setStatus(string $value): void
    {
        $this->setData('status', $value);
    }

    public function getStoreIds(): array
    {
        return $this->_get('store_ids') ?? [];
    }

    public function setStoreIds(array $value): void
    {
        $this->setData('store_ids', $value);
    }

    public function getGroupIds(): array
    {
        return $this->_get('group_ids') ?? [];
    }

    public function setGroupIds(array $value): void
    {
        $this->setData('group_ids', $value);
    }

    public function getCustomerIds(): array
    {
        return $this->_get('customer_ids') ?? [];
    }

    public function setCustomerIds(array $value): void
    {
        $this->setData('customer_ids', $value);
    }

    public function getCompanies(): array
    {
        return $this->_get('companies') ?? [];
    }

    public function setCompanies(array $value): void
    {
        $this->setData('companies', $value);
    }

    public function getRoles(): array
    {
        return $this->_get('roles') ?? [];
    }

    public function setRoles(array $value): void
    {
        $this->setData('roles', $value);
    }

    public function getTarget(): string
    {
        return $this->_get('target') ?? '';
    }

    public function setTarget(string $value): void
    {
        $this->setData('target', $value);
    }

    public function getCategoryIds(): array
    {
        return $this->_get('category_ids') ?? [];
    }

    public function setCategoryIds(array $value): void
    {
        $this->setData('category_ids', $value);
    }

    public function getSkus(): array
    {
        return $this->_get('skus') ?? [];
    }

    public function setSkus(array $value): void
    {
        $this->setData('skus', $value);
    }

    public function getVariants(): string
    {
        return $this->_get('variants') ?? 'linked';
    }

    public function setVariants(string $value): void
    {
        $this->setData('variants', $value);
    }

    public function getConditions(): string
    {
        return $this->_get('conditions') ?? '';
    }

    public function setConditions(string $value): void
    {
        $this->setData('conditions', $value);
    }

    public function getCustomerConditions(): string
    {
        return $this->_get('customer_conditions') ?? '';
    }

    public function setCustomerConditions(string $value): void
    {
        $this->setData('customer_conditions', $value);
    }

    public function getStartsAt(): string
    {
        return $this->_get('starts_at') ?? '';
    }

    public function setStartsAt(string $value): void
    {
        $this->setData('starts_at', $value);
    }

    public function getEndsAt(): string
    {
        return $this->_get('ends_at') ?? '';
    }

    public function setEndsAt(string $value): void
    {
        $this->setData('ends_at', $value);
    }

    public function getAction(): string
    {
        return $this->_get('action') ?? '';
    }

    public function setAction(string $value): void
    {
        $this->setData('action', $value);
    }

    public function getMessage(): string
    {
        return $this->_get('message') ?? '';
    }

    public function setMessage(string $value): void
    {
        $this->setData('message', $value);
    }

    public function getCta(): string
    {
        return $this->_get('cta') ?? 'default';
    }

    public function setCta(string $value): void
    {
        $this->setData('cta', $value);
    }

    public function getPath(): string
    {
        return $this->_get('path') ?? '';
    }

    public function setPath(string $value): void
    {
        $this->setData('path', $value);
    }
}
