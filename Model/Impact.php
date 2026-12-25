<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;

class Impact
{
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly RuleRepository $rules,
        private readonly RuleValidator $validator,
        private readonly Policies $policies,
        private readonly Catalog $catalog
    ) {
    }

    public function compare(int $store, int $group, array $draft, int $customerId = 0): array
    {
        $this->validator->assertScope($store, $group);
        if ($customerId && $this->catalog->groupForCustomer($customerId) !== $group) {
            throw new LocalizedException(__('Choose the customer’s actual group.'));
        }
        $rule = $this->validator->normalize($draft);
        $rule['_preview'] = true;
        $rule['status'] = 'active';
        $rule['rule_id'] = $rule['rule_id'] ?: PHP_INT_MAX;
        $rules = $this->rules->all();
        $before = new Policy($rules, $store, $group, $this->catalog, null, $customerId);
        $rules[$rule['rule_id']] = $rule;
        $after = new Policy($rules, $store, $group, $this->catalog, null, $customerId, $rule['rule_id']);
        $summary = array_fill_keys(['scanned', 'hidden', 'exposed', 'price_hidden', 'price_exposed',
            'blocked', 'unblocked', 'conflicts', 'carts', 'targeted', 'winning'], 0);
        $summary['samples'] = [];
        $summary['enabled'] = $this->policies->enabled($store);
        $db = $this->resource->getConnection();
        $website = $db->fetchOne($db->select()->from($this->table('store'), 'website_id')->where('store_id = ?', $store));
        $last = 0;
        do {
            $items = $db->fetchPairs($db->select()
                ->from(['p' => $this->table('catalog_product_entity')], ['entity_id', 'sku'])
                ->join(['w' => $this->table('catalog_product_website')], 'p.entity_id = w.product_id', [])
                ->where('w.website_id = ?', $website)->where('p.entity_id > ?', $last)
                ->order('p.entity_id ASC')->limit(2000));
            foreach ($items as $id => $sku) {
                $last = (int)$id;
                ++$summary['scanned'];
                [$target, $win, $conflict] = $after->overlap($last);
                $summary['targeted'] += (int)$target;
                $summary['winning'] += (int)$win;
                $summary['conflicts'] += (int)$conflict;
                $from = $before->action($last);
                $to = $after->action($last);
                if ($from === $to) {
                    continue;
                }
                $summary['hidden'] += (int)($to === 'hide');
                $summary['exposed'] += (int)($from === 'hide');
                $priced = ['allow', 'cart'];
                if (in_array($from, $priced, true) !== in_array($to, $priced, true)) {
                    ++$summary[in_array($to, $priced, true) ? 'price_exposed' : 'price_hidden'];
                }
                $summary['blocked'] += (int)($from === 'allow');
                $summary['unblocked'] += (int)($to === 'allow');
                if (count($summary['samples']) < 30) {
                    $summary['samples'][] = ['sku' => $sku, 'before' => $from, 'after' => $to];
                }
            }
        } while (count($items) === 2000);
        $summary['shadowed'] = $summary['targeted'] > 0 && !$summary['winning'];
        $query = $db->select()->from(['q' => $this->table('quote')], ['entity_id'])
            ->join(['i' => $this->table('quote_item')], 'i.quote_id = q.entity_id', ['product_id'])
            ->where('q.store_id = ?', $store)->where('q.customer_group_id = ?', $group)->where('q.is_active = 1');
        if ($customerId) {
            $query->where('q.customer_id = ?', $customerId);
        }
        $affected = [];
        foreach ($db->query($query) as $item) {
            $id = (int)$item['product_id'];
            if ($before->action($id) !== $after->action($id)) {
                $affected[$item['entity_id']] = true;
            }
        }
        $summary['carts'] = count($affected);
        return $summary;
    }

    public function matrix(string $sku): array
    {
        $id = $this->catalog->productId(trim($sku));
        $db = $this->resource->getConnection();
        $stores = $db->fetchCol($db->select()->from($this->table('store'), 'store_id')->where('store_id > 0'));
        $groups = $db->fetchCol($db->select()->from($this->table('customer_group'), 'customer_group_id'));
        $rows = [];
        foreach ($stores as $store) {
            foreach ($groups as $group) {
                $policy = new Policy($this->rules->all(), (int)$store, (int)$group, $this->catalog);
                $rows[] = ['store_id' => (int)$store, 'group_id' => (int)$group,
                    'action' => $policy->action($id), 'enabled' => $this->policies->enabled((int)$store)];
            }
        }
        return $rows;
    }

    private function table(string $name): string
    {
        return $this->resource->getTableName($name);
    }
}
