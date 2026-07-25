<?php
declare(strict_types=1);

namespace AnalyticsLite\Services;

/**
 * CSV streaming with formula-injection protection. Any field starting with
 * = + - @ (or tab/CR) is prefixed with a single quote so spreadsheet apps do
 * not execute it as a formula.
 */
final class Csv
{
    /** @param resource $out */
    public static function row($out, array $fields): void
    {
        $safe = array_map([self::class, 'harden'], $fields);
        fputcsv($out, $safe, ',', '"', '');
    }

    private static function harden(mixed $v): string
    {
        $s = (string) $v;
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $s;
    }

    /** Send CSV download headers. */
    public static function sendHeaders(string $filename): void
    {
        $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?? 'export.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store');
    }
}
