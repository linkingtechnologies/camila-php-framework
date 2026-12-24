<?php

/* This File is part of Camila PHP Framework
   Copyright (C) 2006-2026 Umberto Bresciani

   Camila PHP Framework is free software; you can redistribute it and/or modify
   it under the terms of the GNU General Public License as published by
   the Free Software Foundation; either version 2 of the License, or
   (at your option) any later version.

   Camila PHP Framework is distributed in the hope that it will be useful,
   but WITHOUT ANY WARRANTY; without even the implied warranty of
   MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
   GNU General Public License for more details.

   You should have received a copy of the GNU General Public License
   along with Camila PHP Framework; if not, write to the Free Software
   Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA */

use \ForceUTF8\Encoding;

require_once(CAMILA_DIR . 'pdf/CamilaPdfList.php');


  class CAMILA_PDF_deck extends CHAW_deck {

      var $pdf;
      var $textpending = array('', '', false);

      function create_page() {

          $this->pdf = new CamilaPdfList((string) ($_REQUEST['camila_page_dim'] ?? 'a4'),
              ($_REQUEST['camila_page_orient'] ?? '') == 'o');

          $this->pdf_elements($this->element);
          $this->pdf_flush();
          $pdf = $this->pdf->render();

          header('Content-Type: application/pdf');
          header('Content-Disposition: inline; filename="' . $this->camila_export_safe_filename() . '.pdf"');
          header('Content-Length: ' . strlen($pdf));
          echo $pdf;
      }

      // the content of the page, or of a form of the page
      function pdf_elements($elements) {
          foreach ($elements as $element) {
              switch ($element->get_elementtype()) {
                  case HAW_FORM: {
                      $this->pdf_elements($element->element);
                      break;
                  }

                  case HAW_INPUT:
                  case HAW_TEXTAREA: {
                      $this->pdf_text($element->label . ' ' . html_entity_decode((string) $element->value), $element->br);
                      break;
                  }

                  case HAW_SELECT: {
                      foreach ($element->options as $value) {
                          if ($value['value'] == $element->value)
                              $this->pdf_text(html_entity_decode($value['label']), 1);
                      }
                      break;
                  }

                  case HAW_CHECKBOX: {
                      if ($element->is_checked())
                          $this->pdf_text(html_entity_decode($element->label), max(1, $element->br));
                      break;
                  }

                  case HAW_PLAINTEXT: {
                      list($text, $style, $underline) = $this->pdf_piece($element);
                      if ($this->textpending[0] === '')
                          $this->textpending = array('', $style, $underline);
                      $this->pdf_text($text, $element->br);
                      break;
                  }

                  case HAW_LINK: {
                      $this->pdf_text($element->label, $element->br);
                      break;
                  }

                  case HAW_TABLE: {
                      $this->pdf_table($element);
                      break;
                  }
              }
          }
      }

      // text outside tables is kept until something ends the line
      function pdf_text($text, $br) {
          $this->textpending[0] .= Encoding::toUTF8((string) $text) . str_repeat("\n", max(0, $br - 1));
          if ($br > 0)
              $this->pdf_flush();
      }

      function pdf_flush() {
          if ($this->textpending[0] !== '')
              $this->pdf->paragraph($this->textpending);
          $this->textpending = array('', '', false);
      }

      // a text or a link of the page, as the list writes it
      function pdf_piece($element) {
          if ($element->get_elementtype() == HAW_LINK)
              return array(Encoding::toUTF8((string) $element->label), '', false);

          $style = ($element->attrib & HAW_TEXTFORMAT_BOLD ? 'B' : '')
              . ($element->attrib & HAW_TEXTFORMAT_ITALIC ? 'I' : '');

          return array(Encoding::toUTF8((string) $element->text), $style,
              (bool) ($element->attrib & HAW_TEXTFORMAT_UNDERLINE));
      }

      function pdf_table($table) {
          $this->pdf_flush();

          // the first row holds the titles of the columns
          $header = array();
          $rows = array();
          for ($a = 0; $a < $table->number_of_rows; $a++) {
              $row = $table->row[$a];
              $cells = array();
              for ($b = 0; $b < $row->number_of_columns; $b++) {
                  $column = $row->column[$b];
                  foreach (is_array($column) ? $column : array($column) as $value) {
                      if (is_object($value) && ($value->get_elementtype() == HAW_PLAINTEXT || $value->get_elementtype() == HAW_LINK))
                          $cells[$b][] = $this->pdf_piece($value);
                  }
              }
              if ($a == 0) {
                  foreach ($cells as $b => $cell)
                      $header[$b] = $cell[0][0];
              } else
                  $rows[] = $cells;
          }

          $this->pdf->table($header, $rows, (bool) $table->camila_equal_columns);
      }

  }
?>
