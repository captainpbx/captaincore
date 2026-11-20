<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Report\Pdf;

/**
 * Reusable multi-page report PDF: branded header, confidential footer, body blocks.
 * Pure PHP (Helvetica). JPEG/PNG logos via GD when available.
 *
 * Other modules: new ReportPdfDocument($brand, $title)->meta(...)->heading(...)->table(...)->render().
 */
final class ReportPdfDocument
{
    private const PAGE_W = 612.0;
    private const PAGE_H = 792.0;
    private const MARGIN_X = 42.0;
    private const MARGIN_TOP = 72.0;
    private const MARGIN_BOTTOM = 54.0;
    private const HEADER_H = 52.0;
    private const FOOTER_H = 36.0;

    /** @var list<array<string, mixed>> */
    private array $blocks = [];

    private ?string $logoJpeg = null;
    private int $logoW = 0;
    private int $logoH = 0;

    public function __construct(
        private readonly ReportPdfBrand $brand,
        private readonly string $documentTitle,
    ) {
        $this->loadLogo($brand->logoPath);
    }

    /**
     * @param list<array{0: string, 1: string}|array{label: string, value: string}> $pairs
     */
    public function meta(array $pairs): self
    {
        $rows = [];
        foreach ($pairs as $pair) {
            if (isset($pair['label'], $pair['value'])) {
                $rows[] = [(string) $pair['label'], (string) $pair['value']];
            } elseif (isset($pair[0], $pair[1])) {
                $rows[] = [(string) $pair[0], (string) $pair[1]];
            }
        }
        $this->blocks[] = ['type' => 'meta', 'rows' => $rows];

        return $this;
    }

    public function heading(string $text): self
    {
        $this->blocks[] = ['type' => 'heading', 'text' => trim($text)];

        return $this;
    }

    public function subheading(string $text): self
    {
        $this->blocks[] = ['type' => 'subheading', 'text' => trim($text)];

        return $this;
    }

    public function paragraph(string $text): self
    {
        $this->blocks[] = ['type' => 'paragraph', 'text' => trim($text)];

        return $this;
    }

    /**
     * @param list<array{label: string, value: string, hint?: string}> $items
     */
    public function kpiGrid(array $items, int $columns = 4): self
    {
        $this->blocks[] = [
            'type' => 'kpi',
            'items' => array_values($items),
            'columns' => max(2, min(4, $columns)),
        ];

        return $this;
    }

    /**
     * Horizontal bar chart (one series).
     *
     * @param list<array{label: string, value: float|int, color?: string}> $bars
     */
    public function barChart(string $title, array $bars, ?string $valueSuffix = null): self
    {
        $this->blocks[] = [
            'type' => 'bars',
            'title' => $title,
            'bars' => array_values($bars),
            'suffix' => $valueSuffix,
        ];

        return $this;
    }

    /**
     * Stacked vertical volume chart (answered / abandoned / overflow).
     *
     * @param list<array{label: string, answered: int, abandoned: int, overflow: int}> $points
     */
    public function stackedVolumeChart(string $title, array $points): self
    {
        $this->blocks[] = [
            'type' => 'volume',
            'title' => $title,
            'points' => array_values($points),
        ];

        return $this;
    }

    /**
     * Donut-style result mix as a labeled horizontal stacked bar + legend.
     *
     * @param list<array{label: string, value: int, color?: string}> $parts
     */
    public function mixChart(string $title, array $parts): self
    {
        $this->blocks[] = [
            'type' => 'mix',
            'title' => $title,
            'parts' => array_values($parts),
        ];

        return $this;
    }

    /**
     * @param list<string> $headers
     * @param list<list<string>> $rows
     * @param list<float>|null $widths relative weights
     */
    public function table(array $headers, array $rows, ?array $widths = null): self
    {
        $this->blocks[] = [
            'type' => 'table',
            'headers' => array_values($headers),
            'rows' => array_values($rows),
            'widths' => $widths,
        ];

        return $this;
    }

    public function spacer(float $points = 10.0): self
    {
        $this->blocks[] = ['type' => 'spacer', 'h' => max(2.0, $points)];

        return $this;
    }

