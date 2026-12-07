<?php

namespace App\Services\Assistant;

use App\Models\AiKnowledgeEntry;
use App\Models\HelpArticle;

/**
 * Reads ZapMed's own content straight from the code base and database (no HTTP crawl) and returns
 * plain-text documents. KnowledgeIndexer cuts them into pieces and embeds them.
 *
 * Document shape: ['type' => treatment|faq|page|help|admin, 'ref' => string, 'title' => string,
 *                  'url' => ?string (relative), 'text' => string]
 */
class ContentExtractor
{
    public const TYPES = ['treatment', 'faq', 'page', 'help', 'admin'];

    /** Content view name differs from the treatment slug for these. */
    private const VIEW_ALIASES = [
        'anti-aging-treatment' => 'anti-ageing',
        'genital-herpes-101' => 'genital-herpes',
    ];

    /** Category landing pages (v3 html) and the public path they are served on. */
    private const CATEGORY_PAGES = [
        'weight-loss' => ['file' => 'weight-loss.html', 'title' => 'Weight loss'],
        'womens-health' => ['file' => 'womens-health-v2.html', 'title' => 'Women\'s health'],
        'mens-health' => ['file' => 'mens-health.html', 'title' => 'Men\'s health'],
        'sexual-health' => ['file' => 'sexual-health.html', 'title' => 'Sexual health'],
        'hair-loss' => ['file' => 'hair-loss.html', 'title' => 'Hair loss'],
        'skincare' => ['file' => 'skincare.html', 'title' => 'Skincare'],
        'general-health' => ['file' => 'general-health.html', 'title' => 'General health'],
    ];

    /**
     * @param  array<int,string>|null  $only  restrict to some of self::TYPES
     * @return array<int,array{type:string,ref:string,title:string,url:?string,text:string}>
     */
    public function documents(?array $only = null): array
    {
        $only = $only ?: self::TYPES;
        $docs = [];

        if (in_array('treatment', $only, true) || in_array('faq', $only, true) || in_array('page', $only, true)) {
            foreach ($this->treatmentDocuments() as $doc) {
                if (in_array($doc['type'], $only, true)) {
                    $docs[] = $doc;
                }
            }
        }

        if (in_array('faq', $only, true)) {
            $general = $this->siteFaqDocument();
            if ($general) {
                $docs[] = $general;
            }
        }

        if (in_array('page', $only, true)) {
            foreach ($this->categoryPageDocuments() as $doc) {
                $docs[] = $doc;
            }
        }

        if (in_array('help', $only, true)) {
            foreach ($this->helpDocuments() as $doc) {
                $docs[] = $doc;
            }
        }

        if (in_array('admin', $only, true)) {
            foreach ($this->adminDocuments() as $doc) {
                $docs[] = $doc;
            }
        }

        return $docs;
    }

    /** @return array<int,array<string,mixed>> */
    private function treatmentDocuments(): array
    {
        $docs = [];
        $dir = resource_path('views/treatments/content');

        foreach ((array) config('treatments', []) as $categorySlug => $category) {
            foreach (($category['treatments'] ?? []) as $slug => $treatment) {
                $name = (string) ($treatment['name'] ?? $slug);
                $url = '/'.$slug;

                $lines = ["{$name} ({$category['name']})"];
                foreach (['tagline', 'description'] as $key) {
                    if (! empty($treatment[$key])) {
                        $lines[] = trim(strip_tags((string) $treatment[$key]));
                    }
                }
                $price = $this->priceLine($treatment);
                if ($price) {
                    $lines[] = $price;
                }
                if (! empty($treatment['duration'])) {
                    $lines[] = 'Consultation length: '.$treatment['duration'];
                }

                $base = $this->contentBase($dir, $slug);
                if ($base) {
                    $intro = $this->readView("{$dir}/{$base}-intro.blade.php");
                    if ($intro !== '') {
                        $lines[] = $intro;
                    }
                    $main = $this->readView("{$dir}/{$base}.blade.php");
                    if ($main !== '') {
                        $lines[] = $main;
                    }
                }

                $docs[] = [
                    'type' => 'treatment', 'ref' => $slug, 'title' => $name, 'url' => $url,
                    'text' => implode("\n", array_filter($lines)),
                ];

                if ($base) {
                    $faq = $this->readView("{$dir}/{$base}-faq.blade.php");
                    if ($faq !== '') {
                        $docs[] = [
                            'type' => 'faq', 'ref' => $slug, 'title' => "{$name} - frequently asked questions",
                            'url' => $url, 'text' => $faq,
                        ];
                    }
                }
            }
        }

        return $docs;
    }

    private function contentBase(string $dir, string $slug): ?string
    {
        $candidates = array_unique(array_filter([
            $slug,
            preg_replace('/-treatment$/', '', $slug),
            $slug.'-treatment',
            self::VIEW_ALIASES[$slug] ?? null,
        ]));

        foreach ($candidates as $candidate) {
            if (is_file("{$dir}/{$candidate}.blade.php") || is_file("{$dir}/{$candidate}-faq.blade.php")) {
                return $candidate;
            }
        }

        return null;
    }

    /** @param array<string,mixed> $treatment */
    private function priceLine(array $treatment): ?string
    {
        $parts = [];
        if (! empty($treatment['price'])) {
            $parts[] = 'Price: '.$treatment['price'];
        }
        if (! empty($treatment['price_once_off'])) {
            $parts[] = 'Once-off: '.$treatment['price_once_off'];
        }
        if (! empty($treatment['price_monthly'])) {
            $parts[] = 'Monthly: '.$treatment['price_monthly'];
        }

        return $parts ? implode('. ', $parts) : null;
    }

