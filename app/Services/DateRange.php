<?php
declare(strict_types=1);

namespace AnalyticsLite\Services;

/**
 * Resolves a dashboard filter preset (or a custom from/to) into concrete
 * dates, plus the immediately-preceding comparison period of equal length.
 */
final class DateRange
{
    public string $from;
    public string $to;
    public string $prevFrom;
    public string $prevTo;
    public string $preset;

    private function __construct() {}

    public const PRESETS = ['today', 'yesterday', 'last7', 'last30', 'this_month', 'last_month', 'custom'];

    public static function resolve(?string $preset, ?string $from = null, ?string $to = null): self
    {
        $r = new self();
        $preset = in_array($preset, self::PRESETS, true) ? $preset : 'last7';
        $today  = new \DateTimeImmutable('today');

        switch ($preset) {
            case 'today':
                $r->from = $r->to = $today->format('Y-m-d');
                break;
            case 'yesterday':
                $y = $today->modify('-1 day');
                $r->from = $r->to = $y->format('Y-m-d');
                break;
            case 'last30':
                $r->from = $today->modify('-29 days')->format('Y-m-d');
                $r->to   = $today->format('Y-m-d');
                break;
            case 'this_month':
                $r->from = $today->modify('first day of this month')->format('Y-m-d');
                $r->to   = $today->format('Y-m-d');
                break;
            case 'last_month':
                $r->from = $today->modify('first day of last month')->format('Y-m-d');
                $r->to   = $today->modify('last day of last month')->format('Y-m-d');
                break;
            case 'custom':
                $r->from = self::valid($from) ? $from : $today->modify('-6 days')->format('Y-m-d');
                $r->to   = self::valid($to) ? $to : $today->format('Y-m-d');
                if ($r->from > $r->to) {
                    [$r->from, $r->to] = [$r->to, $r->from];
                }
                break;
            case 'last7':
            default:
                $preset = 'last7';
                $r->from = $today->modify('-6 days')->format('Y-m-d');
                $r->to   = $today->format('Y-m-d');
                break;
        }

        $r->preset = $preset;

        // Previous period of equal length, ending the day before `from`.
        $f = new \DateTimeImmutable($r->from);
        $t = new \DateTimeImmutable($r->to);
        $days = (int) $f->diff($t)->days + 1;
        $r->prevTo   = $f->modify('-1 day')->format('Y-m-d');
        $r->prevFrom = $f->modify('-' . $days . ' day')->format('Y-m-d');

        return $r;
    }

    public static function valid(?string $d): bool
    {
        if (!is_string($d) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) !== 1) {
            return false;
        }
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
        $errors = \DateTimeImmutable::getLastErrors();
        return $dt instanceof \DateTimeImmutable
            && $dt->format('Y-m-d') === $d
            && ($errors === false || ((int) $errors['warning_count'] === 0 && (int) $errors['error_count'] === 0));
    }

    public function label(): string
    {
        return match ($this->preset) {
            'today' => 'Hoje',
            'yesterday' => 'Ontem',
            'last7' => 'Últimos 7 dias',
            'last30' => 'Últimos 30 dias',
            'this_month' => 'Mês atual',
            'last_month' => 'Mês anterior',
            default => $this->from . ' — ' . $this->to,
        };
    }
}
