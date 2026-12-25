<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Controller\Adminhtml\Rule;

use KramKit\CatalogPermissions\Model\RuleRepository;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class Restore extends RuleAction implements HttpPostActionInterface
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

    public function execute(): Redirect
    {
        try {
            $historyId = $this->integer($this->getRequest()->getPostValue('history_id'));
            $version = $this->integer($this->getRequest()->getPostValue('version'), 0);
            $this->rules->restore($historyId, $version);
            $this->messageManager->addSuccessMessage(__('Restored the selected rule revision.'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->logger->error('Could not restore the catalog permission rule.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Unable to restore the rule. Check the Magento log.'));
        }

        return $this->redirectTo('history');
    }
}
