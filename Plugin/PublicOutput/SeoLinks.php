<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin\PublicOutput;

use KramKit\CatalogPermissions\Model\PublicOutput\GuestCatalog;
use KramKit\CatalogPermissions\Model\PublicOutput\GuestUrls;
use Magento\Store\Model\Store;

class SeoLinks
{
    public function __construct(
        private readonly GuestCatalog $catalog,
        private readonly GuestUrls $urls,
        private readonly SeoCollection $collections
    ) {
    }

    public function afterStandalone(object $subject, array $paths, array $requested, int $storeId): array
    {
        return array_filter(
            $paths,
            fn (string $path): bool => $this->urls->allows($path, $storeId, followConfiguredLink: true)
        );
    }

    public function afterGet(object $subject, array $links, string $configured, int $storeId): array
    {
        return array_values(array_filter(
            $links,
            fn (array $link): bool => $this->urls->allows(
                $link['url'],
                $storeId,
                $this->collections->collectingLlms(),
                followConfiguredLink: true
            )
        ));
    }

    public function afterLinks(object $subject, array $links, array $context, Store $store): array
    {
        return array_filter(
            $links,
            fn (string $url): bool => $this->allowsDestination($url, $context, (int)$store->getId())
        );
    }

    public function afterMain(object $subject, string $url, array $context, Store $store, string $own): string
    {
        return $url === $own || $this->allowsDestination($url, $context, (int)$store->getId()) ? $url : $own;
    }

    private function allowsDestination(string $url, array $context, int $currentStore): bool
    {
        $targetStore = $this->urls->storeForUrl($url, $currentStore);
        $id = (int)($context['id'] ?? 0);
        $type = $context['type'] ?? '';
        if ($id && $targetStore !== $currentStore) {
            $policy = $this->catalog->policy($targetStore);
            $action = $policy->action($id);
            if (($type === 'product' && ($action === 'hide' || ($action === 'price' && $this->collections->collectingLlms())))
                || ($type === 'category' && $policy->categoryHidden($id))
            ) {
                return false;
            }
        }
        return $this->urls->allows($url, $targetStore, $this->collections->collectingLlms());
    }
}
