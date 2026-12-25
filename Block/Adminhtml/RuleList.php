<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Block\Adminhtml;

use KramKit\CatalogPermissions\Model\Admin\RuleTemplates;
use KramKit\CatalogPermissions\Model\RuleRepository;
use Magento\Backend\Block\Template;
use Magento\Customer\Model\ResourceModel\Group\CollectionFactory;
use Magento\Store\Model\StoreManagerInterface;

class RuleList extends Workspace
{
    public function __construct(
        Template\Context $context,
        StoreManagerInterface $stores,
        CollectionFactory $groups,
        private readonly RuleRepository $rules,
        private readonly RuleTemplates $templates,
        array $data = []
    ) {
        parent::__construct($context, $stores, $groups, $data);
    }

    public function rules(): array
    {
        return $this->rules->all();
    }

    public function templates(): array
    {
        return $this->templates->all();
    }
}