    public function render(): string
    {
        $contentW = self::PAGE_W - (2 * self::MARGIN_X);
        $yTop = self::PAGE_H - self::MARGIN_TOP;
        $yBottom = self::MARGIN_BOTTOM;
        $pages = [];
        $ops = [];
        $y = $yTop;

        $flush = static function () use (&$pages, &$ops): void {
            $pages[] = implode("\n", $ops);
            $ops = [];
        };

        $ensure = function (float $need) use (&$y, &$ops, $flush, $yTop, $yBottom): void {
            if ($y - $need < $yBottom) {
                $flush();
                $y = $yTop;
            }
        };

        foreach ($this->blocks as $block) {
            $type = (string) ($block['type'] ?? '');
            match ($type) {
                'spacer' => (function () use ($block, &$y, $ensure): void {
                    $h = (float) $block['h'];
                    $ensure($h);
                    $y -= $h;
                })(),
                'heading' => (function () use ($block, &$y, &$ops, $ensure): void {
                    $ensure(28);
                    $y -= 6;
                    $ops[] = $this->text($this->MARGIN_X(), $y, 13, (string) $block['text'], true);
                    $y -= 4;
                    $ops[] = $this->rule($this->MARGIN_X(), $y, self::PAGE_W - (2 * self::MARGIN_X), 0.72, 0.76, 0.8);
                    $y -= 14;
                })(),
                'subheading' => (function () use ($block, &$y, &$ops, $ensure): void {
                    $ensure(20);
                    $ops[] = $this->text($this->MARGIN_X(), $y, 11, (string) $block['text'], true);
                    $y -= 16;
                })(),
                'paragraph' => (function () use ($block, &$y, &$ops, $ensure, $contentW): void {
                    foreach ($this->wrap((string) $block['text'], $contentW, 9) as $line) {
                        $ensure(12);
                        $ops[] = $this->text($this->MARGIN_X(), $y, 9, $line, false, 0.25, 0.28, 0.32);
                        $y -= 12;
                    }
                    $y -= 4;
                })(),
                'meta' => (function () use ($block, &$y, &$ops, $ensure, $contentW): void {
                    $ensure(18);
                    $ops[] = $this->fillRect($this->MARGIN_X(), $y - (count($block['rows']) * 14) - 8, $contentW, count($block['rows']) * 14 + 12, 0.96, 0.97, 0.98);
                    $y -= 6;
                    foreach ($block['rows'] as $row) {
                        $ensure(14);
                        $ops[] = $this->text($this->MARGIN_X() + 8, $y, 9, (string) $row[0] . ':', true, 0.35, 0.4, 0.45);
                        $ops[] = $this->text($this->MARGIN_X() + 110, $y, 9, (string) $row[1], false);
                        $y -= 14;
                    }
                    $y -= 10;
                })(),
                'kpi' => (function () use ($block, &$y, &$ops, $ensure, $contentW): void {
                    $cols = (int) $block['columns'];
                    $items = $block['items'];
                    $cellW = $contentW / $cols;
                    $cellH = 42.0;
                    $i = 0;
                    foreach ($items as $item) {
                        if ($i % $cols === 0) {
                            $ensure($cellH + 6);
                            if ($i > 0) {
                                $y -= 6;
                            }
                        }
                        $col = $i % $cols;
                        $x = $this->MARGIN_X() + ($col * $cellW);
                        $ops[] = $this->strokeRect($x + 2, $y - $cellH + 8, $cellW - 6, $cellH - 4, 0.85, 0.88, 0.92);
                        $ops[] = $this->text($x + 8, $y - 4, 8, (string) ($item['label'] ?? ''), false, 0.4, 0.45, 0.5);
                        $ops[] = $this->text($x + 8, $y - 20, 12, (string) ($item['value'] ?? ''), true);
                        if (!empty($item['hint'])) {
                            $ops[] = $this->text($x + 8, $y - 32, 7, (string) $item['hint'], false, 0.45, 0.5, 0.55);
                        }
                        if ($col === $cols - 1) {
                            $y -= $cellH;
                        }
                        ++$i;
                    }
                    if ($i > 0 && ($i % $cols) !== 0) {
                        $y -= $cellH;
                    }
                    $y -= 8;
                })(),
                'bars' => (function () use ($block, &$y, &$ops, $ensure, $contentW): void {
                    $bars = $block['bars'];
                    if ($bars === []) {
                        return;
                    }
                    $title = (string) $block['title'];
                    $suffix = $block['suffix'];
                    $ensure(22);
                    $ops[] = $this->text($this->MARGIN_X(), $y, 10, $title, true);
                    $y -= 16;
                    $max = 1.0;
                    foreach ($bars as $b) {
                        $max = max($max, (float) ($b['value'] ?? 0));
                    }
                    $labelW = 90.0;
                    $valueW = 48.0;
                    $barW = $contentW - $labelW - $valueW - 8;
                    foreach (array_slice($bars, 0, 24) as $b) {
                        $ensure(16);
                        $label = $this->clip((string) ($b['label'] ?? ''), 18);
                        $val = (float) ($b['value'] ?? 0);
                        $rgb = $this->parseColor((string) ($b['color'] ?? '#2f6fed'));
                        $ops[] = $this->text($this->MARGIN_X(), $y, 8, $label, false, 0.3, 0.34, 0.4);
                        $w = $barW * ($val / $max);
                        $ops[] = $this->fillRect($this->MARGIN_X() + $labelW, $y - 2, max(1.0, $w), 8, $rgb[0], $rgb[1], $rgb[2]);
                        $disp = is_string($suffix) ? ((string) (int) round($val)) . $suffix : (string) (int) round($val);
                        $ops[] = $this->text($this->MARGIN_X() + $labelW + $barW + 6, $y, 8, $disp, false, 0.3, 0.34, 0.4);
                        $y -= 14;
                    }
                    $y -= 8;
                })(),
                'volume' => (function () use ($block, &$y, &$ops, $ensure, $contentW): void {
                    $points = $block['points'];
                    if ($points === []) {
                        return;
                    }
                    // Cap chart density for readability.
                    if (count($points) > 48) {
                        $step = (int) ceil(count($points) / 48);
                        $slim = [];
                        foreach ($points as $i => $p) {
                            if ($i % $step === 0) {
                                $slim[] = $p;
                            }
                        }
                        $points = $slim;
                    }
                    $ensure(150);
                    $ops[] = $this->text($this->MARGIN_X(), $y, 10, (string) $block['title'], true);
                    $y -= 14;
                    $chartH = 110.0;
                    $chartY = $y - $chartH;
                    $max = 1;
                    foreach ($points as $p) {
                        $max = max($max, (int) ($p['answered'] ?? 0) + (int) ($p['abandoned'] ?? 0) + (int) ($p['overflow'] ?? 0));
                    }
                    $n = max(1, count($points));
                    $slot = $contentW / $n;
                    $barW = max(2.0, min(14.0, $slot * 0.7));
                    foreach ($points as $i => $p) {
                        $a = (int) ($p['answered'] ?? 0);
                        $b = (int) ($p['abandoned'] ?? 0);
                        $c = (int) ($p['overflow'] ?? 0);
                        $total = $a + $b + $c;
                        $h = $total > 0 ? ($chartH * ($total / $max)) : 0.0;
                        $x = $this->MARGIN_X() + ($i * $slot) + (($slot - $barW) / 2);
                        $base = $chartY;
                        if ($c > 0 && $total > 0) {
                            $hc = $h * ($c / $total);
                            $ops[] = $this->fillRect($x, $base, $barW, $hc, 0.71, 0.33, 0.04);
                            $base += $hc;
                        }
                        if ($b > 0 && $total > 0) {
                            $hb = $h * ($b / $total);
                            $ops[] = $this->fillRect($x, $base, $barW, $hb, 0.76, 0.25, 0.05);
                            $base += $hb;
                        }
                        if ($a > 0 && $total > 0) {
                            $ha = $h * ($a / $total);
                            $ops[] = $this->fillRect($x, $base, $barW, $ha, 0.07, 0.5, 0.36);
                        }
                    }
                    $ops[] = $this->rule($this->MARGIN_X(), $chartY, $contentW, 0.75, 0.78, 0.82);
                    // Legend
                    $legY = $chartY - 14;
                    $ops[] = $this->fillRect($this->MARGIN_X(), $legY, 8, 8, 0.07, 0.5, 0.36);
                    $ops[] = $this->text($this->MARGIN_X() + 12, $legY + 1, 8, 'Answered', false);
                    $ops[] = $this->fillRect($this->MARGIN_X() + 70, $legY, 8, 8, 0.76, 0.25, 0.05);
                    $ops[] = $this->text($this->MARGIN_X() + 82, $legY + 1, 8, 'Abandoned', false);
                    $ops[] = $this->fillRect($this->MARGIN_X() + 150, $legY, 8, 8, 0.71, 0.33, 0.04);
                    $ops[] = $this->text($this->MARGIN_X() + 162, $legY + 1, 8, 'Left waiting', false);
                    $y = $legY - 16;
                })(),
                'mix' => (function () use ($block, &$y, &$ops, $ensure, $contentW): void {
                    $parts = $block['parts'];
                    if ($parts === []) {
                        return;
                    }
                    $ensure(56);
                    $ops[] = $this->text($this->MARGIN_X(), $y, 10, (string) $block['title'], true);
                    $y -= 14;
                    $total = 0;
                    foreach ($parts as $p) {
                        $total += max(0, (int) ($p['value'] ?? 0));
                    }
                    $total = max(1, $total);
                    $x = $this->MARGIN_X();
                    $barH = 16.0;
                    foreach ($parts as $p) {
                        $v = max(0, (int) ($p['value'] ?? 0));
                        $w = $contentW * ($v / $total);
                        $rgb = $this->parseColor((string) ($p['color'] ?? '#64748b'));
                        if ($w > 0.5) {
                            $ops[] = $this->fillRect($x, $y - $barH + 4, $w, $barH, $rgb[0], $rgb[1], $rgb[2]);
                        }
                        $x += $w;
                    }
                    $y -= 22;
                    $lx = $this->MARGIN_X();
                    foreach ($parts as $p) {
                        $rgb = $this->parseColor((string) ($p['color'] ?? '#64748b'));
                        $ops[] = $this->fillRect($lx, $y, 8, 8, $rgb[0], $rgb[1], $rgb[2]);
                        $label = sprintf('%s (%d)', (string) ($p['label'] ?? ''), (int) ($p['value'] ?? 0));
                        $ops[] = $this->text($lx + 12, $y + 1, 8, $label, false);
                        $lx += 8 + 6 + $this->textWidth($label, 8) + 16;
                        if ($lx > $this->MARGIN_X() + $contentW - 80) {
                            $lx = $this->MARGIN_X();
                            $y -= 12;
                            $ensure(12);
                        }
                    }
                    $y -= 18;
                })(),
                'table' => (function () use ($block, &$y, &$ops, $ensure, $contentW, $flush, $yTop): void {
                    $headers = $block['headers'];
                    $rows = $block['rows'];
                    $cols = count($headers);
                    if ($cols === 0) {
                        return;
                    }
                    $weights = $block['widths'];
                    if (!is_array($weights) || count($weights) !== $cols) {
                        $weights = array_fill(0, $cols, 1.0);
                    }
                    $sumW = array_sum($weights) ?: 1.0;
                    $colW = [];
                    foreach ($weights as $w) {
                        $colW[] = $contentW * ((float) $w / $sumW);
                    }
                    $rowH = 14.0;
                    $drawHeader = function () use (&$y, &$ops, $headers, $colW, $ensure, $rowH): void {
                        $ensure($rowH + 4);
                        $ops[] = $this->fillRect($this->MARGIN_X(), $y - $rowH + 4, array_sum($colW), $rowH, 0.93, 0.95, 0.97);
                        $x = $this->MARGIN_X();
                        foreach ($headers as $i => $h) {
                            $ops[] = $this->text($x + 3, $y - 2, 8, $this->clip((string) $h, (int) max(4, $colW[$i] / 5)), true, 0.2, 0.25, 0.3);
                            $x += $colW[$i];
                        }
                        $y -= $rowH;
                    };
                    $drawHeader();
                    foreach ($rows as $ri => $row) {
                        if ($y - $rowH < self::MARGIN_BOTTOM) {
                            $flush();
                            $y = $yTop;
                            $drawHeader();
                        }
                        if ($ri % 2 === 1) {
                            $ops[] = $this->fillRect($this->MARGIN_X(), $y - $rowH + 4, array_sum($colW), $rowH, 0.98, 0.98, 0.99);
                        }
                        $x = $this->MARGIN_X();
                        for ($i = 0; $i < $cols; ++$i) {
                            $cell = (string) ($row[$i] ?? '');
                            $ops[] = $this->text($x + 3, $y - 2, 8, $this->clip($cell, (int) max(4, $colW[$i] / 5)), false);
                            $x += $colW[$i];
                        }
                        $y -= $rowH;
                    }
                    $y -= 10;
                })(),
                default => null,
            };
        }

        if ($ops !== []) {
            $flush();
        }
        if ($pages === []) {
            $pages[] = '';
        }

        return $this->assemble($pages);
    }

