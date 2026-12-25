<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model\PublicOutput;

use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;

class GuestUrls
{
    public function __construct(
        private readonly GuestCatalog $catalog,
        private readonly StoreManagerInterface $stores,
        private readonly UrlFinderInterface $rewrites
    ) {
    }

    public function allows(string $url, int $storeId, bool $withPrices = false, bool $followConfiguredLink = false): bool
    {
        $path = $this->path($url, $storeId);
        if ($path === null) {
            return true;
        }
        [$path, $storeId] = $path;
        $policy = $this->catalog->policy($storeId);
        if (!$policy->hasRules() && !$followConfiguredLink) {
            return true;
        }
        $visited = [];
        while ($path !== '') {
            $key = $storeId . ':' . $path;
            if (isset($visited[$key]) || count($visited) >= 16) {
                return false;
            }
            $visited[$key] = true;
            if (preg_match('~^catalog/(product|category)/view/id/([1-9][0-9]*)(?:/|$)~i', rawurldecode($path), $match)) {
                return strtolower($match[1]) === 'category'
                    ? !$policy->categoryHidden((int)$match[2])
                    : $this->productAllowed($policy->action((int)$match[2]), $withPrices);
            }
            $rewrite = $this->rewrites->findOneByData(['request_path' => $path, 'store_id' => $storeId]);
            if ($rewrite === null) {
                return true;
            }
            $id = (int)$rewrite->getEntityId();
            if ($rewrite->getEntityType() === 'category') {
                return !$policy->categoryHidden($id);
            }
            if ($rewrite->getEntityType() === 'product') {
                $categoryId = (int)($rewrite->getMetadata()['category_id'] ?? 0);
                return $this->productAllowed($policy->action($id), $withPrices)
                    && (!$categoryId || !$policy->categoryHidden($categoryId));
            }
            $target = (string)$rewrite->getTargetPath();
            $path = $this->path($target, $storeId);
            if ($path === null) {
                return true;
            }
            [$path, $storeId] = $path;
            $policy = $this->catalog->policy($storeId);
        }
        return true;
    }

    public function storeForUrl(string $url, int $fallback): int
    {
        return $this->path($url, $fallback)[1] ?? $fallback;
    }

    private function productAllowed(string $action, bool $withPrices): bool
    {
        return $action !== 'hide' && (!$withPrices || $action !== 'price');
    }

    /** @return array{string, int}|null */
    private function path(string $url, int $storeId): ?array
    {
        if (str_starts_with($url, '//')) {
            $url = 'https:' . $url;
        }
        if (!preg_match('~^https?://~i', $url)) {
            return preg_match('~^[a-z][a-z0-9+.-]*:~i', $url) ? null : [$this->normalize($url), $storeId];
        }
        $best = '';
        $matchedId = $storeId;
        foreach ($this->stores->getStores() as $store) {
            foreach ([true, false] as $secure) {
                $base = rtrim($store->getBaseUrl(UrlInterface::URL_TYPE_LINK, $secure), '/') . '/';
                if (strlen($base) >= strlen($best) && str_starts_with($url, $base)
                    && (strlen($base) !== strlen($best) || (int)$store->getId() === $storeId)
                ) {
                    $best = $base;
                    $matchedId = (int)$store->getId();
                }
            }
        }
        return $best === '' ? null : [$this->normalize(substr($url, strlen($best))), $matchedId];
    }

    private function normalize(string $path): string
    {
        return trim((string)parse_url($path, PHP_URL_PATH), '/');
    }
}