    private function siteFaqDocument(): ?array
    {
        $path = resource_path('views/faq.blade.php');
        $text = is_file($path) ? $this->readView($path) : '';

        return $text === '' ? null : [
            'type' => 'faq', 'ref' => 'site', 'title' => 'Zapmed frequently asked questions',
            'url' => '/faq', 'text' => $text,
        ];
    }

    /** @return array<int,array<string,mixed>> */
    private function categoryPageDocuments(): array
    {
        $docs = [];
        $lineCounts = [];

        foreach (self::CATEGORY_PAGES as $slug => $page) {
            $path = resource_path('treatment-pages-v3/'.$page['file']);
            if (! is_file($path)) {
                continue;
            }
            $lines = $this->lines($this->htmlToText((string) file_get_contents($path), true));
            foreach (array_unique($lines) as $line) {
                $lineCounts[$line] = ($lineCounts[$line] ?? 0) + 1;
            }
            $docs[$slug] = $lines;
        }

        $out = [];
        foreach ($docs as $slug => $lines) {
            // Menus and footers repeat on several pages. Keep only lines unique to this page.
            $lines = array_values(array_filter($lines, fn ($l) => ($lineCounts[$l] ?? 0) < 3));
            $text = implode("\n", $lines);
            if (trim($text) === '') {
                continue;
            }
            $out[] = [
                'type' => 'page', 'ref' => $slug, 'title' => self::CATEGORY_PAGES[$slug]['title'].' care page',
                'url' => '/'.$slug, 'text' => $text,
            ];
        }

        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function helpDocuments(): array
    {
        $out = [];
        try {
            foreach (HelpArticle::published()->public()->get() as $article) {
                $text = $this->htmlToText((string) $article->body);
                if (trim($text) === '') {
                    continue;
                }
                $out[] = [
                    'type' => 'help', 'ref' => $article->slug, 'title' => (string) $article->title,
                    'url' => route('help.show', $article->slug, false), 'text' => $text,
                ];
            }
        } catch (\Throwable) {
            // Table missing (fresh install) - nothing to index.
        }

        return $out;
    }

    /** @return array<int,array<string,mixed>> */
    private function adminDocuments(): array
    {
        $out = [];
        try {
            foreach (AiKnowledgeEntry::active()->get() as $entry) {
                $out[] = $this->entryDocument($entry);
            }
        } catch (\Throwable) {
        }

        return $out;
    }

    /** @return array<string,mixed> */
    public function entryDocument(AiKnowledgeEntry $entry): array
    {
        return [
            'type' => 'admin', 'ref' => 'entry:'.$entry->id, 'title' => $entry->title,
            'url' => $entry->link_url ?: null,
            'text' => $entry->title."\n".$entry->content,
        ];
    }

    private function readView(string $path): string
    {
        if (! is_file($path)) {
            return '';
        }

        return $this->htmlToText((string) file_get_contents($path));
    }

    /** @return array<int,string> */
    private function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", $text)), fn ($l) => $l !== ''));
    }

    /**
     * Blade/HTML to readable lines. Block-level tags become line breaks so question and answer stay in order.
     */
    public function htmlToText(string $html, bool $dropChrome = false): string
    {
        $html = preg_replace('/\{\{--.*?--\}\}/s', ' ', $html) ?? $html;
        $html = preg_replace('/@php.*?@endphp/s', ' ', $html) ?? $html;
        $html = preg_replace('/\{!!.*?!!\}|\{\{.*?\}\}/s', ' ', $html) ?? $html;
        $html = preg_replace('/^\s*@\w+(\([^\n]*\))?\s*$/m', ' ', $html) ?? $html;
        $html = preg_replace('#<(script|style|svg|noscript|template)\b.*?</\1>#is', ' ', $html) ?? $html;

        if ($dropChrome) {
            $html = preg_replace('#<(nav|header|footer|form|dialog)\b.*?</\1>#is', ' ', $html) ?? $html;
        }

        $html = preg_replace('#<(br|/p|/div|/li|/h[1-6]|/button|/summary|/details|/section|/article|/tr)\b[^>]*>#i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\xC2\xA0", ' ', $text);

        $lines = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim(preg_replace('/\s+/u', ' ', $line) ?? $line);
            if ($line !== '' && mb_strlen($line) > 1) {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Cut text into pieces of roughly $words words, breaking only at line boundaries.
     *
     * @return array<int,string>
     */
    public function chunk(string $text, int $words): array
    {
        $chunks = [];
        $current = [];
        $count = 0;

        foreach ($this->lines($text) as $line) {
            $lineWords = str_word_count($line, 0, 'ÀÁÂÃÄÅàáâãäåÉÈÊËéèêëÍÌÎÏíìîïÓÒÔÕÖóòôõöÚÙÛÜúùûü0123456789') ?: 1;
            if ($count + $lineWords > $words && $current !== []) {
                $chunks[] = implode("\n", $current);
                $current = [];
                $count = 0;
            }
            $current[] = $line;
            $count += $lineWords;
        }

        if ($current !== []) {
            $chunks[] = implode("\n", $current);
        }

        return $chunks;
    }
}
