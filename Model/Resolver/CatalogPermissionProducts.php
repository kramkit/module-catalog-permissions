<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model\Resolver;

use KramKit\CatalogPermissions\Model\Api\ProductCards;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextInterface;

class CatalogPermissionProducts implements ResolverInterface
{
    private const MAX_SKUS = 50;

    public function __construct(private readonly ProductCards $cards)
    {
    }

    public function resolve(
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ): array {
        if (!$context instanceof ContextInterface || !in_array($context->getUserType(), [
            UserContextInterface::USER_TYPE_GUEST,
            UserContextInterface::USER_TYPE_CUSTOMER,
        ], true)) {
            throw new GraphQlAuthorizationException(__('A shopper context is required.'));
        }
        $skus = $args['skus'] ?? [];
        if (count($skus) < 1 || count($skus) > self::MAX_SKUS) {
            throw new GraphQlInputException(__('Request 1 to %1 SKUs.', self::MAX_SKUS));
        }
        foreach ($skus as $sku) {
            if (trim($sku) === '' || mb_strlen($sku) > 64) {
                throw new GraphQlInputException(__('Each SKU must contain 1 to 64 characters.'));
            }
        }
        $storeId = (int)$context->getExtensionAttributes()->getStore()?->getId();
        if ($storeId <= 0) {
            throw new GraphQlInputException(__('Select a storefront store view.'));
        }
        return $this->cards->get(array_values(array_unique($skus)), $storeId, $info->getFieldSelection());
    }
}
