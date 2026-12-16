<?php

namespace Modules\Catalog\Support;

use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;

final class VariantAxes
{
    public const LIMIT = 1000;

    public const DIMENSIONS = 8;

    public static function key(string $value): string
    {
        return mb_strtolower(WorkspaceAccess::digits(strtr(trim($value), ['ي' => 'ی', 'ك' => 'ک'])));
    }

    public static function values(mixed $raw, string $field = 'variantFeatures'): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[,،\r\n]+/u', $raw);
        }
        $values = [];
        if (! is_array($raw)) {
            $raw = [];
        }
        foreach ($raw as $value) {
            if (! is_string($value) || mb_strlen(trim($value)) > 50) {
                throw ValidationException::withMessages([$field => 'هر مقدار باید متنی با حداکثر ۵۰ نویسه باشد.']);
            }
            if (trim($value) !== '') {
                $values[self::key($value)] ??= trim($value);
            }
        }
        if (! $values || count($values) > self::LIMIT) {
            throw ValidationException::withMessages([$field => 'برای هر ویژگی بین ۱ تا ۱۰۰۰ مقدار مجزا وارد کنید.']);
        }

        return array_values($values);
    }

    public static function parse(array $attributes, string $field = 'variantFeatures'): array
    {
        if (! $attributes || count($attributes) > self::DIMENSIONS) {
            throw ValidationException::withMessages([$field => 'بین یک تا هشت ویژگی تعریف کنید.']);
        }
        $result = [];
        foreach ($attributes as $a) {
            $name = is_string($a['name'] ?? null) ? trim($a['name']) : '';
            $key = self::key($name);
            if ($name === '' || mb_strlen($name) > 40 || is_numeric($name) || isset($result[$key])) {
                throw ValidationException::withMessages([$field => 'نام هر ویژگی باید یکتا، غیرعددی و حداکثر ۴۰ نویسه باشد.']);
            }
            $result[$key] = ['name' => $name, 'values' => self::values($a['values'] ?? null, $field)];
        }

        return array_values($result);
    }

    public static function coordinates(array $axes, array $options): ?array
    {
        if (count($axes) !== count($options)) {
            return null;
        }
        $result = [];
        foreach ($axes as $axis) {
            $index = array_search($options[$axis['name']] ?? null, $axis['values'], true);
            if ($index === false) {
                return null;
            }
            $result[] = $index;
        }

        return $result;
    }
}
