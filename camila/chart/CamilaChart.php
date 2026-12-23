<?php
/* This File is part of Camila PHP Framework
   Copyright (C) 2006-2026 Umberto Bresciani

   Camila PHP Framework is free software; you can redistribute it and/or modify
   it under the terms of the GNU General Public License as published by
   the Free Software Foundation, either version 3 of the License, or
   (at your option) any later version.

   Camila PHP Framework is distributed in the hope that it will be useful,
   but WITHOUT ANY WARRANTY; without even the implied warranty of
   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
   GNU General Public License for more details.

   Credits for the algorithms adapted here:
   - axis scale: GD::Graph (_best_ends, _fit_interval),
     Copyright (c) 1995-1998 Martien Verbruggen and others, same terms as Perl (GPL chosen);
   - text wrapping: GD::Text::Wrap, Copyright (c) 1999 Martien Verbruggen, same terms as Perl (GPL chosen);
   - legend in columns, each as wide as its widest entry: Artichow (Legend), public domain;
   - full circle for a single slice: idea from SVG::Graph (Pie), Copyright Sean Russell. */

/**
 * Pie and bar charts as PNG (GD with FreeType) or SVG.
 *
 * The layout is computed once as a list of primitives, then written by the SVG or the PNG writer.
 * Vertical bars become horizontal when there are many bars or long labels, and the image grows
 * in height as needed, so the final height can differ from the requested one.
 * Beyond maxBars bars (or maxSlices slices) the smallest values are summed into "Altri".
 */
final class CamilaChart
{
    private const PALETTE = ['#4E79A7', '#F28E2B', '#E15759', '#76B7B2', '#59A14F', '#EDC948', '#B07AA1', '#FF9DA7', '#9C755F', '#BAB0AC'];
    private const TEXT = '#333333';
    private const GRID = '#E2E2E2';
    private const AXIS = '#666666';
    private const MARGIN = 12;
    private const MAX_VERTICAL_BARS = 10;

    private string $type;
    /** @var string[] */
    private array $labels = [];
    /** @var float[] */
    private array $values = [];
    private string $title;
    private int $width;
    private int $height;
    private array $colors;
    private string $font;
    private string $fontBold;

    private array $items = [];
    private int $finalHeight = 0;

