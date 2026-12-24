# Fonts

DejaVu Sans, see `DejaVuinfo.txt` for the licence.

- `DejaVuSans.ttf`, `DejaVuSans-Bold.ttf` draw the charts (CamilaChart).
- `dejavusans*.json`, `.z`, `.ctg.z` are the same font and its italics, prepared for
  the PDF of the reports (CamilaPdf, on tc-lib-pdf).

To prepare a font again, or another one:

    php vendor/tecnickcom/tc-lib-pdf-font/util/convert.php --outpath=/absolute/path/camila/fonts/ \
        --type=TrueTypeUnicode --flags=32 --encoding_id=1 --fonts=/absolute/path/Font.ttf
