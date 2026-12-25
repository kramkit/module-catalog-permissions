<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\Display;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Pricing\Price\FinalPrice;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Http\Context;
use Magento\Framework\Escaper;
use Magento\Framework\Pricing\Amount\AmountInterface;
use Magento\Framework\Pricing\Price\PriceInterface;
use Magento\Framework\Pricing\Render;
use Magento\Framework\Pricing\SaleableInterface;
use Magento\Framework\UrlInterface;

class Price
{
    public function __construct(
        private readonly Access $access,
        private readonly Context $httpContext,
        private readonly UrlInterface $url,
        private readonly Escaper $escaper,
        private readonly Purchasing $purchasing
    ) {
    }

    public function aroundRender(
        Render $subject,
        callable $proceed,
        $priceCode,
        SaleableInterface $item,
        array $arguments = []
    ): string {
        $action = $item instanceof Product ? $this->access->action((int) $item->getId()) : 'allow';
        if ($action === 'hide') {
            return '';
        }
        if ($action === 'cart') {
            $html = $this->purchasing->renderWithNativeAvailability(
                static fn (): string => $proceed($priceCode, $item, $arguments)
            );
            $rule = $this->access->current()->rule((int)$item->getId());
            if ($priceCode === FinalPrice::PRICE_CODE && ($arguments['price_id_suffix'] ?? '') !== '_clone'
                && (!empty($rule['message']) || ($rule['cta'] ?? 'default') !== 'default')) {
                $html .= $this->getNoticeHtml((int)$item->getId());
            }
            return $html;
        }
        if ($action !== 'price') {
            return $proceed($priceCode, $item, $arguments);
        }

        $isPrimaryPrice = ($arguments['price_id_suffix'] ?? '') !== '_clone';
        return $priceCode === FinalPrice::PRICE_CODE && $isPrimaryPrice ? $this->getNoticeHtml((int)$item->getId()) : '';
    }

    public function aroundRenderAmount(
        Render $subject,
        callable $proceed,
        AmountInterface $amount,
        PriceInterface $price,
        ?SaleableInterface $item = null,
        array $arguments = []
    ): string {
        if ($item instanceof Product
            && in_array($this->access->action((int) $item->getId()), ['hide', 'price'], true)
        ) {
            return '';
        }

        return $proceed($amount, $price, $item, $arguments);
    }

    public function getNoticeHtml(int $productId): string
    {
        $rule = $this->access->current()->rule($productId);
        $cta = $rule['cta'] ?? 'default';
        $message = $rule['message'] ?? '';
        if ($cta !== 'default' || $message !== '') {
            $label = $message !== '' ? $message : match ($cta) {
                'quote' => __('Request a quote'),
                'wholesale' => __('Apply for a wholesale account'),
                'login' => __('Sign in to see prices'),
                default => __('Learn more'),
            };
            $text = $this->escaper->escapeHtml($label);
            if ($cta === 'default') {
                return '<span class="kramkit-catalog-price-notice">' . $text . '</span>';
            }
            $path = $cta === 'login' ? 'customer/account/login' : $rule['path'];
            $url = $this->url->getUrl('', ['_direct' => $path, '_nosid' => true]);
            return '<a class="kramkit-catalog-price-notice" href="' . $this->escaper->escapeUrl($url) . '">' . $text . '</a>';
        }
        if ($this->httpContext->getValue(CustomerContext::CONTEXT_AUTH)) {
            return '<span class="kramkit-catalog-price-notice">'
                . $this->escaper->escapeHtml(__('Prices are unavailable for your account.')) . '</span>';
        }

        return '<a class="kramkit-catalog-price-notice" href="'
            . $this->escaper->escapeUrl($this->url->getUrl('customer/account/login')) . '">'
            . $this->escaper->escapeHtml(__('Sign in to check price availability.')) . '</a>';
    }
}
