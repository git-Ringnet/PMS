<?php

namespace App\Services\Reports;

/**
 * Converts TOTAL_REVENUE pie chart SVG fragments or data URIs into PNG binaries
 * for PDF, DOCX, and XLSX exports where SVG rendering is unavailable.
 */
final class TotalRevenuePieRasterizer
{
    public static function rasterizeSvgDataImages(string $html): string
    {
        $html = preg_replace_callback(
            '/data:image\/svg\+xml;base64,([A-Za-z0-9+\/=]+)/i',
            function (array $matches): string {
                $svg = base64_decode($matches[1], true);
                $png = is_string($svg) ? self::renderPieSvgToPng($svg) : null;

                return $png !== null ? 'data:image/png;base64,'.base64_encode($png) : $matches[0];
            },
            $html
        ) ?? $html;

        return preg_replace_callback(
            '/<svg\b[^>]*class="[^"]*total-revenue-pie[^"]*"[^>]*>.*?<\/svg>/is',
            function (array $matches): string {
                $png = self::renderPieSvgToPng($matches[0]);
                if ($png === null) {
                    return $matches[0];
                }

                return '<img class="total-revenue-pie" width="180" height="180" alt="Cơ cấu doanh thu" src="data:image/png;base64,'.base64_encode($png).'">';
            },
            $html
        ) ?? $html;
    }

    public static function pngFromHtmlFragment(string $fragment): ?string
    {
        if (preg_match('/data:image\/svg\+xml;base64,([A-Za-z0-9+\/=]+)/i', $fragment, $matches)) {
            $svg = base64_decode($matches[1], true);

            return is_string($svg) ? self::renderPieSvgToPng($svg) : null;
        }
        if (preg_match('/<svg\b[^>]*class="[^"]*total-revenue-pie[^"]*"[^>]*>.*?<\/svg>/is', $fragment, $matches)) {
            return self::renderPieSvgToPng($matches[0]);
        }
        if (preg_match('/data:image\/png;base64,([A-Za-z0-9+\/=]+)/i', $fragment, $matches)) {
            $png = base64_decode($matches[1], true);

            return is_string($png) ? $png : null;
        }

        return null;
    }

    public static function renderPieSvgToPng(string $svg): ?string
    {
        if (! function_exists('imagecreatetruecolor') || ! str_contains($svg, 'total-revenue-pie')) {
            return null;
        }

        $size = 360;
        $target = 180;
        $cx = 180.0;
        $cy = 180.0;
        $r = 160.0;
        $canvas = imagecreatetruecolor($size, $size);
        if ($canvas === false) {
            return null;
        }
        $thumb = null;
        try {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);

            $allocateHex = static function ($img, string $hex): int {
                $clean = ltrim($hex, '#');
                if (strlen($clean) === 3) {
                    $clean = $clean[0].$clean[0].$clean[1].$clean[1].$clean[2].$clean[2];
                }
                $rgb = strlen($clean) === 6 ? array_map('hexdec', str_split($clean, 2)) : [229, 231, 235];

                return imagecolorallocate($img, (int) $rgb[0], (int) $rgb[1], (int) $rgb[2]);
            };

            $drawn = false;
            if (preg_match_all('/<path\b[^>]*d="M\s*([0-9.eE+-]+)\s+([0-9.eE+-]+)\s+L\s*([0-9.eE+-]+)\s+([0-9.eE+-]+)\s+A\s*[0-9.eE+-]+\s+[0-9.eE+-]+\s+0\s+([01])\s+1\s+([0-9.eE+-]+)\s+([0-9.eE+-]+)\s+Z"[^>]*fill="(#[0-9a-fA-F]{3,6})"/i', $svg, $paths, PREG_SET_ORDER)) {
                foreach ($paths as $path) {
                    $ocx = (float) $path[1];
                    $ocy = (float) $path[2];
                    $a1 = atan2((float) $path[4] - $ocy, (float) $path[3] - $ocx);
                    $a2 = atan2((float) $path[7] - $ocy, (float) $path[6] - $ocx);
                    $largeArc = (int) $path[5];
                    while ($a2 < $a1) {
                        $a2 += 2 * M_PI;
                    }
                    if ($largeArc === 1 && ($a2 - $a1) < M_PI) {
                        $a2 += 2 * M_PI;
                    }
                    $span = max(0.001, $a2 - $a1);
                    $steps = max(4, (int) ceil(rad2deg($span) / 2));
                    $points = [$cx, $cy];
                    for ($i = 0; $i <= $steps; $i++) {
                        $theta = $a1 + ($span * $i / $steps);
                        $points[] = $cx + $r * cos($theta);
                        $points[] = $cy + $r * sin($theta);
                    }
                    imagefilledpolygon($canvas, $points, $allocateHex($canvas, $path[8]));
                    imagepolygon($canvas, $points, $white);
                    $drawn = true;
                }
            } elseif (preg_match('/<circle\b[^>]*fill="(#[0-9a-fA-F]{3,6})"/i', $svg, $circle)) {
                imagefilledellipse($canvas, (int) $cx, (int) $cy, (int) ($r * 2), (int) ($r * 2), $allocateHex($canvas, $circle[1]));
                $drawn = true;
            }

            if (! $drawn) {
                return null;
            }

            $thumb = imagecreatetruecolor($target, $target);
            if ($thumb === false) {
                return null;
            }
            imagecopyresampled($thumb, $canvas, 0, 0, 0, 0, $target, $target, $size, $size);
            ob_start();
            imagepng($thumb);

            return ob_get_clean() ?: null;
        } finally {
            imagedestroy($canvas);
            if ($thumb !== null && $thumb !== false) {
                imagedestroy($thumb);
            }
        }
    }
}
