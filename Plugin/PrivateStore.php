<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Framework\App\FrontControllerInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http;
use Magento\Framework\UrlInterface;

/** Keep login, registration, password recovery and Magento's own session bootstrap accessible. */
class PrivateStore
{
    public function __construct(
        private readonly Access $access,
        private readonly UrlInterface $urls,
        private readonly Http $response
    ) {
    }

    public function aroundDispatch(FrontControllerInterface $subject, callable $proceed, RequestInterface $request)
    {
        $rule = $this->access->current()->rule(0);
        if (($rule['cta'] ?? '') !== 'private' || $request->isPost()
            || preg_match('~^/(?:customer/(?:account|section)|captcha|recaptcha|page_cache|stores/store)(?:/|$)~i',
                $request->getPathInfo())) {
            return $proceed($request);
        }
        $this->response->setNoCacheHeaders();
        return $this->response->setRedirect($this->urls->getUrl('customer/account/login', ['_nosid' => true]));
    }
}