    /**
     * @param string $type    'pie' or 'bar'
     * @param array  $data    label => value
     * @param array  $options title, width, height, colors ('#RRGGBB'), font, fontBold (TTF paths), maxSlices, maxBars
     */
    public function __construct(string $type, array $data, array $options = [])
    {
        if ($type !== 'pie' && $type !== 'bar') {
            throw new InvalidArgumentException('CamilaChart: unknown type ' . $type);
        }
        $this->type = $type;
        $this->title = $this->clean((string) ($options['title'] ?? ''));
        $this->width = max(200, min(2000, (int) ($options['width'] ?? 0) ?: 500));
        $this->height = max(150, min(2000, (int) ($options['height'] ?? 0) ?: 400));
        $this->colors = !empty($options['colors']) ? array_values($options['colors']) : self::PALETTE;

        $fontDir = dirname(__DIR__, 2) . '/vendor/mpdf/mpdf/ttfonts/';
        $this->font = (string) ($options['font'] ?? $fontDir . 'DejaVuSans.ttf');
        $this->fontBold = (string) ($options['fontBold'] ?? $fontDir . 'DejaVuSans-Bold.ttf');
        if (!is_file($this->font) || !is_file($this->fontBold)) {
            throw new RuntimeException('CamilaChart: font not found: ' . $this->font);
        }

        foreach ($data as $label => $value) {
            $value = is_numeric($value) ? (float) $value : 0.0;
            if ($type === 'pie' && $value <= 0) {
                continue;
            }
            $label = $this->clean((string) $label);
            $this->labels[] = $label === '' ? '(vuoto)' : $label;
            $this->values[] = $value;
        }
        $this->limitItems(max(2, (int) ($type === 'pie' ? $options['maxSlices'] ?? 24 : $options['maxBars'] ?? 30)));
        $this->layout();
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function getHeight(): int
    {
        return $this->finalHeight;
    }

    /* ---------------------------------------------------------------- layout */

    private function layout(): void
    {
        $top = self::MARGIN;
        if ($this->title !== '') {
            foreach ($this->wrap($this->title, $this->width - 2 * self::MARGIN, 16, true, 3) as $line) {
                $top += 20;
                $this->text($this->width / 2, $top - 4, $line, 16, 'middle', true);
            }
            $top += 8;
        }

        if (!$this->values) {
            $this->text($this->width / 2, $this->height / 2, 'Nessun dato', 13, 'middle');
            $this->finalHeight = $this->height;
        } elseif ($this->type === 'pie') {
            $this->layoutPie($top);
        } elseif ($this->fitsVertically()) {
            $this->layoutVerticalBars($top);
        } else {
            $this->layoutHorizontalBars($top);
        }
    }

    private function fitsVertically(): bool
    {
        $n = count($this->values);
        if ($n > self::MAX_VERTICAL_BARS) {
            return false;
        }
        $band = ($this->width - 60) / $n;
        foreach ($this->labels as $label) {
            foreach (preg_split('/\s+/u', $label) as $word) {
                if ($this->textWidth($word, 12) > $band - 6) {
                    return false;
                }
            }
            if (count($this->wrap($label, $band - 6, 12)) > 2) {
                return false;
            }
        }
        return true;
    }

    private function layoutVerticalBars(int $top): void
    {
        [$min, $max, $ticks] = $this->scale();
        $left = self::MARGIN + 8;
        for ($i = 0; $i <= $ticks; $i++) {
            $left = max($left, self::MARGIN + 8 + $this->textWidth($this->number($min + ($max - $min) * $i / $ticks), 11));
        }
        $right = $this->width - self::MARGIN;
        $band = ($right - $left) / count($this->values);

        $wrapped = array_map(fn($l) => $this->wrap($l, $band - 6, 12, false, 2), $this->labels);
        $labelHeight = max(array_map('count', $wrapped)) * 15 + 8;
        $plotTop = $top + 18;
        $bottom = max($this->height - self::MARGIN - $labelHeight, $plotTop + 120);
        $this->finalHeight = (int) ceil($bottom + $labelHeight + self::MARGIN);
        $y = fn(float $v): float => $bottom - ($v - $min) / ($max - $min) * ($bottom - $plotTop);

        for ($i = 0; $i <= $ticks; $i++) {
            $v = $min + ($max - $min) * $i / $ticks;
            $this->items[] = ['line', $left, $y($v), $right, $y($v), self::GRID];
            $this->text($left - 6, $y($v) + 4, $this->number($v), 11, 'end');
        }
        $thickness = min(60, $band * 0.6);
        foreach ($this->values as $i => $v) {
            $center = $left + ($i + 0.5) * $band;
            $this->items[] = ['rect', $center - $thickness / 2, min($y($v), $y(0)), $thickness, abs($y($v) - $y(0)), $this->colors[0]];
            $this->text($center, $v < 0 ? $y($v) + 14 : $y($v) - 5, $this->number($v), 11, 'middle');
            foreach ($wrapped[$i] as $k => $line) {
                $this->text($center, $bottom + 17 + $k * 15, $line, 12, 'middle');
            }
        }
        $this->items[] = ['line', $left, $y(0), $right, $y(0), self::AXIS];
        $this->items[] = ['line', $left, $plotTop, $left, $bottom, self::AXIS];
    }

    private function layoutHorizontalBars(int $top): void
    {
        [$min, $max, $ticks] = $this->scale();

        $labelMax = $this->width * 0.42;
        $wrapped = array_map(fn($l) => $this->wrap($l, $labelMax, 12, false, 3), $this->labels);
        $labelWidth = 0;
        foreach ($wrapped as $lines) {
            foreach ($lines as $line) {
                $labelWidth = max($labelWidth, $this->textWidth($line, 12));
            }
        }
        $valueWidth = max(array_map(fn($v) => $this->textWidth($this->number($v), 11), $this->values)) + 8;

        $left = self::MARGIN + $labelWidth + 8 + ($min < 0 ? $valueWidth : 0);
        $right = $this->width - self::MARGIN - $valueWidth;
        $x = fn(float $v): float => $left + ($v - $min) / ($max - $min) * ($right - $left);

        $rows = array_map(fn($lines) => max(24, count($lines) * 15 + 9), $wrapped);
        $available = $this->height - $top - 30;
        $stretch = min(max(1, $available / array_sum($rows)), 40 / 24);
        $rows = array_map(fn($h) => $h * $stretch, $rows);
        $bottom = $top + array_sum($rows);
        $this->finalHeight = (int) ceil($bottom + 30);

        for ($i = 0; $i <= $ticks; $i++) {
            $v = $min + ($max - $min) * $i / $ticks;
            $this->items[] = ['line', $x($v), $top, $x($v), $bottom, self::GRID];
            $this->text($x($v), $bottom + 17, $this->number($v), 11, 'middle');
        }
        $y = $top;
        foreach ($this->values as $i => $v) {
            $middle = $y + $rows[$i] / 2;
            $thickness = min(24, $rows[$i] * 0.65);
            $this->items[] = ['rect', min($x($v), $x(0)), $middle - $thickness / 2, abs($x($v) - $x(0)), $thickness, $this->colors[0]];
            $this->text($v < 0 ? $x($v) - 5 : $x($v) + 5, $middle + 4, $this->number($v), 11, $v < 0 ? 'end' : 'start');
            $first = $middle + 4 - (count($wrapped[$i]) - 1) * 7.5;
            foreach ($wrapped[$i] as $k => $line) {
                $this->text(self::MARGIN + $labelWidth, $first + $k * 15, $line, 12, 'end');
            }
            $y += $rows[$i];
        }
        $this->items[] = ['line', $x(0), $top, $x(0), $bottom, self::AXIS];
        $this->items[] = ['line', $left, $bottom, $right, $bottom, self::AXIS];
    }

    private function layoutPie(int $top): void
    {
        $total = array_sum($this->values);
        $entries = [];
        $entryMax = $this->width - 2 * self::MARGIN - 18;
        foreach ($this->labels as $i => $label) {
            $percent = '(' . number_format($this->values[$i] / $total * 100, 1, ',', '.') . '%)';
            $entries[] = $this->wrap($label . ' ' . $percent, $entryMax, 12);
        }
        $widths = [];
        foreach ($entries as $lines) {
            $widths[] = 18 + max(array_map(fn($l) => $this->textWidth($l, 12), $lines));
        }

        // As many columns as fit, each as wide as its widest entry (after Artichow).
        $columns = min(4, count($entries));
        do {
            $columnWidths = array_fill(0, $columns, 0);
            foreach ($widths as $i => $w) {
                $columnWidths[$i % $columns] = max($columnWidths[$i % $columns], $w);
            }
            $legendWidth = array_sum($columnWidths) + 16 * ($columns - 1);
        } while ($legendWidth > $this->width - 2 * self::MARGIN && --$columns > 0);
        $columns = max(1, $columns);

        $radius = max(60, min(($this->width - 2 * self::MARGIN) / 2, ($this->height - $top - self::MARGIN) / 2, $this->width * 0.3));
        $cx = $this->width / 2;
        $cy = $top + $radius;

        $angle = -90.0;
        $last = count($this->values) - 1;
        foreach ($this->values as $i => $v) {
            $next = $i === $last ? 270.0 : $angle + $v / $total * 360;
            $this->items[] = ['slice', $cx, $cy, $radius, $angle, $next, $this->color($i)];
            $angle = $next;
        }

        $y = $cy + $radius + 16;
        $startX = ($this->width - $legendWidth) / 2;
        foreach (array_chunk($entries, $columns, true) as $row) {
            $x = $startX;
            $lines = 1;
            $column = 0;
            foreach ($row as $i => $entry) {
                $this->items[] = ['rect', $x, $y + 3, 11, 11, $this->color($i)];
                foreach ($entry as $k => $line) {
                    $this->text($x + 18, $y + 13 + $k * 15, $line, 12, 'start');
                }
                $lines = max($lines, count($entry));
                $x += $columnWidths[$column++] + 16;
            }
            $y += $lines * 15 + 5;
        }
        $this->finalHeight = (int) ceil($y + self::MARGIN);
    }

    /** Keeps the $max - 1 largest values, in their order, and sums the others into "Altri". */
    private function limitItems(int $max): void
    {
        if (count($this->values) <= $max) {
            return;
        }
        $order = array_map('abs', $this->values);
        // An 'Altri' already made by the caller is merged with the rest, not repeated.
        $others = array_search('Altri', $this->labels, true);
        if ($others !== false) {
            unset($order[$others]);
        }
        arsort($order);
        $keep = array_slice(array_keys($order), 0, $max - 1);
        sort($keep);
        $labels = [];
        $values = [];
        foreach ($keep as $i) {
            $labels[] = $this->labels[$i];
            $values[] = $this->values[$i];
        }
        $labels[] = 'Altri';
        $values[] = array_sum($this->values) - array_sum($values);
        $this->labels = $labels;
        $this->values = $values;
    }

    /** The given colors first; further slices get their own hue, so no color is used twice. */
    private function color(int $i): string
    {
        $n = count($this->colors);
        if ($i < $n) {
            return $this->colors[$i];
        }
        // Golden angle: consecutive hues stay far apart whatever their number.
        return $this->hsl(fmod(($i - $n) * 137.508 + 20, 360), 0.5, ($i - $n) % 2 ? 0.38 : 0.62);
    }

    private function hsl(float $h, float $s, float $l): string
    {
        $a = $s * min($l, 1 - $l);
        $channel = function (int $k) use ($h, $l, $a): int {
            $x = fmod($k + $h / 30, 12);
            return (int) round(255 * ($l - $a * max(-1, min($x - 3, 9 - $x, 1))));
        };
        return sprintf('#%02X%02X%02X', $channel(0), $channel(8), $channel(4));
    }

    /* ---------------------------------------------------------------- scale (after GD::Graph) */

    /** @return array{0: float, 1: float, 2: int} lowest tick, highest tick, number of intervals */
    private function scale(): array
    {
        $min = min(0.0, min($this->values));
        $max = max(0.0, max($this->values));
        if ($max == $min) {
            $max = $min + 1;
        }
        $integers = true;
        foreach ($this->values as $v) {
            $integers = $integers && floor($v) == $v;
        }

        $range = $max - $min;
        $magnitude = pow(10, floor(log10($range)));
        $best = null;
        $bestFit = INF;
        foreach ([3, 4, 5, 6] as $n) {
            foreach ([0.2, 0.5, 1, 2, 5, 10] as $factor) {
                $step = $factor * $magnitude;
                if ($step < $range / $n || ($integers && ($step < 1 || floor($step) != $step))) {
                    continue;
                }
                $low = floor($min / $step) * $step;
                $high = $low + $n * $step;
                if ($high < $max) {
                    continue;
                }
                $fit = ($high - $low) / $range;
                if ($fit < $bestFit) {
                    $bestFit = $fit;
                    $best = [$low, $high, $n];
                }
            }
        }
        if ($best !== null) {
            return $best;
        }
        // Very small integer ranges (all values 0, 1 or 2): one interval per unit.
        $low = floor($min);
        $high = max($low + 1, ceil($max));
        return [$low, $high, (int) ($high - $low)];
    }

    private function number(float $v): string
    {
        if (abs($v - round($v)) < 1e-9) {
            return number_format(round($v), 0, ',', '.');
        }
        return rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    }

    /* ---------------------------------------------------------------- text */

    private function clean(string $text): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
        }
        return trim(preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', $text));
    }

