<?php

namespace App\Support;

/**
 * Puts the home page "Treatments" mega menu onto the static treatment pages (resources/treatment-pages-v3/*.html),
 * which are served as raw HTML and so cannot use Blade includes themselves.
 *
 * The trigger goes straight after the "Home" link in the page header nav; the panel goes just before </body>.
 * If a page has no "Home" link in a header nav, it is returned unchanged.
 */
class TreatmentMegaMenu
{
    public static function inject(string $html): string
    {
        $homeLink = '<a href="/">Home</a>';
        $position = strpos($html, $homeLink);
        if ($position === false || str_contains($html, 'data-zmx-trigger')) {
            return $html;
        }

        $trigger = trim(view('partials.treatments-mega', ['part' => 'trigger'])->render());
        $html = substr_replace($html, $homeLink . $trigger, $position, strlen($homeLink));

        $panel = view('partials.treatments-mega', ['part' => 'panel'])->render();
        $close = strripos($html, '</body>');

        return $close === false
            ? $html . $panel
            : substr_replace($html, $panel . "\n", $close, 0);
    }
}
