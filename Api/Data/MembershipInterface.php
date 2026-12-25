<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Api\Data;

/** @api */
interface MembershipInterface
{
    /** @return int */
    public function getWebsiteId(): int;

    /**
     * @param int $value
     * @return void
     */
    public function setWebsiteId(int $value): void;

    /** @return int */
    public function getCustomerId(): int;

    /**
     * @param int $value
     * @return void
     */
    public function setCustomerId(int $value): void;

    /** @return string */
    public function getCompany(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setCompany(string $value): void;

    /** @return string */
    public function getRole(): string;

    /**
     * @param string $value
     * @return void
     */
    public function setRole(string $value): void;
}