    private function textWidth(string $text, int $size, bool $bold = false): float
    {
        $box = imagettfbbox($size * 0.75, 0, $bold ? $this->fontBold : $this->font, $this->gdText($text));
        return $box[2] - $box[0];
    }

    /** imagettftext reads HTML entities such as &#65;: keep a literal ampersand literal. */
    private function gdText(string $text): string
    {
        return str_replace('&', '&#38;', $text);
    }

    /**
     * Greedy word wrap on the measured width (after GD::Text::Wrap). Words wider than the line are
     * cut; with $maxLines the last line ends with an ellipsis.
     *
     * @return string[]
     */
    private function wrap(string $text, float $width, int $size, bool $bold = false, int $maxLines = 0): array
    {
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if ($this->textWidth($candidate, $size, $bold) <= $width) {
                $line = $candidate;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
            }
            while (mb_strlen($word) > 1 && $this->textWidth($word, $size, $bold) > $width) {
                $cut = mb_strlen($word) - 1;
                while ($cut > 1 && $this->textWidth(mb_substr($word, 0, $cut), $size, $bold) > $width) {
                    $cut--;
                }
                $lines[] = mb_substr($word, 0, $cut);
                $word = mb_substr($word, $cut);
            }
            $line = $word;
        }
        $lines[] = $line;

