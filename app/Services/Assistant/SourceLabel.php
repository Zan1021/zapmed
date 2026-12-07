<?php

namespace App\Services\Assistant;

/**
 * Turns the page a question was asked on into a clear label, e.g. "AI Assistant - Men's health".
 * Used on leads so the CRM always shows where an enquiry came from.
 */
class SourceLabel
{
    public static function forPage(?string $pageUrl): string
    {
        $path = '/'.trim((string) (parse_url((string) $pageUrl, PHP_URL_PATH) ?: ''), '/');

        if ($path === '/') {
            return 'AI Assistant - Home page';
        }

        $slug = trim($path, '/');
        foreach ((array) config('treatments', []) as $categorySlug => $category) {
            if ($slug === $categorySlug) {
                return 'AI Assistant - '.($category['name'] ?? $slug);
            }
            foreach (($category['treatments'] ?? []) as $treatmentSlug => $treatment) {
                if ($slug === $treatmentSlug) {
                    return 'AI Assistant - '.($treatment['name'] ?? $slug).' page';
                }
            }
        }

        $words = ucfirst(str_replace(['-', '_', '/'], ' ', $slug));

        return 'AI Assistant - '.mb_substr($words, 0, 60);
    }

    /** Just the path (no domain, no query) so we never store tracking parameters. */
    public static function path(?string $pageUrl): ?string
    {
        if (! $pageUrl) {
            return null;
        }
        $path = parse_url($pageUrl, PHP_URL_PATH);

        return $path ? mb_substr($path, 0, 200) : '/';
    }
}
