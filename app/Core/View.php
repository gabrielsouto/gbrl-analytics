<?php
declare(strict_types=1);

namespace AnalyticsLite\Core;

/**
 * Minimal PHP template renderer with a layout wrapper. All dynamic output in
 * templates must go through e() to prevent XSS.
 */
final class View
{
    /** HTML-escape helper (XSS protection for output). */
    public static function e(mixed $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Render a view inside the admin layout. */
    public static function render(string $view, array $data = [], ?string $title = null): void
    {
        $content = self::capture($view, $data);
        $data['__content'] = $content;
        $data['__title']   = $title ?? Config::get('app.name', 'Analytics Lite');
        echo self::capture('partials/layout', $data);
    }

    /** Render a view with no layout (e.g. login page). */
    public static function renderBare(string $view, array $data = []): void
    {
        echo self::capture($view, $data);
    }

    private static function capture(string $view, array $data): string
    {
        $file = ANALYTICS_ROOT . '/app/Views/' . $view . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException('View not found: ' . $view);
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }
}
