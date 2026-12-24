<?php
/**
 * Camila PHP Framework
 *
 * HTML to PDF for the reports, on top of tc-lib-pdf (LGPL-3.0-or-later).
 *
 * @license GPL-3.0-or-later
 */

defined('K_PATH_FONTS') || define('K_PATH_FONTS', dirname(__DIR__) . '/fonts/');

/**
 * A4 portrait document made of one block of HTML, with an optional header (HTML)
 * and footer (page number on the left, some lines of text on the right) on every
 * page.
 *
 * The HTML may differ from what tc-lib-pdf understands in these ways:
 * - an <img> may name a local file;
 * - an image wider than the page is narrowed to it;
 * - border="1" on a table draws the borders of its cells;
 * - <pagebreak /> starts a new page.
 */
class CamilaPdf
{
    /** Width between the margins of the page, in mm and in CSS pixels. */
    private const WIDTH_MM = 180;
    private const WIDTH_PX = 680;

    private const CSS = '<style>
        table.cb th, table.cb td { border: 0.2mm solid #000000; }
        table { font-size: 9pt; }
    </style>';

    private string $headerHtml = '';

    /** @var string[] */
    private array $footerLines = [];

    private string $title = 'PDF';

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function setHeaderHtml(?string $html): void
    {
        $this->headerHtml = (string) $html;
    }

    /** @param string[] $lines */
    public function setFooter(array $lines): void
    {
        $this->footerLines = $lines;
    }

    /** @return string The PDF document. */
    public function render(string $html): string
    {
        $pdf = new \Com\Tecnick\Pdf\Tcpdf();
        $pdf->setTitle($this->title);
        $font = $pdf->font->insert($pdf->pon, 'dejavusans', '', 10);

        $top = $this->headerHtml !== '' ? 35 : 15;
        $pdf->addPage(['margin' => ['PL' => 15, 'PR' => 15, 'CT' => $top, 'CB' => 18]]);
        $pdf->page->addContent($font['out']);
        $pdf->addHTMLCell(self::CSS . $this->prepare($html), 15, $top, self::WIDTH_MM);

        // Header and footer go on the pages the content has made.
        $header = $this->headerHtml !== '' ? self::CSS . $this->prepare($this->headerHtml) : '';
        $pages = count($pdf->page->getPages());
        for ($page = 0; $page < $pages && ($header !== '' || $this->footerLines); $page++) {
            $pdf->page->setCurrentPage($page);
            $out = $font['out'];
            if ($header !== '') {
                $out .= $pdf->getHTMLCell($header, 15, 8, self::WIDTH_MM);
            }
            if ($this->footerLines) {
                $out .= $pdf->getHTMLCell($this->footerHtml($page + 1), 15, 282, self::WIDTH_MM);
            }
            $pdf->page->addContent($pdf->graph->getStartTransform() . $out . $pdf->graph->getStopTransform(), $page);
        }

        return $pdf->getOutPDFString();
    }

    private function footerHtml(int $page): string
    {
        $lines = implode('<br />', array_map('htmlspecialchars', $this->footerLines));

        return '<table style="font-size: 7pt; font-style: italic;"><tr>'
            . '<td width="10%">' . $page . '</td>'
            . '<td width="90%" align="right">' . $lines . '</td></tr></table>';
    }

    private function prepare(string $html): string
    {
        $html = preg_replace('~<pagebreak\s*/?>~i', '<br pagebreak="true" />', $html);
        $html = preg_replace_callback('~<table\b[^>]*>~i', [$this, 'prepareTable'], $html);

        return preg_replace_callback('~<img\b[^>]*>~i', [$this, 'prepareImage'], $html);
    }

    /** border="1" becomes a class: as an attribute it loses the outer borders. */
    private function prepareTable(array $match): string
    {
        $tag = preg_replace('~\sborder\s*=\s*(["\'])[1-9]\d*\1~i', '', $match[0], -1, $count);

        return $count ? substr_replace($tag, ' class="cb"', 6, 0) : $tag;
    }

    private function prepareImage(array $match): string
    {
        if (!preg_match('~\ssrc\s*=\s*(["\'])(.*?)\1~i', $match[0], $src)) {
            return $match[0];
        }
        $path = html_entity_decode($src[2], ENT_QUOTES);
        $info = str_starts_with($path, 'data:') || !is_file($path) ? false : @getimagesize($path);
        if (!$info) {
            return $match[0];
        }

        // The width asked for, by attribute or style, else the one of the file.
        $width = preg_match('~\swidth\s*=\s*["\'](\d+)(?:px)?["\']~i', $match[0], $m)
            || preg_match('~[\s"\';]width\s*:\s*(\d+)px~i', $match[0], $m) ? (int) $m[1] : $info[0];
        $width = min($width, self::WIDTH_PX);
        $height = max(1, (int) round($width * $info[1] / $info[0]));

        return '<img src="data:' . $info['mime'] . ';base64,' . base64_encode((string) file_get_contents($path))
            . '" width="' . $width . '" height="' . $height . '" />';
    }
}
