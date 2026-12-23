<?php
/*  This File is part of Camila PHP Framework
    Copyright (C) 2006-2026 Umberto Bresciani

    Camila PHP Framework is free software: you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation, either version 3 of the License, or
    (at your option) any later version.

    Camila PHP Framework is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with Camila PHP Framework. If not, see <http://www.gnu.org/licenses/>. */


require_once CAMILA_VENDOR_DIR . 'autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/**
 * Reads .xls and .xlsx files with PhpSpreadsheet. Rows and columns start from 1, sheets from 0.
 * The class keeps the name the import code already used.
 */
class Spreadsheet_Excel_Reader
{
    private $spreadsheet;

    /** @var array<int,array{name:string}> */
    public $boundsheets = array();
    /** @var array<int,string> */
    public $sheets = array();

    public function __construct($file)
    {
        // The content decides the format: an uploaded file may have any name.
        // Styles are read too: they are what tells a date from a number.
        $reader = IOFactory::createReaderForFile($file, array(IOFactory::READER_XLS, IOFactory::READER_XLSX));
        $this->spreadsheet = $reader->load($file);
        foreach ($this->spreadsheet->getSheetNames() as $i => $name) {
            $this->boundsheets[$i]['name'] = $name;
            $this->sheets[$i] = $name;
        }
    }

    /* The cell, or null when the sheet or the cell does not exist. */
    private function cell($row, $col, $sheet)
    {
        if (!isset($this->sheets[$sheet])) {
            return null;
        }
        $worksheet = $this->spreadsheet->getSheet($sheet);
        return $worksheet->cellExists([$col, $row]) ? $worksheet->getCell([$col, $row]) : null;
    }

    /* The value of a cell: the result of a formula, plain text for rich text, the serial number of a date. */
    public function val($row, $col, $sheet = 0)
    {
        $cell = $this->cell($row, $col, $sheet);
        if ($cell === null) {
            return '';
        }
        $value = $cell->getValue();
        if ($cell->isFormula()) {
            $value = $cell->getOldCalculatedValue() ?? $cell->getCalculatedValue();
        }
        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }
        return $value ?? '';
    }

    public function value($row, $col, $sheet = 0)
    {
        return $this->val($row, $col, $sheet);
    }

    /* Like val(), but dates and zero padded numbers (postal codes) as Excel shows them. */
    public function text($row, $col, $sheet = 0)
    {
        $value = $this->val($row, $col, $sheet);
        if (!is_int($value) && !is_float($value)) {
            return $value;
        }
        $cell = $this->cell($row, $col, $sheet);
        $format = (string) $cell->getStyle()->getNumberFormat()->getFormatCode();
        if (Date::isDateTime($cell) || preg_match('/^0{2,}$/', $format)) {
            return NumberFormat::toFormattedString($value, $format);
        }
        return $value;
    }

    public function excelToDateTimeObject($value)
    {
        return Date::excelToDateTimeObject($value);
    }

    public function hyperlink($row, $col, $sheet = 0)
    {
        $cell = $this->cell($row, $col, $sheet);
        return $cell !== null && $cell->hasHyperlink() ? $cell->getHyperlink()->getUrl() : '';
    }

    public function rowcount($sheet = 0)
    {
        return isset($this->sheets[$sheet]) ? $this->spreadsheet->getSheet($sheet)->getHighestRow() : 0;
    }

    /*
     * The type of a column, from the rows below the title: 'date' when every value is a date,
     * 'number' when every value is a whole number, otherwise 'string'.
     */
    public function columnType($col, $sheet = 0)
    {
        $type = '';
        $rows = $this->rowcount($sheet);
        for ($row = 2; $row <= $rows; $row++) {
            $value = $this->val($row, $col, $sheet);
            if ($value === '') {
                continue;
            }
            $found = 'string';
            if (is_int($value) || is_float($value)) {
                if (Date::isDateTime($this->cell($row, $col, $sheet))) {
                    $found = 'date';
                } elseif (floor($value) == $value && $this->text($row, $col, $sheet) === $value) {
                    $found = 'number';
                }
            }
            if ($type !== '' && $type !== $found) {
                return 'string';
            }
            $type = $found;
        }
        return $type === '' ? 'string' : $type;
    }
}
