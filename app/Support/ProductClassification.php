<?php

namespace App\Support;

use Illuminate\Validation\Rule;

class ProductClassification
{
    public static function rules(mixed $group, mixed $category): array
    {
        $groups = config('product_categories');
        $options = is_string($group) ? ($groups[$group] ?? []) : [];
        $sizeRequired = is_string($category) && isset($options[$category]);

        return [
            'category_group' => ['nullable', 'string', Rule::in(array_keys($groups))],
            'category' => ['required', 'string', 'max:255', Rule::when($options !== [], Rule::in(array_keys($options)))],
            'size' => [Rule::requiredIf($sizeRequired), 'nullable', 'string', 'max:80'],
        ];
    }

    public static function baseName(string $name, ?string $size): string
    {
        if ($size === null || $size === '') {
            return $name;
        }

        $characters = mb_str_split(preg_replace('/\s+/u', '', $size));
        $suffix = implode('\s*', array_map(fn ($character) => preg_quote($character, '/'), $characters));

        return preg_replace('/\s+'.$suffix.'$/iu', '', $name);
    }

    public static function displayName(string $name, ?string $size): string
    {
        return trim(self::baseName($name, $size).' '.$size);
    }
}
