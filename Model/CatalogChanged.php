<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

class CatalogChanged implements ObserverInterface
{
    public function __construct(
        private readonly TargetIndex $index,
        private readonly RuleRepository $rules,
        private readonly CacheInvalidator $cache
    ) {
    }

    public function execute(Observer $observer): void
    {
        $this->refresh();
    }

    public function afterUpdateAttributes(object $subject, $result)
    {
        $this->refresh();
        return $result;
    }

    private function refresh(): void
    {
        $this->index->invalidate(0);
        foreach ($this->rules->all() as $rule) {
            if ($rule['status'] === 'active') {
                $this->cache->clean();
                break;
            }
        }
    }
}
