<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Controller\Adminhtml\Rule;

use KramKit\CatalogPermissions\Model\Memberships;
use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class Members extends RuleAction implements HttpGetActionInterface, HttpPostActionInterface
{
    public const ADMIN_RESOURCE = self::MANAGE;

    public function __construct(
        Action\Context $context,
        PageFactory $pages,
        private readonly Memberships $memberships,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context, $pages);
    }

    public function execute(): Page|Redirect
    {
        if (!$this->getRequest()->isPost()) {
            return $this->screen();
        }

        $posted = $this->postedFields('membership');
        try {
            $remove = $this->getRequest()->getPostValue('remove') === '1';
            $this->memberships->assign(
                $this->integer($posted['website_id'] ?? null),
                $this->integer($posted['customer_id'] ?? null),
                $remove ? '' : $this->text($posted['company'] ?? '', 64),
                $remove ? '' : $this->text($posted['role'] ?? '', 64)
            );
            $this->messageManager->addSuccessMessage($remove
                ? __('You removed the company membership.') : __('You saved the company membership.'));

            return $this->redirectTo('members');
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->logger->error('Could not change the company membership.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Unable to change the company membership. Check the Magento log.'));
        }

        return $this->screen(array_filter($posted, 'is_string'));
    }

    private function screen(array $input = []): Page
    {
        $rows = $this->memberships->all();
        $website = filter_var($this->getRequest()->getQueryValue('website'), FILTER_VALIDATE_INT);
        $customer = filter_var($this->getRequest()->getQueryValue('customer'), FILTER_VALIDATE_INT);
        if (!$input && $website && $customer) {
            foreach ($rows as $row) {
                if ((int)$row['website_id'] === $website && (int)$row['customer_id'] === $customer) {
                    $input = $row;
                    break;
                }
            }
        }

        return $this->page('members', __('Catalog Permission Company Memberships'), [
            'rows' => $rows,
            'input' => $input,
        ]);
    }
}
