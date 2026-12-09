<?php

namespace Zapmed\SparCore\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Renders a QR code as an inline SVG, entirely on our own server so the member's
 * link is never sent to a third-party QR service. Pure PHP (no GD needed).
 */
class SparQrCode
{
    public function available(): bool
    {
        return class_exists(Writer::class);
    }

    /**
     * @param  int  $size  Pixel size of the square SVG viewBox.
     * @return string An <svg> element, safe to print unescaped (generated, not user HTML).
     */
    public function svg(string $content, int $size = 320): string
    {
        if (! $this->available()) {
            throw new \RuntimeException('QR code library (bacon/bacon-qr-code) is not installed.');
        }

        $renderer = new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd());
        $svg = (new Writer($renderer))->writeString($content);

        // Strip the XML prolog so the markup can sit inside an HTML page.
        return trim(preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg));
    }
}
