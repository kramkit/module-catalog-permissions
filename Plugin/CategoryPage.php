<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Controller\Category\View;
use Magento\Framework\Controller\Result\ForwardFactory;

class CategoryPage
{
    public function __construct(private readonly Access $access, private readonly ForwardFactory $forward)
    {
    }

    public function aroundExecute(View $subject, callable $proceed)
    {
        $id = (int)$subject->getRequest()->getParam('id');
        if ($id && $this->access->current()->categoryHidden($id)) {
            return $this->forward->create()->setModule('cms')->setController('noroute')->forward('index');
        }
        return $proceed();
    }
}
