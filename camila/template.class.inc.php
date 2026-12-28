<?php

class CamilaTemplate
{
	var $basedir = '';
	private $dir;
	public $lang;

	function __construct($lang='en')
    {
		$this->lang = $lang;
		$this->dir = CAMILA_TMPL_DIR . '/' . $this->lang . '/';
    }

	/* name => value of the text templates, see CamilaParams */
	function getParameters() {
		return CamilaParams::values((string)$this->lang);
	}

	function setParameter($name, $value) {
		CamilaParams::set((string)$name, (string)$value, (string)$this->lang);
	}

	function getXmlTemplatePath($templateName) {
		$templatePath = $this->dir . $templateName;
		if (is_file($templatePath)) {
		} else {
			$pDir = CAMILA_APP_PATH . '/plugins/';
			$pdh  = opendir($pDir);
			while (false !== ($dir = readdir($pdh))) {
				$tDir = $pDir. $dir . '/templates/' . $this->lang;
				if ($dir != '.' && $dir != '..' && is_dir($tDir)) {
					$dh2  = opendir($tDir);
					while (false !== ($filename = readdir($dh2))) {
						if  ($filename == $templateName)
						{							
							$templatePath = $tDir . '/' . $filename;
						}
					}
				}
			}
		}
		
		return $templatePath;
	}
}
?>