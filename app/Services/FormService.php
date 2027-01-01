<?php
declare(strict_types=1);

namespace MiniCms\Services;

// Ozel formlar: alan tanimi dogrulama + gonderi dogrulama (saf, test edilebilir).
// Alan: {key, label, type, required, placeholder?, helpText?, min?, max?, options?}
final class FormService
{
    /** @var list<string> */
    public const TYPES = ['text', 'email', 'phone', 'number', 'date', 'url', 'textarea', 'select', 'radio', 'checkbox', 'file'];

    /** @return list<string> */
    public static function validateFields(mixed $fields): array
    {
        if (!is_array($fields) || $fields === []) return ['empty'];
        if (count($fields) > 20) return ['too_many'];
        $keys = [];
        foreach ($fields as $i => $f) {
            if (!is_array($f)) return ["field#$i"];
            $key = (string)($f['key'] ?? '');
            if (!preg_match('/^[a-z0-9_]{1,32}$/', $key)) return ["key#$i"];
            if (in_array($key, $keys, true)) return ['dup:' . $key];
            $keys[] = $key;
            if (trim((string)($f['label'] ?? '')) === '' || mb_strlen((string)$f['label']) > 120) return ["label#$i"];
            $type = $f['type'] ?? 'text';
            if (!in_array($type, self::TYPES, true)) return ["type#$i"];
            if (isset($f['placeholder']) && (mb_strlen((string)$f['placeholder']) > 120)) return ["placeholder#$i"];
            if (isset($f['helpText']) && (mb_strlen((string)$f['helpText']) > 200)) return ["helpText#$i"];
            if (isset($f['min'])) {
                if (!is_int($f['min']) || $f['min'] < 0 || $f['min'] > 100000) return ["min#$i"];
            }
            if (isset($f['max'])) {
                if (!is_int($f['max']) || $f['max'] < 0 || $f['max'] > 100000) return ["max#$i"];
            }
            if (isset($f['min']) && isset($f['max']) && $f['min'] > $f['max']) return ["minmax#$i"];
            if (in_array($type, ['select', 'radio'], true)) {
                $opts = $f['options'] ?? null;
                if (!is_array($opts) || count($opts) < 2 || count($opts) > 20) return ["options#$i"];
                foreach ($opts as $o) {
                    if (!is_string($o) || trim($o) === '' || mb_strlen($o) > 120) return ["options#$i"];
                }
            }
        }
        return [];
    }

    /**
     * @param list<array<string,mixed>> $fields
     * @param array<string,mixed> $values
     * @return array{errors:list<string>,clean:array<string,string>}
     */
    public static function validateSubmission(array $fields, array $values): array
    {
        $errors = [];
        $clean = [];
        foreach ($fields as $f) {
            $key = (string)$f['key'];
            $type = (string)$f['type'];
            $required = !empty($f['required']);
            if (in_array($type, ['checkbox'], true)) {
                $v = $values[$key] ?? '0';
                $clean[$key] = $v === '1' || $v === 'on' || $v === 'true' ? '1' : '0';
                continue;
            }
            if ($type === 'file') continue;
            $v = trim((string)($values[$key] ?? ''));
            if ($v === '' && $required) { $errors[] = 'required:' . $key; continue; }
            if ($v === '') { $clean[$key] = ''; continue; }
            if (mb_strlen($v) > 2000) { $errors[] = 'too_long:' . $key; continue; }
            $min = isset($f['min']) ? (int)$f['min'] : null;
            $max = isset($f['max']) ? (int)$f['max'] : null;
            if ($type === 'number') {
                if (!is_numeric($v)) { $errors[] = 'number:' . $key; continue; }
                $num = (float)$v;
                if ($min !== null && $num < $min) { $errors[] = 'min:' . $key; continue; }
                if ($max !== null && $num > $max) { $errors[] = 'max:' . $key; continue; }
            } else {
                $len = mb_strlen($v);
                if ($min !== null && $len < $min) { $errors[] = 'min:' . $key; continue; }
                if ($max !== null && $len > $max) { $errors[] = 'max:' . $key; continue; }
            }
            if ($type === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) { $errors[] = 'email:' . $key; continue; }
            if ($type === 'phone' && !preg_match('/^\+?[0-9\s\-().]{7,20}$/', $v)) { $errors[] = 'phone:' . $key; continue; }
            if ($type === 'url' && !filter_var($v, FILTER_VALIDATE_URL)) { $errors[] = 'url:' . $key; continue; }
            if ($type === 'date' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) { $errors[] = 'date:' . $key; continue; }
            if (($type === 'select' || $type === 'radio') && !in_array($v, array_map('strval', (array)($f['options'] ?? [])), true)) {
                $errors[] = 'option:' . $key;
                continue;
            }
            if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $v)) { $errors[] = 'invalid:' . $key; continue; }
            $clean[$key] = mb_substr($v, 0, 2000);
        }
        return ['errors' => $errors, 'clean' => $clean];
    }
}
