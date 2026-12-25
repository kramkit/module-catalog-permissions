<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model\Admin;

use Magento\Customer\Api\Data\GroupInterface;
use Magento\Framework\Exception\LocalizedException;

class RuleTemplates
{
    public function all(): array
    {
        $guest = ['group_ids' => [GroupInterface::NOT_LOGGED_IN_ID]];

        return [
            'guest-prices' => [
                'name' => (string)__('Hide prices for guests'),
                'action' => 'price',
            ] + $guest,
            'private-catalog' => [
                'name' => (string)__('Private catalog for signed-in customers'),
                'action' => 'hide',
                'priority' => 0,
            ] + $guest,
            'private-store' => [
                'name' => (string)__('Require sign-in on storefront pages'),
                'action' => 'hide',
                'priority' => 0,
                'cta' => 'private',
            ] + $guest,
            'request-quote' => [
                'name' => (string)__('Request a quote for selected products'),
                'action' => 'price',
                'target' => 'skus',
                'cta' => 'quote',
            ],
            'direct-variant' => [
                'name' => (string)__('Hide a specific variant'),
                'action' => 'hide',
                'target' => 'skus',
                'variants' => 'exact',
            ],
        ];
    }

    public function get(string $code): array
    {
        return $this->all()[$code] ?? throw new LocalizedException(__('Choose a valid rule template.'));
    }
}
