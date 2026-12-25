<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Controller\Adminhtml\Rule;

use KramKit\CatalogPermissions\Model\Admin\RuleTemplates;
use KramKit\CatalogPermissions\Model\RuleRepository;
use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;

class Edit extends RuleAction implements HttpGetActionInterface
{
    public function __construct(
        Action\Context $context,
        PageFactory $pages,
        private readonly RuleRepository $rules,
        private readonly RuleTemplates $templates
    ) {
        parent::__construct($context, $pages);
    }

    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && (
            ($this->getRequest()->getParam('id') !== null && !$this->getRequest()->getParam('copy'))
            || $this->_authorization->isAllowed(self::MANAGE)
        );
    }

    public function execute(): Page|Redirect
    {
        $id = $this->getRequest()->getParam('id');
        if ($id === null) {
            $template = $this->getRequest()->getParam('template', '');
            try {
                if (!is_string($template)) {
                    throw new LocalizedException(__('Choose a valid rule template.'));
                }
                return $this->editor($template === '' ? [] : $this->templates->get($template));
            } catch (LocalizedException $exception) {
                $this->messageManager->addErrorMessage($exception->getMessage());
                return $this->redirectTo();
            }
        }

        try {
            $ruleId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($ruleId === false) {
                throw new LocalizedException(__('Select an existing rule.'));
            }
            $rule = $this->rules->get($ruleId);
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
            return $this->redirectTo();
        }

        if ($this->getRequest()->getParam('copy')) {
            return $this->editor([
                'rule_id' => 0,
                'version' => 0,
                'external_id' => '',
                'name' => mb_substr((string)__('Copy of %1', $rule['name']), 0, 150),
                'status' => 'draft',
            ] + $rule);
        }

        return $this->editor($rule);
    }
}
