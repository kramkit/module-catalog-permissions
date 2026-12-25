<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Controller\Adminhtml\Rule;

use KramKit\CatalogPermissions\Model\RuleRepository;
use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class Save extends RuleAction implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = self::MANAGE;

    public function __construct(
        Action\Context $context,
        PageFactory $pages,
        private readonly RuleRepository $rules,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context, $pages);
    }

    public function execute(): Page|Redirect
    {
        $rule = $this->postedRule();
        try {
            $saved = $this->rules->save($rule);
            $this->messageManager->addSuccessMessage(__('You saved the catalog permission rule.'));

            return $this->redirectTo('edit', ['id' => $saved['rule_id']]);
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->logger->error('Could not save the catalog permission rule.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Unable to save the rule. Check the Magento log.'));
        }

        return $this->editor($rule, ['save_failed' => true]);
    }
}
