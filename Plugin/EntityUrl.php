<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Plugin;

use KramKit\CatalogPermissions\Model\Access;
use Magento\UrlRewriteGraphQl\Model\Resolver\AbstractEntityUrl;

class EntityUrl
{
    public function __construct(private readonly Access $access)
    {
    }

    public function afterResolve(AbstractEntityUrl $subject, ?array $result): ?array
    {
        $id = (int)($result['id'] ?? 0);
        $denied = match ($result['type'] ?? null) {
            'PRODUCT' => in_array($this->access->action($id), ['hide', 'price'], true),
            'CATEGORY' => $this->access->current()->categoryHidden($id),
            default => false
        };
        return $denied ? null : $result;
    }
}
