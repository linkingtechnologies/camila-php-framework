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


class CAMILA_JS_deck extends CHAW_deck
{
	function create_page()
	{
		$i = 0;
		$content='';
		while (isset($this->element[$i]))
		{
			$page_element = $this->element[$i];
			switch ($page_element->get_elementtype())
			{
				case HAW_PLAINTEXT:
				{
					$text=$this->element[$i];
					$content.=!isUTF8(stripslashes($text->text)) ? mb_convert_encoding((string) (stripslashes($text->text)), 'UTF-8', 'ISO-8859-1') : stripslashes($text->text);
				  break;
				}
				case HAW_LINK:
				{
					$link = $this->element[$i];

				  break;
				}
			case HAW_TABLE:
			{
					$table = $this->element[$i];

					echo mb_convert_encoding("var camila_table = new Array();\n", 'UTF-8', 'ISO-8859-1');

					for ($a = 0; $a < $table->number_of_rows; $a++)
					{
						$row = $table->row[$a];

						echo mb_convert_encoding("var camila_row", 'UTF-8', 'ISO-8859-1');
						echo !isUTF8($a) ? mb_convert_encoding((string) $a, 'UTF-8', 'ISO-8859-1') : $a;
						echo mb_convert_encoding(" = new Array();\n", 'UTF-8', 'ISO-8859-1');

						for ($b = 0; $b < $row->number_of_columns; $b++)
						{
						  $column = $row->column[$b];

						  if (is_object($column) && $column->get_elementtype()==HAW_PLAINTEXT) {
							   echo mb_convert_encoding("camila_row", 'UTF-8', 'ISO-8859-1');
							   echo !isUTF8($a) ? mb_convert_encoding((string) $a, 'UTF-8', 'ISO-8859-1') : $a;
							   echo mb_convert_encoding("[", 'UTF-8', 'ISO-8859-1');
							   echo !isUTF8($b) ? mb_convert_encoding((string) $b, 'UTF-8', 'ISO-8859-1') : $b;
							   echo mb_convert_encoding("] = '", 'UTF-8', 'ISO-8859-1');
							   echo !isUTF8(addslashes($column->text)) ? mb_convert_encoding((string) (addslashes($column->text)), 'UTF-8', 'ISO-8859-1') : addslashes($column->text);
							   echo mb_convert_encoding("';\n", 'UTF-8', 'ISO-8859-1');
							}

							if (is_object($column) && $column->get_elementtype()==HAW_LINK) {
							   echo mb_convert_encoding("camila_row", 'UTF-8', 'ISO-8859-1');
							   echo !isUTF8($a) ? mb_convert_encoding((string) $a, 'UTF-8', 'ISO-8859-1') : $a;
							   echo mb_convert_encoding("[", 'UTF-8', 'ISO-8859-1');
							   echo !isUTF8($b) ? mb_convert_encoding((string) $b, 'UTF-8', 'ISO-8859-1') : $b;
							   echo mb_convert_encoding("] = '", 'UTF-8', 'ISO-8859-1');
							   echo !isUTF8(addslashes($column->label)) ? mb_convert_encoding((string) (addslashes($column->label)), 'UTF-8', 'ISO-8859-1') : addslashes($column->label);
							   echo mb_convert_encoding("';\n", 'UTF-8', 'ISO-8859-1');          
							}
						}
						echo mb_convert_encoding("camila_table[", 'UTF-8', 'ISO-8859-1');
						echo !isUTF8($a) ? mb_convert_encoding((string) $a, 'UTF-8', 'ISO-8859-1') : $a;
						echo mb_convert_encoding("] = camila_row", 'UTF-8', 'ISO-8859-1');
						echo !isUTF8($a) ? mb_convert_encoding((string) $a, 'UTF-8', 'ISO-8859-1') : $a;
						echo mb_convert_encoding(";\n", 'UTF-8', 'ISO-8859-1');
					}

				  break;
			}
			}
			$i++;!isUTF8(stripslashes($text->text)) ? mb_convert_encoding((string) (stripslashes($text->text)), 'UTF-8', 'ISO-8859-1') : stripslashes($text->text);
    }

    echo mb_convert_encoding("var camila_content='", 'UTF-8', 'ISO-8859-1');
    echo $content;
    echo mb_convert_encoding("';\n", 'UTF-8', 'ISO-8859-1');
  }
};

?>
