<?php
/**
 * Camila PHP Framework
 *
 * The template of an XML print model.
 *
 * A model writes a parameter of the application as ${param:<name>}. Older models, customized
 * ones included, include the text file it was: <!-- $Include var/templates/<lang>/<name>.txt -->.
 * Both take the value from CamilaParams.
 *
 * @license GPL-2.0-or-later
 */

require_once(CAMILA_LIB_DIR . 'minitemplator/MiniTemplator.class.php');

class CamilaPrintTemplate extends MiniTemplator
{
    /** Gives the ${param:<name>} of the model their values, once the model has been read. */
    function setParameters(string $lang): void
    {
        foreach (CamilaParams::values($lang) as $name => $value) {
            $this->setVariable("param:$name", self::text($value), true);
        }
    }

    function loadSubtemplate($subtemplateName, &$s)
    {
        if (preg_match('~^var/templates/([a-z]{2})/([^/\\\\]+)\.txt\z~', trim($subtemplateName), $match)) {
            $row = CamilaParams::get($match[2], $match[1]);
            if ($row !== null) {
                $s = self::text($row['value']);
                return true;
            }
        }
        return parent::loadSubtemplate($subtemplateName, $s);
    }

    /* A value as text or attribute of a model: escaped, and in ISO-8859-1 like the values
       of the columns. */
    private static function text(string $value): string
    {
        if (mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'ISO-8859-1', 'UTF-8');
        }
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'ISO-8859-1');
    }
}
