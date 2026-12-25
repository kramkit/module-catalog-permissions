<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Controller\Adminhtml\Rule;

use KramKit\CatalogPermissions\Model\History as RuleHistory;
use KramKit\CatalogPermissions\Model\RuleRepository;
use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;

class History extends RuleAction implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = self::MANAGE;

    public function __construct(
        Action\Context $context,
        PageFactory $pages,
        private readonly RuleHistory $history,
        private readonly RuleRepository $rules
    ) {
        parent::__construct($context, $pages);
    }

    public function execute(): Page
    {
        return $this->page('history', __('Catalog Permission History'), [
            'rows' => $this->history->recent(),
            'current_rules' => $this->rules->all(),
        ]);
    }
}
