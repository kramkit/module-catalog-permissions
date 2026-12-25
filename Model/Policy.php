<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

/** Keep one default and sparse winning rule IDs. A catalog-wide rule never enumerates the catalog. */
class Policy
{
    private array $products = [];
    private array $categories = [];
    private array $rules = [];
    private int $default = 0;
    private bool $defaultHidden = false;
    private array $matches = [];
    private bool $price = false;
    private ?bool $mayHidePrices = null;
    private bool $loaded = false;
    private ?array $membership = null;
    private ?string $outputFingerprint = null;

    public function __construct(
        array $rules,
        private readonly int $storeId,
        int $groupId,
        private readonly Catalog $catalog,
        ?int $traceId = null,
        private readonly int $customerId = 0,
        private readonly ?int $observe = null,
        bool $defer = false
    ) {
        // Runtime candidates arrive in priority and ID order. Simulations can insert or replace any rule.
        if (!$defer) {
            usort($rules, static fn (array $a, array $b): int =>
                [$a['priority'], $a['rule_id']] <=> [$b['priority'], $b['rule_id']]);
        }
        $time = gmdate('Y-m-d H:i');
        $trees = [];
        foreach ($rules as $rule) {
            if ($rule['status'] !== 'active' || !self::withinWindow($rule, $time)
                || ($rule['store_ids'] && !in_array($storeId, $rule['store_ids'], true))
                || ($rule['group_ids'] && !in_array($groupId, $rule['group_ids'], true))
                || (!$customerId && !empty($rule['customer_conditions']))
            ) {
                continue;
            }
            $scoped = !empty($rule['companies']) || !empty($rule['roles']);
            if (($scoped || !empty($rule['customer_ids'])) && !$catalog->accepts(
                ['customer_conditions' => []] + $rule, $storeId, $customerId, $scoped ? $this->membership() : []
            )) {
                continue;
            }
            $key = $rule['rule_id'];
            $this->rules[$key] = $rule;
            if (!empty($rule['customer_conditions'])) {
                $trees[$key] = $rule['customer_conditions'];
            }
        }
        if ($trees) {
            $passed = $catalog->matchingCustomerRules($trees, $storeId, $customerId);
            $this->rules = array_diff_key($this->rules, array_diff_key($trees, $passed));
        }
        foreach ($this->rules as $key => $rule) {
            if ($rule['target'] === 'all' && empty($rule['conditions'])) {
                $this->default = $key;
                break;
            }
        }
        if (!$defer || $traceId !== null || $observe !== null) {
            $this->resolveTargets($traceId);
        }
    }

    public function membership(): array
    {
        return $this->membership ??= $this->customerId
            ? $this->catalog->membership($this->storeId, $this->customerId) : [];
    }

    /** Page-cache hits only need the audience fingerprint, never the product lists. */
    public function resolveTargets(?int $traceId = null): void
    {
        if ($this->loaded) {
            return;
        }
        $catalog = $this->catalog;
        $storeId = $this->storeId;
        $observe = $this->observe;
        $ids = [];
        $covered = false;
        foreach ($this->rules as $id => $rule) {
            if ($rule['target'] === 'all' && empty($rule['conditions'])) {
                if ($traceId === null && $observe === null) {
                    $covered = true;
                    if (in_array($rule['action'], ['hide', 'allow'], true)) {
                        break;
                    }
                }
                continue;
            }
            if ($covered && !self::affectsCategories($rule)) {
                continue;
            }
            if (!empty($rule['version']) && empty($rule['_preview'])) {
                $ids[] = $id;
            }
        }
        if ($ids) {
            $catalog->prefetch($storeId, $ids);
        }
        $productsDone = $categoriesDone = false;
        foreach ($this->rules as $key => $rule) {
            $all = $rule['target'] === 'all' && empty($rule['conditions']);
            $action = $rule['action'];
            $categoryRule = self::affectsCategories($rule);
            if ($productsDone && ($categoriesDone || !$categoryRule) && $traceId === null && $observe === null) {
                continue;
            }
            [$products, $categories] = $all ? [[], []] : $catalog->targets(['_store' => $storeId] + $rule);
            if ($traceId !== null && ($all || isset($products[$traceId]))) {
                $this->matches[] = $rule;
            }
            if ($observe !== null) {
                $this->observed[$key] = $all ? true : $products;
            }
            if (!$productsDone) {
                if ($all) {
                    $this->default = $key;
                    $this->price = $this->price || $action === 'price';
                    $productsDone = true;
                } else {
                    foreach ($products as $id => $_) {
                        if (!isset($this->products[$id])) {
                            $this->products[$id] = $key;
                            $this->price = $this->price || $action === 'price';
                        }
                    }
                }
            }
            if (!$categoriesDone && $categoryRule) {
                if ($all) {
                    $this->defaultHidden = $action === 'hide';
                    $categoriesDone = true;
                } else {
                    foreach ($categories as $id => $_) {
                        $this->categories[$id] ??= $action === 'hide';
                    }
                }
            }
        }
        $this->loaded = true;
    }

