<?php
Class xml2pdf_tag_roundedbox {

    public function __construct($tagProperties) {
        $pdf = Pdf::singleton();

        $x = $tagProperties['LEFT'] ?? null;
        $y = $tagProperties['TOP'] ?? null;
        $w = $tagProperties['WIDTH'] ?? null;
        $h = $tagProperties['HEIGHT'] ?? null;
        $r = $tagProperties['RADIUS'] ?? null;
        $style = $tagProperties['STYLE'] ?? null;
        $angle = $tagProperties['ANGLE'] ?? null;

        $lineColor = $tagProperties['LINECOLOR'] ?? null;
        if ($lineColor != '') {
            $drawColor = Xml2Pdf::convertColor($lineColor);
            $pdf->SetDrawColor($drawColor['r'], $drawColor['g'], $drawColor['b']);

        }

        $lineWidth = $tagProperties['LINEWIDTH'] ?? null;
        if ($lineWidth != '') {
            $current = $pdf->LineWidth;
            $pdf->SetLineWidth((float) $lineWidth);
        }

        $pdf->RoundedRect($x, $y, $w, $h, $r, $angle, $style);

        if ($lineWidth != '') {
            $pdf->SetLineWidth($current);
        }

    }


    public function close() {
    }

}
?>
