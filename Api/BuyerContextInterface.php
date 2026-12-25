<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Api;

/** Read-only integration for pricing modules. Resolve identity from the current storefront request. */
interface BuyerContextInterface
{
    /** @return array{store_id:int,customer_id:int,company:string,role:string,action:string,price_visible:bool,can_buy:bool} */
    public function forProduct(int $productId): array;
}
