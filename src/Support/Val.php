<?php

declare(strict_types=1);

namespace ErnestDefoe\Lookout\Support;

/** Typed reads of untyped values (query-builder rows, decoded JSON, config). */
final class Val
{
    public static function int(mixed $v, int $default = 0): int
    {
        return is_int($v) ? $v : (is_numeric($v) ? (int) $v : $default);
    }

    public static function float(mixed $v, float $default = 0.0): float
    {
        return is_float($v) || is_int($v) ? (float) $v : (is_numeric($v) ? (float) $v : $default);
    }

    public static function str(mixed $v, string $default = ''): string
    {
        return is_string($v) ? $v : (is_int($v) || is_float($v) ? (string) $v : $default);
    }

    /** @return array<string, mixed> */
    public static function map(mixed $v): array
    {
        if (! is_array($v)) {
            return [];
        }
        $out = [];
        foreach ($v as $k => $x) {
            $out[(string) $k] = $x;
        }

        return $out;
    }
}
