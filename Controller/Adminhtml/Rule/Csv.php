<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Controller\Adminhtml\Rule;

use KramKit\CatalogPermissions\Model\Transfer;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class Csv extends RuleAction implements HttpGetActionInterface, HttpPostActionInterface
{
    public const ADMIN_RESOURCE = self::MANAGE;
    private const MAX_BYTES = 16 * 1024 * 1024;

    public function __construct(
        Action\Context $context,
        PageFactory $pages,
        private readonly Transfer $transfer,
        private readonly RawFactory $results,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context, $pages);
    }

    public function execute(): Raw|Redirect
    {
        try {
            if (!$this->getRequest()->isPost()) {
                $csv = $this->transfer->export();

                return $this->results->create()
                    ->setHeader('Content-Type', 'text/csv; charset=UTF-8', true)
                    ->setHeader('Content-Disposition', 'attachment; filename="catalog-permissions.csv"', true)
                    ->setHeader('X-Content-Type-Options', 'nosniff', true)
                    ->setHeader('Cache-Control', 'no-store', true)
                    ->setContents($csv);
            }

            $upload = $this->getRequest()->getFiles('rules_csv');
            $file = is_array($upload) ? ($upload['tmp_name'] ?? null) : null;
            if (!is_string($file) || !is_uploaded_file($file) || ($upload['error'] ?? null) !== UPLOAD_ERR_OK) {
                throw new LocalizedException(__('Choose a CSV file to import.'));
            }
            $csv = file_get_contents($file, false, null, 0, self::MAX_BYTES + 1);
            if (!$csv || strlen($csv) > self::MAX_BYTES) {
                throw new LocalizedException(__('Upload a non-empty CSV file no larger than 16 MB.'));
            }
            $count = $this->transfer->import($csv);
            $this->messageManager->addSuccessMessage(__('Processed %1 rule(s) from the CSV file.', $count));
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->logger->error('Could not transfer catalog permission rules.', ['exception' => $exception]);
            $this->messageManager->addErrorMessage(__('Unable to transfer the rules. Check the Magento log.'));
        }

        return $this->redirectTo();
    }
}
