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

class Bulk extends RuleAction implements HttpPostActionInterface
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
            $versions = $this->postedFields('versions');
            $status = $this->getRequest()->getPostValue('status');
            if (!$versions || !in_array($status, ['draft', 'active', 'disabled'], true)) {
                throw new LocalizedException(__('Select rules and a status to apply.'));
            }
            $selected = [];
            foreach ($versions as $id => $version) {
                $selected[$this->integer($id)] = $this->integer($version);
            }
            $this->rules->bulk($selected, $status);
            $this->messageManager->addSuccessMessage(__('Updated the status of %1 rule(s).', count($selected)));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->logger->error('Could not bulk edit catalog permissions.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Unable to update the selected rules. Check the Magento log.'));
        }

        return $this->redirectTo();
    }
}
