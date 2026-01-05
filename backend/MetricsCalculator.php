<?php

class MetricsCalculator
{
    public static function safeDivide(float $numerator, float $denominator): float
    {
        if ($denominator == 0.0) {
            return 0.0;
        }

        return $numerator / $denominator;
    }

    public static function ctr(float $clicks, float $impressions): float
    {
        return self::safeDivide($clicks, $impressions) * 100.0;
    }

    public static function cpc(float $spend, float $clicks): float
    {
        return self::safeDivide($spend, $clicks);
    }

    public static function cpl(float $spend, float $leads): ?float
    {
        if ($leads <= 0.0) {
            return null;
        }

        return self::safeDivide($spend, $leads);
    }

    public static function parseNumber($value): float
    {
        if ($value === null) {
            return 0.0;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        $clean = trim((string) $value);
        if ($clean === '') {
            return 0.0;
        }

        $clean = str_replace([',', '$'], '', $clean);
        $clean = str_replace('%', '', $clean);
        $clean = trim($clean);

        if ($clean === '' || $clean === '-') {
            return 0.0;
        }

        if (is_numeric($clean)) {
            return (float) $clean;
        }

        return 0.0;
    }

    public static function parseInt($value): int
    {
        return (int) round(self::parseNumber($value));
    }

    public static function parseDate($value): ?string
    {
        $clean = trim((string) $value);
        if ($clean === '') {
            return null;
        }

        $timestamp = strtotime($clean);
        if ($timestamp === false) {
            return null;
        }

        return date('Y-m-d', $timestamp);
    }
}
