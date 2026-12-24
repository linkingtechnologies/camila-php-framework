<?php

/* This File is part of Camila PHP Framework
   Copyright (C) 2006-2022 Umberto Bresciani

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



  class form_textarea extends form_field
  {
      var $maxlength;

      function __construct(&$form, $field, $title, $required = false, $rows=30, $cols=80, $maxlength = null, $validation = '')
      {
          parent::__construct($form, $field, $title, $required, $validation);
          $this->cols = $cols;
          $this->rows = $rows;
          $this->maxlength = $maxlength;
          $form->add($this);
      }

      // Shows under a text area how many characters are left, and lets no more be typed.
      // A longer text already saved stays whole: the number goes below zero.
      static function addCounter($id, $maxLength)
      {
          global $_CAMILA;
          $code = '<script>function camila_textarea_counter(id, max, before, after) {'
              . ' var area = document.getElementById(id);'
              . ' var left = document.createElement("span");'
              . ' left.className = "TextCounter-Counter";'
              . ' left.style.display = "block";'
              . ' area.parentNode.insertBefore(left, area.nextSibling);'
              . ' area.maxLength = max;'
              . ' function show() { left.textContent = before + (max - area.value.length) + after; }'
              . ' area.addEventListener("input", show);'
              . ' show();'
              . ' }</script>';
          $_CAMILA['page']->camila_add_js($code, 'textcounter');
          $arguments = array($id, (int) $maxLength, camila_get_translation('camila.form.presmscharleft') . ' ',
              camila_get_translation('camila.form.postsmscharleft'));
          $arguments = implode(', ', array_map(function ($value) {
              return json_encode($value, JSON_HEX_TAG);
          }, $arguments));
          $_CAMILA['page']->camila_add_js("<script> camila_addDOMLoadEvent ( function(){ camila_textarea_counter($arguments); } );</script>");
      }

      function draw(&$form)
      {
          parent::draw($form);

          if ($this->updatable) {

              if ($this->maxlength > 0) {
                  self::addCounter($this->key, $this->maxlength);
              }

              $myTextarea = new CHAW_textarea($this->key, $this->value, $this->title . $this->labelseparator, $this->rows, $this->cols);
			  //$myTextarea->set_css_class($this->css_class);
              $form->add_textarea($myTextarea);
          } else {
              $myText = new CHAW_text($this->title.$this->labelseparator.' '.$this->value);
              $form->add_text($myText);	
          }
      }

      function process()
      {
          if (isset($_REQUEST[$this->key])) {
              $this->value = $_REQUEST[$this->key];
          }

      }

      function validate()
      {
          if (!$this->updatable || strpos(strtolower($this->validation), 'ignore') !== false)
              return true;

          parent::validate();

          if ($this->value != '' and $this->maxlength > 0)
              $this->form->validator->length($this->field, '<=', $this->maxlength);
      }

  }
?>
