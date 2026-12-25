<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Controller\Adminhtml\Rule;

use Magento\Backend\App\Action;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\Framework\View\Result\PageFactory;

abstract class RuleAction extends Action
{
    public const ADMIN_RESOURCE = 'KramKit_CatalogPermissions::view';

    protected const MANAGE = 'KramKit_CatalogPermissions::manage';
    protected const ROUTE = 'kramkitcatalogpermissions/rule/';

    public function __construct(
        Action\Context $context,
        private readonly PageFactory $pages
    ) {
        parent::__construct($context);
    }

    protected function page(string $screen, Phrase $title, array $data = []): Page
    {
        $page = $this->pages->create();
        $page->addHandle('kramkit_catalog_permissions_' . $screen);
        $page->setActiveMenu(self::ADMIN_RESOURCE);
        $page->getConfig()->getTitle()->prepend($title);
        $page->getLayout()->getBlock('kramkit.catalog.permissions.' . $screen)->addData($data);

        return $page;
    }

    protected function redirectTo(string $action = 'index', array $params = []): Redirect
    {
        return $this->resultRedirectFactory->create()->setPath(self::ROUTE . $action, $params);
    }

    protected function postedRule(): array
    {
        return $this->postedFields('rule');
    }

    protected function postedFields(string $name): array
    {
        $fields = $this->getRequest()->getPostValue($name, []);

        return is_array($fields) ? $fields : [];
    }

    protected function integer(mixed $value, int $minimum = 1): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $minimum, 'max_range' => 4294967295],
        ]);
        if ($id === false) {
            throw new LocalizedException(__('Enter a whole number of at least %1.', $minimum));
        }

        return $id;
    }

    protected function text(mixed $value, int $limit, bool $required = true): string
    {
        if (!is_string($value) || mb_strlen(trim($value)) > $limit || ($required && trim($value) === '')) {
            throw new LocalizedException(__('Check the text fields. Values must be at most %1 characters.', $limit));
        }

        return trim($value);
    }

    protected function editor(array $rule, array $data = []): Page
    {
        $title = empty($rule['rule_id']) ? __('New Catalog Permission Rule') : __('Catalog Permission Rule');

        return $this->page('editor', $title, ['rule' => $rule] + $data);
    }
}
