<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model\Api;

use KramKit\CatalogPermissions\Model\Access;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Media\Config as Media;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\UrlRewrite\Model\UrlFinderInterface;

class ProductCards
{
    public function __construct(
        private readonly Access $access,
        private readonly CollectionFactory $products,
        private readonly Visibility $visibility,
        private readonly Media $media,
        private readonly ?UrlFinderInterface $urls = null
    ) {
    }

    /**
     * @param string[] $skus
     * @param array<string, mixed>|null $fields GraphQL selection by schema name, or null for complete cards.
     */
    public function get(array $skus, int $storeId, ?array $fields = null): array
    {
        if ($storeId <= 0 || $this->access->storeId() !== $storeId) {
            return [];
        }
        $policy = $this->access->current();
        [$include, $ids] = $policy->filter(false, false);
        if ($include && !$ids) {
            return [];
        }
        $name = $fields === null || isset($fields['name']);
        $description = $fields === null || isset($fields['description']);
        $imageUrl = $fields === null || isset($fields['image_url']);
        $url = $fields === null || isset($fields['url']);
        $attributes = ['status', 'visibility'];
        foreach (['name' => $name, 'short_description' => $description,
            'small_image' => $imageUrl, 'url_key' => $url] as $attribute => $needed) {
            if ($needed) {
                $attributes[] = $attribute;
            }
        }
        $visibilityIds = $this->visibility->getVisibleInSiteIds();
        $collection = $this->products->create();
        $collection->addStoreFilter($storeId)
            ->addAttributeToSelect($attributes)
            ->addAttributeToFilter('sku', ['in' => $skus])
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->addAttributeToFilter('visibility', ['in' => $visibilityIds]);

        // This collection has the sanitized-card policy. Native catalog APIs still exclude hidden prices.
        if ($ids) {
            $collection->getSelect()->where($include ? 'e.entity_id IN (?)' : 'e.entity_id NOT IN (?)', $ids);
        }
        $collection->setFlag('kramkit_permissions_applied', true);

        $items = [];
        $cards = array_fill_keys($skus, null);
        foreach ($collection as $product) {
            $sku = (string)$product->getSku();
            $id = (int)$product->getId();
            $rule = $policy->rule($id);
            $decision = $rule['action'] ?? 'allow';
            if ($decision === 'hide' || !array_key_exists($sku, $cards)
                || (int)$product->getStatus() !== Status::STATUS_ENABLED
                || !in_array((int)$product->getVisibility(), $visibilityIds, true)
            ) {
                continue;
            }
            $items[$id] = [$product, $sku, $decision, $rule];
        }
        if ($url && $this->urls && count($items) > 1) {
            $this->loadPaths($items, $storeId);
        }
        foreach ($items as [$product, $sku, $decision, $rule]) {
            $showPrice = $decision !== 'price';
            $cta = $rule['cta'] ?? 'default';
            $image = $imageUrl ? (string)$product->getSmallImage() : '';
            $cards[$sku] = [
                'sku' => $sku,
                'name' => $name ? $this->plainText((string)$product->getName()) : '',
                'description' => $description && $showPrice ? $this->plainText((string)$product->getShortDescription()) : null,
                'image_url' => $image !== '' && $image !== 'no_selection'
                    ? $this->httpUrl($this->media->getMediaUrl($image)) : null,
                'url' => $url ? $this->httpUrl($product->getProductUrl(false)) : null,
                'action' => strtoupper($decision),
                'price_visible' => $showPrice,
                'purchase_allowed' => $decision === 'allow',
                'cta' => strtoupper($cta),
                'cta_path' => in_array($cta, ['quote', 'wholesale', 'custom'], true) ? ($rule['path'] ?? null) : null,
            ];
        }
        return array_values(array_filter($cards));
    }

    /** Use the same store and canonical path criteria as Magento's per-product URL model. */
    private function loadPaths(array $items, int $storeId): void
    {
        $pending = [];
        foreach ($items as $id => [$product]) {
            if ($product->getRequestPath() === null && !$product->getCategoryId() && !$product->hasUrlDataObject()) {
                $pending[$id] = $product;
            }
        }
        if (count($pending) < 2) {
            return;
        }
        $paths = [];
        foreach ($this->urls->findAllByData([
            'entity_type' => 'product', 'entity_id' => array_keys($pending), 'store_id' => $storeId,
            'redirect_type' => 0
        ]) as $rewrite) {
            $id = (int)$rewrite->getEntityId();
            // The generic storage adapter compares metadata as a raw column in batch reads.
            // Select canonical rows here so a category path cannot replace a direct product URL.
            if (empty($rewrite->getMetadata()['category_id'])) {
                $paths[$id][] = $rewrite->getRequestPath();
            }
        }
        foreach ($pending as $id => $product) {
            // Leave ambiguous paths to the normal URL provider. False is Magento's known-miss sentinel.
            if (count($paths[$id] ?? []) <= 1) {
                $product->setRequestPath($paths[$id][0] ?? false);
            }
        }
    }

    private function plainText(string $text): string
    {
        $decoded = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE, 'UTF-8');
        return trim(strip_tags($decoded));
    }

    private function httpUrl(string $url): ?string
    {
        $parts = parse_url($url);
        return isset($parts['host']) && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            ? $url : null;
    }
}
