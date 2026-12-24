<?php
/**
 * Camila PHP Framework
 *
 * Text and tables to PDF for the export of the lists, on top of tc-lib-pdf
 * (LGPL-3.0-or-later). The cells are drawn one by one: laying out thousands of
 * rows as HTML (CamilaPdf) takes too much time and memory.
 *
 * @license GPL-3.0-or-later
 */

defined('K_PATH_FONTS') || define('K_PATH_FONTS', dirname(__DIR__) . '/fonts/');

/**
 * A piece of text is array(text, style, underline): style is '', 'B', 'I' or 'BI'.
 * A cell is a list of pieces, one below the other.
 */
class CamilaPdfList
{
    private const MARGIN = 10;      // mm
    private const FONT_SIZE = 8;    // pt
    private const LINE = 3.6;       // mm
    private const PAD = 1;          // mm, inside a cell

    private \Com\Tecnick\Pdf\Tcpdf $pdf;
    private string $format;
    private string $orientation;
    private float $width;
    private float $bottom;
    private float $y = self::MARGIN;
    private string $out = '';
    private ?string $style = null;
    private array $widths = [];

    public function __construct(string $format = 'a4', bool $landscape = false)
    {
        $this->format = strtolower($format) === 'a3' ? 'A3' : 'A4';
        $this->orientation = $landscape ? 'L' : 'P';
        [$short, $long] = $this->format === 'A3' ? [297, 420] : [210, 297];
        $this->width = ($landscape ? $long : $short) - 2 * self::MARGIN;
        $this->bottom = ($landscape ? $short : $long) - self::MARGIN;

        $this->pdf = new \Com\Tecnick\Pdf\Tcpdf('mm', true, true);
        $this->newPage();
    }

    public function paragraph(array $piece): void
    {
        foreach ($this->wrap($piece, $this->width) as $line) {
            if ($this->y + self::LINE > $this->bottom) {
                $this->newPage();
            }
            $this->write($line, self::MARGIN, $this->y);
            $this->y += self::LINE;
        }
    }

    /**
     * @param string[] $header Titles of the columns, repeated on every page.
     * @param array    $rows   Rows of cells, numbered like the titles.
     */
    public function table(array $header, array $rows, bool $equalColumns = false): void
    {
        $columns = array_keys($header);
        foreach ($rows as $row) {
            $columns = array_merge($columns, array_diff(array_keys($row), $columns));
        }
        if (!$columns) {
            return;
        }
        sort($columns);
        $titles = [];
        foreach ($columns as $c) {
            $titles[$c] = [[$header[$c] ?? '', 'B', false]];
        }
        $widths = $equalColumns
            ? array_fill_keys($columns, $this->width / count($columns))
            : $this->columnWidths($titles, $rows);

        $this->row($titles, $widths, null);
        foreach ($rows as $row) {
            $this->row($row, $widths, $titles);
        }
        $this->y += self::LINE;
    }

    /** @return string The PDF document. */
    public function render(): string
    {
        $this->pdf->page->addContent($this->out);
        $this->out = '';

        return $this->pdf->getOutPDFString();
    }

    private function newPage(): void
    {
        if ($this->out !== '') {
            $this->pdf->page->addContent($this->out);
            $this->out = '';
        }
        $this->pdf->addPage(['format' => $this->format, 'orientation' => $this->orientation]);
        $this->y = self::MARGIN;
        $this->style = null;
    }

    /** Selects a style of the font, writing it in the page when it changes. */
    private function font(string $style): void
    {
        if ($style !== $this->style) {
            $font = $this->pdf->font->insert($this->pdf->pon, 'dejavusans', $style, self::FONT_SIZE);
            $this->out .= $font['out'];
            $this->style = $style;
        }
    }

    private function write(array $line, float $x, float $y): void
    {
        [$text, $style, $underline] = $line;
        if ($text !== '') {
            $this->font($style);
            $this->out .= $this->pdf->getTextLine($text, $x, $y + 2.8, underline: $underline);
        }
    }

