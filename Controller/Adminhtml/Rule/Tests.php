<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Controller\Adminhtml\Rule;

use KramKit\CatalogPermissions\Model\Checks;
use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class Tests extends RuleAction implements HttpGetActionInterface, HttpPostActionInterface
{
    public const ADMIN_RESOURCE = self::MANAGE;

    public function __construct(
        Action\Context $context,
        PageFactory $pages,
        private readonly Checks $checks,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context, $pages);
    }

    public function execute(): Page|Redirect
    {
        $input = array_filter($this->postedFields('check'), 'is_string');
        if ($this->getRequest()->isPost()) {
            try {
                return match ($this->getRequest()->getPostValue('operation')) {
                    'save' => $this->save($input),
                    'delete' => $this->delete(),
                    'run' => $this->screen($this->checks->run(), true),
                    default => throw new LocalizedException(__('Choose a test case operation.')),
                };
            } catch (LocalizedException $exception) {
                $this->messageManager->addErrorMessage($exception->getMessage());
            } catch (\Exception $exception) {
                $this->logger->error('Could not process catalog permission test cases.', ['exception' => $exception]);
                $this->messageManager->addErrorMessage(__('Unable to process the test cases. Check the Magento log.'));
            }
        }

        return $this->screen($this->checks->all(), false, $input);
    }

    private function save(array $input): Redirect
    {
        $customer = $input['customer_id'] ?? '';
        $this->checks->save(
            $this->integer($input['store_id'] ?? null),
            $this->integer($input['group_id'] ?? null, 0),
            $this->integer($customer === '' ? '0' : $customer, 0),
            $this->text($input['sku'] ?? '', 64),
            $this->text($input['expected'] ?? '', 16)
        );
        $this->messageManager->addSuccessMessage(__('You saved the test case.'));

        return $this->redirectTo('tests');
    }

    private function delete(): Redirect
    {
        $this->checks->delete($this->integer($this->getRequest()->getPostValue('check_id')));
        $this->messageManager->addSuccessMessage(__('You removed the test case.'));

        return $this->redirectTo('tests');
    }

    private function screen(array $rows, bool $ran, array $input = []): Page
    {
        return $this->page('tests', __('Catalog Permission Test Cases'), [
            'rows' => $rows,
            'ran' => $ran,
            'input' => $input,
        ]);
    }
}
