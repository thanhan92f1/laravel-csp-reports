<?php

namespace LaravelCspReports\Support;

/**
 * Typed accessors for decoded JSON, which is untrusted and loosely typed.
 *
 * @internal
 */
final class Field
{
    /**
     * Return the first key that holds a non-empty string.
     *
     * @param  array<mixed>  $data
     */
    public static function string(array $data, string ...$keys): ?string
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * Return the first key that holds a non-negative integer (or a numeric
     * string representing one).
     *
     * @param  array<mixed>  $data
     */
    public static function int(array $data, string ...$keys): ?int
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;

            if (is_int($value) && $value >= 0) {
                return $value;
            }

            if (is_float($value) && $value >= 0 && $value <= PHP_INT_MAX && floor($value) === $value) {
                return (int) $value;
            }

            if (is_string($value) && ctype_digit($value) && strlen($value) < 19) {
                return (int) $value;
            }
        }

        return null;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>|null
     */
    public static function array(array $data, string $key): ?array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? $value : null;
    }

    /**
     * Keep only the string members of a configuration list.
     *
     * @return list<string>
     */
    public static function stringList(mixed $value): array
    {
        $strings = [];

        foreach (is_array($value) ? $value : [] as $item) {
            if (is_string($item) && $item !== '') {
                $strings[] = $item;
            }
        }

        return $strings;
    }

    public static function truncate(?string $value, int $length): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_strlen($value) > $length ? mb_substr($value, 0, $length) : $value;
    }
}