        if ($maxLines > 0 && count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $last = $lines[$maxLines - 1];
            while (mb_strlen($last) > 1 && $this->textWidth($last . '…', $size, $bold) > $width) {
                $last = mb_substr($last, 0, -1);
            }
            $lines[$maxLines - 1] = $last . '…';
        }
        return $lines;
    }

    private function text(float $x, float $y, string $text, int $size, string $anchor, bool $bold = false): void
    {
        $this->items[] = ['text', $x, $y, $text, $size, $anchor, $bold];
    }

    /* ---------------------------------------------------------------- SVG writer */

    public function svg(): string
    {
        $n = fn(float $v): string => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
        $e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $w = $this->width;
        $h = $this->finalHeight;

        $out = '<svg xmlns="http://www.w3.org/2000/svg" width="' . $w . '" height="' . $h . '" viewBox="0 0 ' . $w . ' ' . $h . '">'
            . '<rect x="0" y="0" width="' . $w . '" height="' . $h . '" fill="#FFFFFF"/>';
        foreach ($this->items as $item) {
            switch ($item[0]) {
                case 'rect':
                    [, $x, $y, $rw, $rh, $color] = $item;
                    $out .= '<rect x="' . $n($x) . '" y="' . $n($y) . '" width="' . $n($rw) . '" height="' . $n($rh) . '" fill="' . $e($color) . '"/>';
                    break;
                case 'line':
                    [, $x1, $y1, $x2, $y2, $color] = $item;
                    $out .= '<line x1="' . $n($x1) . '" y1="' . $n($y1) . '" x2="' . $n($x2) . '" y2="' . $n($y2) . '" stroke="' . $e($color) . '" stroke-width="1"/>';
                    break;
                case 'slice':
                    [, $cx, $cy, $r, $from, $to, $color] = $item;
                    if ($to - $from >= 359.999) {
                        // An arc that ends where it starts draws nothing (see SVG::Graph).
                        $out .= '<circle cx="' . $n($cx) . '" cy="' . $n($cy) . '" r="' . $n($r) . '" fill="' . $e($color) . '"/>';
                        break;
                    }
                    $point = fn(float $a): string => $n($cx + $r * cos(deg2rad($a))) . ' ' . $n($cy + $r * sin(deg2rad($a)));
                    $out .= '<path d="M' . $n($cx) . ' ' . $n($cy) . ' L' . $point($from) . ' A' . $n($r) . ' ' . $n($r) . ' 0 '
                        . ($to - $from > 180 ? 1 : 0) . ' 1 ' . $point($to) . ' Z" fill="' . $e($color) . '" stroke="#FFFFFF" stroke-width="1"/>';
                    break;
                case 'text':
                    [, $x, $y, $text, $size, $anchor, $bold] = $item;
                    $out .= '<text x="' . $n($x) . '" y="' . $n($y) . '" font-family="DejaVu Sans, sans-serif" font-size="' . $size . '"'
                        . ($bold ? ' font-weight="bold"' : '') . ' text-anchor="' . $anchor . '" fill="' . self::TEXT . '">' . $e($text) . '</text>';
                    break;
            }
        }
        return $out . '</svg>';
    }

    /* ---------------------------------------------------------------- PNG writer */

    /** Writes the PNG to $filename, or sends it to the browser when $filename is null. */
    public function png(?string $filename = null): void
    {
        $image = imagecreatetruecolor($this->width, $this->finalHeight);
        imagefill($image, 0, 0, $this->gdColor($image, '#FFFFFF'));
        $this->pngPie($image);

        foreach ($this->items as $item) {
            switch ($item[0]) {
                case 'rect':
                    [, $x, $y, $w, $h, $color] = $item;
                    if ($w > 0 && $h > 0) {
                        imagefilledrectangle($image, (int) round($x), (int) round($y),
                            (int) max(round($x), round($x + $w) - 1), (int) max(round($y), round($y + $h) - 1), $this->gdColor($image, $color));
                    }
                    break;
                case 'line':
                    [, $x1, $y1, $x2, $y2, $color] = $item;
                    imageline($image, (int) round($x1), (int) round($y1), (int) round($x2), (int) round($y2), $this->gdColor($image, $color));
                    break;
                case 'text':
                    [, $x, $y, $text, $size, $anchor, $bold] = $item;
                    if ($anchor !== 'start') {
                        $x -= $this->textWidth($text, $size, $bold) / ($anchor === 'middle' ? 2 : 1);
                    }
                    imagettftext($image, $size * 0.75, 0, (int) round($x), (int) round($y), $this->gdColor($image, self::TEXT),
                        $bold ? $this->fontBold : $this->font, $this->gdText($text));
                    break;
            }
        }

        if ($filename === null) {
            if (!headers_sent()) {
                header('Content-Type: image/png');
            }
            $ok = imagepng($image);
        } else {
            $ok = $this->save($image, $filename);
        }
        imagedestroy($image);
        if (!$ok) {
            throw new RuntimeException('CamilaChart: cannot write the PNG');
        }
    }

    /**
     * Writes to a temporary file and renames it, so that another request never reads half an image.
     */
    private function save($image, string $filename): bool
    {
        $temp = $filename . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $ok = @imagepng($image, $temp) && @rename($temp, $filename);
        if (is_file($temp)) {
            @unlink($temp);
        }
        // Windows refuses to replace a file that is being read: the one already there is complete.
        return $ok || (is_file($filename) && filesize($filename) > 0);
    }

    /**
     * GD does not smooth filled arcs: the disc alone is drawn four times larger and scaled down.
     * Text is written afterwards at final size, so it stays sharp.
     */
    private function pngPie($image): void
    {
        $slices = array_values(array_filter($this->items, fn($i) => $i[0] === 'slice'));
        if (!$slices) {
            return;
        }
        [, $cx, $cy, $r] = $slices[0];
        $k = 4;
        $size = (int) ceil(2 * $r) + 4;
        $x0 = (int) floor($cx - $size / 2);
        $y0 = (int) floor($cy - $size / 2);
        $big = imagecreatetruecolor($size * $k, $size * $k);
        $white = $this->gdColor($big, '#FFFFFF');
        imagefill($big, 0, 0, $white);
        $bx = (int) round(($cx - $x0) * $k);
        $by = (int) round(($cy - $y0) * $k);
        $d = (int) round(2 * $r * $k);

        foreach ($slices as [, , , , $from, $to, $color]) {
            // Whole degrees or less would make imagefilledarc draw a full disc.
            $start = (int) round($from + 360);
            $end = (int) round($to + 360);
            if ($end > $start) {
                imagefilledarc($big, $bx, $by, $d, $d, $start, $end, $this->gdColor($big, $color), IMG_ARC_PIE);
            }
        }
        if (count($slices) > 1) {
            imagesetthickness($big, $k);
            foreach ($slices as [, , , , $from]) {
                imageline($big, $bx, $by, (int) round($bx + $d / 2 * cos(deg2rad($from))), (int) round($by + $d / 2 * sin(deg2rad($from))), $white);
            }
        }
        imagecopyresampled($image, $big, $x0, $y0, 0, 0, $size, $size, $size * $k, $size * $k);
        imagedestroy($big);
    }

    private function gdColor($image, string $hex): int
    {
        $hex = ltrim($hex, '#');
        return imagecolorallocate($image, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }
}