    private static function affectsCategories(array $rule): bool
    {
        return empty($rule['conditions']) && $rule['target'] !== 'skus'
            && in_array($rule['action'], ['hide', 'allow'], true);
    }

    private array $observed = [];

    /** Whether the simulated rule targets this item, wins and overlaps a different outcome. */
    public function overlap(int $id): array
    {
        $target = $this->observed[$this->observe] ?? [];
        if ($target !== true && !isset($target[$id])) {
            return [false, false, false];
        }
        $won = ($this->products[$id] ?? $this->default) === $this->observe;
        foreach ($this->observed as $key => $set) {
            if (($set === true || isset($set[$id])) && $this->rules[$key]['action'] !== $this->rules[$this->observe]['action']) {
                return [true, $won, true];
            }
        }
        return [true, $won, false];
    }

    public static function withinWindow(array $rule, ?string $now = null): bool
    {
        $now ??= gmdate('Y-m-d H:i');
        return (empty($rule['starts_at']) || $rule['starts_at'] <= $now)
            && (empty($rule['ends_at']) || $rule['ends_at'] > $now);
    }

    public function rule(int $id): array
    {
        if ($id && !$this->loaded) {
            $this->resolveTargets();
        }
        return $this->rules[$this->products[$id] ?? $this->default] ?? [];
    }

    public function action(int $id): string
    {
        return $this->rule($id)['action'] ?? 'allow';
    }

    public function categoryHidden(int $id): bool
    {
        $this->resolveTargets();
        return $this->categories[$id] ?? $this->defaultHidden;
    }

    public function matches(): array
    {
        return $this->matches;
    }

    public function hasRules(): bool
    {
        return (bool)$this->rules;
    }

    public function hasHiddenPrices(): bool
    {
        if (!$this->loaded) {
            // A catalog-wide price rule always applies to the default outcome. Without any
            // eligible price rule the facet can stay visible without expanding a single SKU.
            if (($this->rules[$this->default]['action'] ?? '') === 'price') {
                return true;
            }
            $this->mayHidePrices ??= in_array('price', array_column($this->rules, 'action'), true);
            if (!$this->mayHidePrices) {
                return false;
            }
            $this->resolveTargets();
        }
        return $this->price;
    }

    /** Public documents depend on assignments as well as rule versions. */
    public function outputFingerprint(): string
    {
        $this->resolveTargets();
        return $this->outputFingerprint ??= hash('sha256', serialize([
            $this->rules, $this->products, $this->categories, $this->default, $this->defaultHidden
        ]));
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode(array_column($this->rules, 'version', 'rule_id'), JSON_THROW_ON_ERROR));
    }

    /** @return array{0: bool, 1: int[]} Whether the list is an allowlist, then the IDs. */
    public function filter(bool $categories, bool $api): array
    {
        $this->resolveTargets();
        $denied = $api ? ['hide', 'price'] : ['hide'];
        $include = $categories ? $this->defaultHidden
            : in_array($this->rules[$this->default]['action'] ?? 'allow', $denied, true);
        $ids = [];
        foreach ($categories ? $this->categories : $this->products as $id => $decision) {
            $hidden = $categories ? $decision : in_array($this->rules[$decision]['action'], $denied, true);
            if ($hidden !== $include) {
                $ids[] = $id;
            }
        }
        return [$include, $ids];
    }
}
