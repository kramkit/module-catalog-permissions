<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Controller\Product\View;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\UrlInterface;

class ProductRedirect
{
    public function __construct(
        private readonly Access $access,
        private readonly RedirectFactory $redirects,
        private readonly UrlInterface $url
    ) {
    }

    public function aroundExecute(View $subject, callable $proceed)
    {
        $request = $subject->getRequest();
        $id = (int)$request->getParam('id');
        $rule = $this->access->current()->rule($id);
        if ($id && $request->isGet() && ($rule['action'] ?? '') === 'hide' && !in_array($rule['cta'] ?? 'default', ['default', 'private'], true)) {
            $path = $rule['cta'] === 'login' ? 'customer/account/login' : $rule['path'];
            if (trim($request->getOriginalPathInfo(), '/') !== trim($path, '/')) {
                return $this->redirects->create()->setUrl($this->url->getUrl('', ['_direct' => $path, '_nosid' => true]));
            }
        }
        return $proceed();
    }
}