    private function textWidth(string $text, string $style): float
    {
        $width = 0;
        foreach (mb_str_split($text) as $char) {
            if (!isset($this->widths[$style][$char])) {
                $this->font($style);
                $points = $this->pdf->font->getOrdArrDims([mb_ord($char)])['totwidth'];
                $this->widths[$style][$char] = $points * 25.4 / 72;
            }
            $width += $this->widths[$style][$char];
        }

        return $width;
    }

    /** The lines a piece of text takes in the given width. */
    private function wrap(array $piece, float $width): array
    {
        [$text, $style, $underline] = $piece;
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $paragraph) {
            $line = '';
            foreach (preg_split('/[ \t]+/', $paragraph, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                $longer = $line === '' ? $word : "$line $word";
                if ($this->textWidth($longer, $style) <= $width) {
                    $line = $longer;
                    continue;
                }
                if ($line !== '') {
                    $lines[] = [$line, $style, $underline];
                }
                // a word longer than the line is cut
                $line = '';
                foreach (mb_str_split($word) as $char) {
                    if ($line !== '' && $this->textWidth($line . $char, $style) > $width) {
                        $lines[] = [$line, $style, $underline];
                        $line = '';
                    }
                    $line .= $char;
                }
            }
            $lines[] = [$line, $style, $underline];
        }

        return $lines;
    }

    /**
     * Columns as wide as their content. When the page is too narrow, each keeps
     * room for its longest word and shares the rest as its content asks.
     */
    private function columnWidths(array $titles, array $rows): array
    {
        $full = $word = array_fill_keys(array_keys($titles), 2 * self::PAD + 2);
        foreach (array_merge([$titles], $rows) as $row) {
            foreach ($row as $c => $cell) {
                foreach ($cell as [$text, $style]) {
                    foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
                        // a little over, so that rounding does not wrap it
                        $full[$c] = max($full[$c], $this->textWidth($line, $style) + 2 * self::PAD + 0.1);
                        foreach (preg_split('/[ \t]+/', $line) as $part) {
                            $word[$c] = max($word[$c], $this->textWidth($part, $style) + 2 * self::PAD + 0.1);
                        }
                    }
                }
            }
        }
        if (array_sum($full) <= $this->width) {
            return $full;
        }
        // one very long word (an address, a code) must not squeeze all the others
        $word = array_map(fn($w) => min($w, $this->width / 4), $word);
        $rest = $this->width - array_sum($word);
        if ($rest <= 0) {
            return array_map(fn($w) => $w * $this->width / array_sum($word), $word);
        }
        $wanted = [];
        foreach ($full as $c => $w) {
            $wanted[$c] = max(0, $w - $word[$c]);
        }
        $total = array_sum($wanted) ?: 1;
        foreach ($word as $c => $w) {
            $word[$c] = $w + $rest * $wanted[$c] / $total;
        }

        return $word;
    }

    private function row(array $row, array $widths, ?array $titles): void
    {
        $cells = [];
        $count = 1;
        foreach ($widths as $c => $width) {
            $lines = [];
            foreach ($row[$c] ?? [] as $piece) {
                $lines = array_merge($lines, $this->wrap($piece, $width - 2 * self::PAD));
            }
            $cells[$c] = $lines;
            $count = max($count, count($lines));
        }

        // a row moves to the next page as a whole, unless it is taller than a page
        $room = fn() => (int) floor(($this->bottom - $this->y - 2 * self::PAD) / self::LINE);
        $newPage = function () use ($titles, $widths) {
            $this->newPage();
            if ($titles !== null) {
                $this->row($titles, $widths, null);
            }
        };
        if ($count > $room() && $this->y > self::MARGIN) {
            $newPage();
        }
        for ($from = 0; $from < $count; $from += $take) {
            if ($from > 0) {
                $newPage();
            }
            $take = max(1, min($count - $from, $room()));
            $height = $take * self::LINE + 2 * self::PAD;
            $x = self::MARGIN;
            foreach ($widths as $c => $width) {
                $this->out .= $this->pdf->graph->getRect($x, $this->y, $width, $height, 'S');
                foreach (array_slice($cells[$c], $from, $take) as $i => $line) {
                    $this->write($line, $x + self::PAD, $this->y + self::PAD + $i * self::LINE);
                }
                $x += $width;
            }
            $this->y += $height;
        }
    }
}
