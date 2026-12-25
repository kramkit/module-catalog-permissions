<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Block\Adminhtml;

use Magento\Backend\Block\Template;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Model\ResourceModel\Group\CollectionFactory;
use Magento\Framework\Phrase;
use Magento\Store\Model\StoreManagerInterface;

class Workspace extends Template
{
    private ?array $storeLabels = null;
    private ?array $groupLabels = null;

    public function __construct(
        Template\Context $context,
        private readonly StoreManagerInterface $stores,
        private readonly CollectionFactory $groups,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function ruleUrl(string $action = 'index', array $params = []): string
    {
        return $this->getUrl('kramkitcatalogpermissions/rule/' . $action, $params);
    }

    public function canManage(): bool
    {
        return $this->getAuthorization()->isAllowed('KramKit_CatalogPermissions::manage');
    }

    /** @return array<int, string|Phrase> */
    public function storeOptions(): array
    {
        if ($this->storeLabels === null) {
            $this->storeLabels = [];
            foreach ($this->stores->getStores() as $store) {
                $website = $this->stores->getWebsite($store->getWebsiteId());
                $this->storeLabels[(int)$store->getId()] = __(
                    '%1 / %2 (%3)',
                    $website->getName(),
                    $store->getName(),
                    $store->getCode()
                );
            }
        }

        return $this->storeLabels;
    }

    /** @return array<int, string|Phrase> */
    public function groupOptions(): array
    {
        if ($this->groupLabels === null) {
            $this->groupLabels = [GroupInterface::NOT_LOGGED_IN_ID => __('Guests (Not Logged In)')]
                + $this->groups->create()->toOptionHash();
        }

        return $this->groupLabels;
    }

    public function storeLabel(int $id): string|Phrase
    {
        return $this->storeOptions()[$id] ?? __('Store View #%1', $id);
    }

    public function groupLabel(int $id): string|Phrase
    {
        return $this->groupOptions()[$id] ?? __('Customer Group #%1', $id);
    }

    public function websiteOptions(): array
    {
        $options = [];
        foreach ($this->stores->getWebsites() as $website) {
            $id = (int)$website->getId();
            $options[$id] = __('%1 (#%2)', $website->getName(), $id);
        }

        return $options;
    }

    public function actionLabel(?string $action): string|Phrase
    {
        return $action === null || $action === '' ? __('No Rule') : ($this->actions()[$action] ?? $action);
    }

    /** @return array<string, Phrase> */
    public function statuses(): array
    {
        return ['draft' => __('Draft'), 'active' => __('Active'), 'disabled' => __('Disabled')];
    }

    /** @return array<string, Phrase> */
    public function targets(): array
    {
        return ['all' => __('All Products'), 'categories' => __('Categories'), 'skus' => __('Product SKUs')];
    }

    /** @return array<string, Phrase> */
    public function actions(): array
    {
        return [
            'hide' => __('Hide Product'),
            'price' => __('Hide Price and Block Purchase'),
            'cart' => __('Block Purchase'),
            'allow' => __('Allow'),
        ];
    }

    public function outcome(array $result): Phrase
    {
        if (!$result['enabled']) {
            return __('Catalog Permissions is disabled for this store view.');
        }

        return match ($result['action']) {
            'hide' => __('The product is hidden and purchase is blocked.'),
            'price' => __('The product price is hidden and purchase is blocked.'),
            'cart' => __('Purchase is blocked.'),
            default => __('Catalog Permissions applies no restriction.'),
        };
    }
}
