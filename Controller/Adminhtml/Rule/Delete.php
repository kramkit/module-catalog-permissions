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

class Delete extends RuleAction implements HttpPostActionInterface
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
        $input = $this->postedRule();
        $positive = ['options' => ['min_range' => 1]];
        $id = filter_var($input['rule_id'] ?? null, FILTER_VALIDATE_INT, $positive);
        $version = filter_var($input['version'] ?? null, FILTER_VALIDATE_INT, $positive);
        try {
            if ($id === false || $version === false) {
                throw new LocalizedException(__('Reload the rule before deleting it.'));
            }
            $this->rules->delete($id, $version);
            $this->messageManager->addSuccessMessage(__('You deleted the catalog permission rule.'));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->logger->error('Could not delete the catalog permission rule.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Unable to delete the rule. Check the Magento log.'));
        }

        return $this->redirectTo();
    }
}
