<?php

/**
 * File helpers used by the installer, the plugin installer and the reset page.
 *
 * The web file manager that lived here (draw() and friends) was removed: it
 * read, deleted and received files at any path named by the request. The
 * documents page (views/cf_docs.inc.php) is now read-only.
 */
class CamilaFileManagement
{
	public static function copyFiles($src,$dst,$filterExtension='',$recursive = false) {
		$dir = opendir($src);
		@mkdir($dst);
		while(false !== ( $file = readdir($dir)) ) {
			if (( $file != '.' ) && ( $file != '..' )) {
				if ( is_dir($src . '/' . $file) ) {
					if ($recursive)
						copyFiles($src . '/' . $file,$dst . '/' . $file);
				}
				else {
					$parts = explode('.', $file);
					$ext = strtolower(array_pop($parts));
					if ($filterExtension=='' || $filterExtension==$ext)
						copy($src . '/' . $file,$dst . '/' . $file);
				}
			}
		}
		closedir($dir);
	}
	
	public static function listDir($dir='.',$recursive=false) { 
		if (!is_dir($dir)) { 
			return false; 
		}

		$files = array(); 
		self::listDirAux($dir, $files, $recursive);

		return $files; 
	} 

	static function listDirAux($dir, &$files, $recursive) { 
		$handle = opendir($dir); 
		while (($file = readdir($handle)) !== false) { 
			if ($file == '.' || $file == '..') { 
				continue; 
			} 
			$filepath = $dir == '.' ? $file : $dir . '/' . $file; 
			if (is_link($filepath)) 
				continue; 
			if (is_file($filepath)) 
				$files[] = $file; 
			else if (is_dir($filepath)) {
				if ($recursive)
					self::listDirAux($filepath, $files, $recursive); 
				else
					$files[] = $file;
			}
		} 
		closedir($handle); 
	}
	
	public static function deleteFiles($directory) {

    if(!$dirhandle = @opendir($directory) )
        return;

        while( false !== ($filename = readdir($dirhandle)) ) {
            if( $filename != '.' && $filename != '..' ) {
                $filename = $directory. '/'. $filename;

                if (!unlink($filename))
                    echo 'Error deleting ' . $filename;
        }
    }
}
}
