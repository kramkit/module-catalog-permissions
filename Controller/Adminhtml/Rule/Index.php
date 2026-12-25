<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Controller\Adminhtml\Rule;

use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;

class Index extends RuleAction implements HttpGetActionInterface
{
    public function execute(): Page
    {
        return $this->page('list', __('Catalog Permissions'));
    }
}
