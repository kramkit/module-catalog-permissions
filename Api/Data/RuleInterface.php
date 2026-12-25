<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Api\Data;

/** @api */
interface RuleInterface
{
    /** @return int */
    public function getRuleId(): int;

    /**
     * @param int $value
     * @return void
     */
    public function setRuleId(int $value): void;

    /** @return int */
    public function getVersion(): int;

    /**
     * @param int $value
     * @return void
     */
    public function setVersion(int $value): void;

    /** @return string */
    public function getExternalId(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setExternalId(string $value): void;

    /** @return string */
    public function getName(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setName(string $value): void;

    /** @return int */
    public function getPriority(): int;

    /**
     * @param int $value
     * @return void
     */
    public function setPriority(int $value): void;

    /** @return string */
    public function getStatus(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setStatus(string $value): void;

    /** @return int[] */
    public function getStoreIds(): array;

    /**
     * @param int[] $value
     * @return void
     */
    public function setStoreIds(array $value): void;

    /** @return int[] */
    public function getGroupIds(): array;

    /**
     * @param int[] $value
     * @return void
     */
    public function setGroupIds(array $value): void;

    /** @return int[] */
    public function getCustomerIds(): array;

    /**
     * @param int[] $value
     * @return void
     */
    public function setCustomerIds(array $value): void;

    /** @return string[] */
    public function getCompanies(): array;

    /**
     * @param string[] $value
     * @return void
     */
    public function setCompanies(array $value): void;

    /** @return string[] */
    public function getRoles(): array;

    /**
     * @param string[] $value
     * @return void
     */
    public function setRoles(array $value): void;

    /** @return string */
    public function getTarget(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setTarget(string $value): void;

    /** @return int[] */
    public function getCategoryIds(): array;

    /**
     * @param int[] $value
     * @return void
     */
    public function setCategoryIds(array $value): void;

    /** @return string[] */
    public function getSkus(): array;

    /**
     * @param string[] $value
     * @return void
     */
    public function setSkus(array $value): void;

    /** @return string */
    public function getVariants(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setVariants(string $value): void;

    /** @return string */
    public function getConditions(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setConditions(string $value): void;

    /** @return string */
    public function getCustomerConditions(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setCustomerConditions(string $value): void;

    /** @return string */
    public function getStartsAt(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setStartsAt(string $value): void;

    /** @return string */
    public function getEndsAt(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setEndsAt(string $value): void;

    /** @return string */
    public function getAction(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setAction(string $value): void;

    /** @return string */
    public function getMessage(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setMessage(string $value): void;

    /** @return string */
    public function getCta(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setCta(string $value): void;

    /** @return string */
    public function getPath(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setPath(string $value): void;
}
