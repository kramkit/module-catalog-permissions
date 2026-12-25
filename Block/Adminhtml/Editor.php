<?php

declare(strict_types=1);

namespace KramKit\CatalogPermissions\Block\Adminhtml;

class Editor extends Workspace
{
    private const DEFAULTS = [
        'rule_id' => 0,
        'version' => 0,
        'name' => '',
        'status' => 'draft',
        'priority' => 100,
        'target' => 'all',
        'action' => 'hide',
        'variants' => 'linked',
        'cta' => 'default',
    ];

    public function value(string $field, string $separator = ''): string
    {
        $value = $this->getData('rule')[$field] ?? self::DEFAULTS[$field] ?? '';
        if ($separator !== '' && is_array($value)) {
            return implode($separator, array_filter($value, 'is_scalar'));
        }

        return is_scalar($value) ? (string)$value : '';
    }

    /** @return int[] */
    public function selectedIds(string $field): array
    {
        $values = $this->getData('rule')[$field] ?? [];
        if (!is_array($values)) {
            return [];
        }
        $ids = [];
        foreach ($values as $value) {
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($id !== false) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    public function renderPreview(): string
    {
        $this->getChildBlock('preview')->addData([
            'scenario' => $this->getData('scenario'),
            'current_result' => $this->getData('current_result'),
            'draft_result' => $this->getData('draft_result'),
            'impact' => $this->getData('impact'),
        ]);

        return $this->getChildHtml('preview');
    }

    public function scheduleValue(string $field): string
    {
        $value = $this->value($field);

        return preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/D', $value)
            ? str_replace(' ', 'T', substr($value, 0, 16))
            : '';
    }

    public function conditionsValue(string $field): string
    {
        $value = $this->getData('rule')[$field] ?? [];

        return is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function callsToAction(): array
    {
        return [
            'default' => __('No action link'),
            'login' => __('Sign In'),
            'quote' => __('Request a Quote'),
            'wholesale' => __('Apply for Wholesale'),
            'custom' => __('Learn More'),
            'private' => __('Private Storefront (guest catalog only)'),
        ];
    }

    public function renderConditions(): string
    {
        foreach (['conditions', 'customer_conditions'] as $field) {
            $this->getChildBlock($field)->setData('value', $this->conditionsValue($field));
        }

        return $this->getChildHtml('conditions') . $this->getChildHtml('customer_conditions');
    }
}
