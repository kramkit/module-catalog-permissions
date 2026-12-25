<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Controller\Adminhtml\Rule;

use KramKit\CatalogPermissions\Model\Impact;
use KramKit\CatalogPermissions\Model\Simulator;
use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class Preview extends RuleAction implements HttpGetActionInterface, HttpPostActionInterface
{
    public function __construct(
        Action\Context $context,
        PageFactory $pages,
        private readonly Simulator $simulator,
        private readonly Impact $impact,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context, $pages);
    }

    protected function _isAllowed(): bool
    {
        $customer = $this->postedFields('scenario')['customer_id'] ?? '';
        $sensitive = $this->draftMode() !== null || !in_array($customer, ['', '0'], true);

        return parent::_isAllowed() && (!$sensitive || $this->_authorization->isAllowed(self::MANAGE));
    }

    public function execute(): Page
    {
        $data = [];
        $mode = $this->draftMode();
        $draft = $mode === null ? null : $this->postedRule();
        if ($this->getRequest()->isPost()) {
            $scenario = array_filter($this->postedFields('scenario'), 'is_string');
            $data['scenario'] = $scenario;
            try {
                if ($this->getRequest()->getPostValue('preview_mode') === 'matrix' && $draft === null) {
                    $data['matrix'] = $this->impact->matrix($this->text($scenario['sku'] ?? '', 64));
                } else {
                    $store = $this->integer($scenario['store_id'] ?? null);
                    $group = $this->integer($scenario['group_id'] ?? null, 0);
                    $customer = $this->integer(($scenario['customer_id'] ?? '') === ''
                        ? '0' : $scenario['customer_id'], 0);
                    if ($mode === 'impact') {
                        $data['impact'] = $this->impact->compare($store, $group, $draft, $customer);
                    } else {
                        $sku = $this->text($scenario['sku'] ?? '', 64);
                        $data['current_result'] = $this->simulator->run($store, $group, $sku, null, $customer);
                        if ($draft !== null) {
                            $data['draft_result'] = $this->simulator->run($store, $group, $sku, $draft, $customer);
                        }
                    }
                }
            } catch (LocalizedException $exception) {
                $this->messageManager->addErrorMessage($exception->getMessage());
            } catch (\Exception $exception) {
                $this->logger->error('Could not preview catalog permission rules.', ['exception' => $exception]);
                $this->messageManager->addErrorMessage(__('Unable to run the preview. Check the Magento log.'));
            }
        }

        return $draft === null ? $this->page('preview', __('Catalog Permission Simulator'), $data)
            : $this->editor($draft, $data);
    }

    private function draftMode(): ?string
    {
        $mode = $this->getRequest()->getPostValue('preview_draft');

        return $this->getRequest()->isPost() && in_array($mode, ['1', 'impact'], true) ? $mode : null;
    }
}
