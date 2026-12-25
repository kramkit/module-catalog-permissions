<?php
declare(strict_types=1);

namespace KramKit\CatalogPermissions\Model;

use Magento\Framework\Exception\InputException;

class Transfer
{
    private const MAX_BYTES = 16 * 1024 * 1024;
    private const MAX_ROWS = 500;
    private const LISTS = ['store_ids', 'group_ids', 'customer_ids', 'companies', 'roles', 'category_ids', 'skus'];
    private const USE_DEFAULT_WHEN_EMPTY = ['rule_id', 'version', 'priority', 'variants', 'cta', 'status'];
    private const COLUMNS = [
        'external_id', 'rule_id', 'version', 'name', 'status', 'priority', 'store_ids', 'group_ids',
        'customer_ids', 'companies', 'roles', 'target', 'category_ids', 'skus', 'variants', 'conditions',
        'customer_conditions', 'starts_at', 'ends_at', 'action', 'message', 'cta', 'path',
    ];
    private const REQUIRED = ['name', 'target', 'action'];

    public function __construct(private readonly RuleRepository $rules)
    {
    }

    public function export(): string
    {
        $rows = [];
        foreach ($this->rules->all() as $rule) {
            if (trim((string)($rule['external_id'] ?? '')) !== '') {
                unset($rule['rule_id'], $rule['version']);
            }
            $rows[] = $rule;
        }
        return $this->write($rows);
    }

    public function import(string $csv): int
    {
        $batch = [];
        foreach ($this->read($csv, self::REQUIRED, self::COLUMNS) as $row => $rule) {
            foreach ($rule as $field => $value) {
                if (in_array($field, self::LISTS, true)) {
                    $rule[$field] = $this->listValue($value, $field, $row);
                } elseif (in_array($field, ['conditions', 'customer_conditions'], true) && trim($value) === '[]') {
                    $rule[$field] = '';
                } elseif (in_array($field, self::USE_DEFAULT_WHEN_EMPTY, true) && $value === '') {
                    unset($rule[$field]);
                } else {
                    $rule[$field] = $this->unescape($value);
                }
            }
            $id = (int)($rule['rule_id'] ?? 0);
            $version = (int)($rule['version'] ?? 0);
            if (($id > 0 && $version <= 0)
                || ($id === 0 && trim($rule['external_id'] ?? '') === '')
            ) {
                throw new InputException(__('CSV row %1 requires an external ID or a local rule ID and edit version.', $row));
            }
            $batch[] = $rule;
        }
        return $batch ? count($this->rules->saveMany($batch)) : 0;
    }

    /**
     * Convert an external CSV to reviewable native rows. Keys of $columnMap and $defaults are native column names.
     */
    public function convertLegacyCsv(string $csv, array $columnMap, array $defaults = []): string
    {
        $fields = array_unique(array_merge(array_keys($columnMap), array_keys($defaults)));
        $allowed = array_diff(self::COLUMNS, ['rule_id', 'version', 'status']);
        if (array_diff($fields, $allowed) || array_diff([...self::REQUIRED, 'external_id'], $fields)
            || array_filter($columnMap, static fn (mixed $column): bool => !is_string($column) || $column === '')
        ) {
            throw new InputException(__('Map the external ID, name, target and action to supported CSV columns.'));
        }

        $rows = [];
        foreach ($this->read($csv, array_values($columnMap)) as $source) {
            $rule = $defaults;
            foreach ($columnMap as $target => $column) {
                $rule[$target] = $source[$column];
            }
            $rule['status'] = 'draft';
            $rows[] = $rule;
        }
        return $this->write($rows);
    }

    private function listValue(string $value, string $field, int $row): array
    {
        if ($value === '') {
            return [];
        }
        try {
            $decoded = json_decode($value, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $decoded = null;
        }
        if (!str_starts_with(ltrim($value), '[') || !is_array($decoded) || !array_is_list($decoded)) {
            throw new InputException(__('CSV row %1 needs a JSON array for %2.', $row, $field));
        }
        return $decoded;
    }

    /** @return iterable<int, array<string, string>> */
    private function read(string $csv, array $required, ?array $allowed = null): iterable
    {
        if (strlen($csv) > self::MAX_BYTES || !mb_check_encoding($csv, 'UTF-8') || str_contains($csv, "\0")) {
            throw new InputException(__('Upload a UTF-8 CSV up to 16 MiB.'));
        }
        if (str_starts_with($csv, "\xef\xbb\xbf")) {
            $csv = substr($csv, 3);
        }
        $stream = fopen('php://temp', 'w+b');
        try {
            if (fwrite($stream, $csv) !== strlen($csv)) {
                throw new InputException(__('The CSV could not be read.'));
            }
            rewind($stream);
            $headers = fgetcsv($stream, 0, ',', '"', '');
            if (!$headers || !$this->validRecord(substr($csv, 0, ftell($stream)))
                || in_array(null, $headers, true) || in_array('', $headers, true)
                || count($headers) !== count(array_unique($headers))
            ) {
                throw new InputException(__('The CSV must have unique, nonempty column headers.'));
            }
            if (array_diff($required, $headers) || ($allowed !== null && array_diff($headers, $allowed))) {
                throw new InputException(__('The CSV header does not match the required columns.'));
            }
            $number = 1;
            $count = 0;
            while (($offset = ftell($stream)) < strlen($csv)
                && ($values = fgetcsv($stream, 0, ',', '"', '')) !== false
            ) {
                ++$number;
                if ($values === [null]) {
                    continue;
                }
                $record = substr($csv, $offset, ftell($stream) - $offset);
                if (count($values) !== count($headers) || !$this->validRecord($record)) {
                    throw new InputException(__('CSV row %1 has invalid quoting or an incorrect number of columns.', $number));
                }
                if (++$count > self::MAX_ROWS) {
                    throw new InputException(__('Import up to %1 rule rows per file.', self::MAX_ROWS));
                }
                yield $number => array_combine($headers, $values);
            }
        } finally {
            fclose($stream);
        }
    }

    private function validRecord(string $record): bool
    {
        // fgetcsv accepts an unclosed quote at EOF. Reject truncated or malformed input before writing any rules.
        $field = '(?:"(?:[^"]++|"")*"|[^,"\r\n]*+)';
        return preg_match('/\A' . $field . '(?:,' . $field . ')*+(?:\r?\n)?\z/', $record) === 1;
    }

    private function write(iterable $rows): string
    {
        $stream = fopen('php://temp', 'w+b');
        try {
            if (fputcsv($stream, self::COLUMNS, ',', '"', '') === false) {
                throw new \RuntimeException('The rule CSV header could not be written.');
            }
            foreach ($rows as $rule) {
                $values = [];
                foreach (self::COLUMNS as $field) {
                    $value = $rule[$field] ?? '';
                    $values[] = is_array($value)
                        ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)
                        : $this->escape((string)$value);
                }
                if (fputcsv($stream, $values, ',', '"', '') === false) {
                    throw new \RuntimeException('A rule CSV row could not be written.');
                }
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) {
                throw new \RuntimeException('The rule CSV could not be read.');
            }
            return $csv;
        } finally {
            fclose($stream);
        }
    }

    private function escape(string $value): string
    {
        // Preserve literal apostrophes and prevent spreadsheet formulas in exported text.
        return preg_match("/^\\s*[=+@-]|^[\t\r\n']/", $value) ? "'" . $value : $value;
    }

    private function unescape(string $value): string
    {
        $plain = substr($value, 1);
        return str_starts_with($value, "'") && $this->escape($plain) !== $plain ? $plain : $value;
    }
}