    private function MARGIN_X(): float
    {
        return self::MARGIN_X;
    }

    private function loadLogo(?string $path): void
    {
        $candidates = [];
        if ($path !== null && trim($path) !== '') {
            $candidates[] = trim($path);
        }
        // Always try appliance defaults if custom path missing/unreadable.
        $candidates[] = 'brand/logo-lockup.png';
        $candidates[] = 'brand/logo-mark.png';
        $candidates[] = '/brand/logo-lockup.png';

        foreach ($candidates as $try) {
            $bytes = $this->readLogoBytes($try);
            if ($bytes === null) {
                continue;
            }
            $jpeg = $this->toJpeg($bytes);
            if ($jpeg === null) {
                continue;
            }
            $info = @getimagesizefromstring($jpeg);
            if (!is_array($info) || ($info[0] ?? 0) < 1 || ($info[1] ?? 0) < 1) {
                continue;
            }
            $this->logoJpeg = $jpeg;
            $this->logoW = (int) $info[0];
            $this->logoH = (int) $info[1];

            return;
        }
    }

    private function readLogoBytes(string $path): ?string
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }
        // Settings often stores a web path like /brand/logo-lockup.png - map to public files.
        $rel = $path;
        if (str_starts_with($rel, '/brand/')) {
            $rel = ltrim($rel, '/');
        } elseif (str_starts_with($rel, '/')) {
            // Absolute filesystem path - try as-is first.
            $rel = $path;
        }

        $candidates = [];
        if (str_starts_with($path, '/') && !str_starts_with($path, '/brand/')) {
            $candidates[] = $path;
        }
        $webRel = ltrim(str_starts_with($path, '/brand/') ? $path : (str_starts_with($path, 'brand/') ? $path : $rel), '/');
        if (!str_starts_with($webRel, '/') && $webRel !== '') {
            $candidates[] = captain_repo_root() . '/frontend/public/' . $webRel;
            $candidates[] = '/usr/src/captaincore/frontend/public/' . $webRel;
            $candidates[] = '/opt/captainpbx/frontend/dist/' . $webRel;
            $candidates[] = '/opt/captainpbx/frontend/public/' . $webRel;
            $candidates[] = '/var/lib/captainpbx/' . $webRel;
            $candidates[] = $webRel;
        }
        if (is_string($path) && str_starts_with($path, '/') && is_file($path)) {
            array_unshift($candidates, $path);
        }

        $seen = [];
        foreach ($candidates as $file) {
            if (isset($seen[$file])) {
                continue;
            }
            $seen[$file] = true;
            if (is_file($file) && is_readable($file)) {
                $raw = @file_get_contents($file);
                if (is_string($raw) && $raw !== '') {
                    return $raw;
                }
            }
        }

        return null;
    }

    private function toJpeg(string $bytes): ?string
    {
        if (str_starts_with($bytes, "\xff\xd8")) {
            return $bytes;
        }
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return null;
        }
        $im = @imagecreatefromstring($bytes);
        if ($im === false) {
            return null;
        }
        if (function_exists('imagepalettetotruecolor')) {
            @imagepalettetotruecolor($im);
        }
        // Flatten transparency onto white so JPEG does not turn alpha into black.
        $w = imagesx($im);
        $h = imagesy($im);
        $canvas = imagecreatetruecolor($w, $h);
        if ($canvas === false) {
            imagedestroy($im);

            return null;
        }
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $w, $h, $white);
        imagealphablending($canvas, true);
        imagecopy($canvas, $im, 0, 0, 0, 0, $w, $h);
        imagedestroy($im);
        $im = $canvas;

        $maxW = 360;
        if ($w > $maxW && function_exists('imagescale')) {
            $scaled = @imagescale($im, $maxW);
            if ($scaled !== false) {
                imagedestroy($im);
                $im = $scaled;
            }
        }
        ob_start();
        $ok = @imagejpeg($im, null, 82);
        imagedestroy($im);
        $out = ob_get_clean();
        if (!$ok || !is_string($out) || $out === '') {
            return null;
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function wrap(string $text, float $width, float $fontSize): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        if ($text === '') {
            return [];
        }
        $maxChars = max(20, (int) floor($width / ($fontSize * 0.5)));
        $words = explode(' ', $text);
        $lines = [];
        $cur = '';
        foreach ($words as $w) {
            $try = $cur === '' ? $w : $cur . ' ' . $w;
            if (strlen($try) > $maxChars && $cur !== '') {
                $lines[] = $cur;
                $cur = $w;
            } else {
                $cur = $try;
            }
        }
        if ($cur !== '') {
            $lines[] = $cur;
        }

        return $lines;
    }

    private function clip(string $text, int $maxChars): string
    {
        $text = trim($text);
        if (strlen($text) <= $maxChars) {
            return $text;
        }

        return substr($text, 0, max(1, $maxChars - 3)) . '...';
    }

    private function textWidth(string $text, float $size): float
    {
        return strlen($text) * $size * 0.5;
    }

    /**
     * @return array{0: float, 1: float, 2: float}
     */
    private function parseColor(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (!preg_match('/^[0-9a-fA-F]{6}$/', $hex)) {
            return [0.18, 0.43, 0.93];
        }

        return [
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255,
        ];
    }

    private function text(float $x, float $y, float $size, string $text, bool $bold = false, float $r = 0.12, float $g = 0.14, float $b = 0.18): string
    {
        $font = $bold ? '/F2' : '/F1';
        $safe = $this->pdfEscape($text);

        return sprintf("%.3F %.3F %.3F rg BT %s %.2F Tf 1 0 0 1 %.2F %.2F Tm (%s) Tj ET", $r, $g, $b, $font, $size, $x, $y, $safe);
    }

    private function fillRect(float $x, float $y, float $w, float $h, float $r, float $g, float $b): string
    {
        return sprintf("%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f", $r, $g, $b, $x, $y, $w, $h);
    }

    private function strokeRect(float $x, float $y, float $w, float $h, float $r, float $g, float $b): string
    {
        return sprintf("%.3F %.3F %.3F RG 0.6 w %.2F %.2F %.2F %.2F re S", $r, $g, $b, $x, $y, $w, $h);
    }

    private function rule(float $x, float $y, float $w, float $r, float $g, float $b): string
    {
        return sprintf("%.3F %.3F %.3F RG 0.8 w %.2F %.2F m %.2F %.2F l S", $r, $g, $b, $x, $y, $x + $w, $y);
    }

    private function pdfEscape(string $text): string
    {
        $text = $this->toWinAnsi($text);

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }

    /**
     * Helvetica is WinAnsi - map common Unicode to ASCII so viewers do not show ???.
     */
    private function toWinAnsi(string $text): string
    {
        $map = [
            "\u{2014}" => '-', // em dash
            "\u{2013}" => '-', // en dash
            "\u{2212}" => '-', // minus
            "\u{00A0}" => ' ', // nbsp
            "\u{2022}" => '-', // bullet
            "\u{00B7}" => '-', // middle dot
            "\u{2026}" => '...',
            "\u{00D7}" => 'x',
            "\u{00A9}" => '(c)',
            "\u{00AE}" => '(R)',
            "\u{2122}" => '(TM)',
            "\u{2018}" => "'",
            "\u{2019}" => "'",
            "\u{201C}" => '"',
            "\u{201D}" => '"',
            "\u{2192}" => '->',
            "\u{00F7}" => '/',
        ];
        $text = strtr($text, $map);
        // Drop anything else outside printable ASCII.
        $text = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;

        return $text;
    }

    /**
     * @param list<string> $bodyPages body content streams (without header/footer)
     */
    private function assemble(array $bodyPages): string
    {
        $pageCount = count($bodyPages);
        $generated = $this->brand->generatedAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s') . ' UTC';
        $name = $this->brand->productName;
        $title = $this->documentTitle;
        $conf = $this->brand->confidentialLine;

        $fullPages = [];
        foreach ($bodyPages as $i => $body) {
            $pageNo = $i + 1;
            $header = $this->drawHeader($name, $title);
            $footer = $this->drawFooter($conf, $name, $generated, $pageNo, $pageCount);
            $fullPages[] = $header . "\n" . $body . "\n" . $footer;
        }

        $objects = [];
        $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[] = 'placeholder-pages';
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

        $imgId = 0;
        if ($this->logoJpeg !== null) {
            $imgId = count($objects) + 1;
            $objects[] = '<< /Type /XObject /Subtype /Image /Width ' . $this->logoW . ' /Height ' . $this->logoH
                . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen($this->logoJpeg)
                . " >>\nstream\n" . $this->logoJpeg . "\nendstream";
        }

        $contentIds = [];
        foreach ($fullPages as $stream) {
            $contentIds[] = count($objects) + 1;
            $objects[] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream";
        }

        $pageIds = [];
        foreach ($contentIds as $cid) {
            $pageIds[] = count($objects) + 1;
            $resources = '<< /Font << /F1 3 0 R /F2 4 0 R >>';
            if ($imgId > 0) {
                $resources .= ' /XObject << /Im1 ' . $imgId . ' 0 R >>';
            }
            $resources .= ' >>';
            $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents ' . $cid . ' 0 R /Resources ' . $resources . ' >>';
        }

        $kids = implode(' ', array_map(static fn (int $id): string => $id . ' 0 R', $pageIds));
        $objects[1] = '<< /Type /Pages /Kids [ ' . $kids . ' ] /Count ' . $pageCount . ' >>';

        $out = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $i => $obj) {
            $offsets[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n" . $obj . "\nendobj\n";
        }
        $xref = strlen($out);
        $out .= 'xref' . "\n0 " . (count($objects) + 1) . "\n";
        $out .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); ++$i) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $out .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        return $out;
    }

    private function drawHeader(string $brand, string $title): string
    {
        $ops = [];
        $top = self::PAGE_H - 28;
        $logoDrawn = false;
        if ($this->logoJpeg !== null && $this->logoW > 0) {
            $drawH = 28.0;
            $drawW = $drawH * ($this->logoW / max(1, $this->logoH));
            $drawW = min(120.0, $drawW);
            $drawH = $drawW * ($this->logoH / max(1, $this->logoW));
            $ops[] = sprintf('q %.2F 0 0 %.2F %.2F %.2F cm /Im1 Do Q', $drawW, $drawH, self::MARGIN_X, $top - $drawH + 8);
            $ops[] = $this->text(self::MARGIN_X + $drawW + 10, $top, 14, $brand, true);
            $logoDrawn = true;
        }
        if (!$logoDrawn) {
            $ops[] = $this->text(self::MARGIN_X, $top, 14, $brand, true);
        }
        $ops[] = $this->text(self::MARGIN_X, $top - 16, 9, $title, false, 0.35, 0.4, 0.45);
        $ops[] = $this->rule(self::MARGIN_X, self::PAGE_H - self::HEADER_H + 4, self::PAGE_W - (2 * self::MARGIN_X), 0.82, 0.85, 0.88);

        return implode("\n", $ops);
    }

    private function drawFooter(string $confidential, string $brand, string $generated, int $page, int $pages): string
    {
        $ops = [];
        $y = 28.0;
        $ops[] = $this->rule(self::MARGIN_X, self::FOOTER_H, self::PAGE_W - (2 * self::MARGIN_X), 0.82, 0.85, 0.88);
        $ops[] = $this->text(self::MARGIN_X, $y, 7, $confidential, false, 0.4, 0.45, 0.5);
        $ops[] = $this->text(self::MARGIN_X, $y - 10, 7, '(c) ' . $brand, false, 0.4, 0.45, 0.5);
        $right = sprintf('%s  |  Page %d of %d', $generated, $page, $pages);
        $ops[] = $this->text(self::PAGE_W - self::MARGIN_X - $this->textWidth($right, 7), $y - 10, 7, $right, false, 0.4, 0.45, 0.5);

        return implode("\n", $ops);
    }
}
