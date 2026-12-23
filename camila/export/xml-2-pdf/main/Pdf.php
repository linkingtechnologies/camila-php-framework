<?php
/**
 * Pdf.
 *
 * @author guillaume l. <guillaume@geelweb.org>
 * @link http://www.geelweb.org
 * @license http://opensource.org/licenses/bsd-license.php BSD License 
 * @copyright copyright � 2006, guillaume luchet
 * @package Xml2Pdf
 * @version CVS: $Id: Pdf.php,v 1.7 2007/01/11 17:20:21 geelweb Exp $
 */

// dependances {{{

/**
 * Include the Fpdf parent class.
 */
// FPDF and FPDI come from Composer (setasign/fpdf, setasign/fpdi)
require_once(CAMILA_VENDOR_DIR . '/autoload.php');

/**
 * Include FPDI for importing existing PDF pages as templates.
 * Falls back to plain FPDF via alias if FPDI is not available.
 */
$fpdiAutoload = defined('CAMILA_VENDOR_DIR')
    ? CAMILA_VENDOR_DIR . 'setasign/fpdi/src/autoload.php'
    : __DIR__ . '/../../../../vendor/setasign/fpdi/src/autoload.php';
if (file_exists($fpdiAutoload)) {
    require_once($fpdiAutoload);
    if (!class_exists('PdfBase')) {
        class_alias('\setasign\Fpdi\Fpdi', 'PdfBase');
    }
} else {
    if (!class_exists('PdfBase')) {
        class_alias('FPDF', 'PdfBase');
    }
}

// }}}
// doc {{{

/**
 * Document Pdf.
 *
 * This class extends {@link http://www.fpdf.org FPDF}, it represent the PDF
 * document.
 *
 * Thanks to Valentin Schmidt for alpha channel support in png images. The 
 * original script can be found in {@link www.fpdf.org fpdf}.
 *
 * @author guillaume l. <guillaume@geelweb.org>
 * @link http://www.geelweb.org
 * @license http://opensource.org/licenses/bsd-license.php BSD License 
 * @copyright copyright � 2006, guillaume luchet
 * @package Xml2Pdf
 * @version CVS: $Id: Pdf.php,v 1.7 2007/01/11 17:20:21 geelweb Exp $
 */ // }}}
Class Pdf extends PdfBase {
    // class properties {{{
    
	public $k;
	public $lMargin;
	public $rMargin;
	public $tMargin;
	public $LineWidth;
	public $CoreFonts;
	public $FontSize;
	
    /**
     * Curent page font.
     * @var string
     */
    public $pageFont = PDF_DEFAULT_FONT;
    
    /**
     * Curent page font size.
     * @var integer
     */
    public $pageFontSize = PDF_DEFAULT_FONTSIZE;

    /**
     * Curent page font color.
     * @var string
     */
    public $pageFontColor = PDF_DEFAULT_FONTCOLOR;

    /**
     * Curent page font style.
     * @var string
     */
    public $pageFontStyle = PDF_DEFAULT_FONTSTYLE;
    
    /**
     * Curent page draw color.
     * @var string
     */
    public $pageDrawColor = '#000000';

    /**
     * Curent page fill color.
     * @var string
     */
    public $pageFillColor = '#ffffff';
    
    /**
     * Styles array.
     * @var array
     */
    public $styles = array();
    
    /**
     * Document headers.
     * Array of xml2pdf_tag_header objects.
     * @var array
     */
    public $header = array();
    
    /**
     * Document footer.
     * Array of xml2pdf_tag_footer objects.
     * @var array
     */
    public $footer = array();
    
    /**
     * Default height of line break.
     * @var float
     */
    public $defaultLn = 5;

    /**
     * Links array.
     * @var array
     */
    public $linksIds = array();

    /**
     * Array of tmp files use to image management.
     * @var array
     */
    private $_tmpFiles = array();

    /**
     * Document filigrees.
     * Array or xml2pdf_tag_filigree objects.
     * @var array
     */
    public $filigree = array();

    /**
     * Singleton instance of Pdf.
     * @var Pdf
     */ 
    protected static $instance = false;

    /**
     * Current rotation angle in degree.
     * @var float
     */
    public $angle = 0;
	

    // }}}
    // Pdf::__construct() {{{

    /**
     * Constructor.
     *
     * @return void
     */
    public function __construct() {
		parent::__construct();
        //parent::FPDF();
    } 
    
    // }}}
    // Pdf::singleton() {{{

    /**
     * Get the singleton instance of the object or instantiate a new object.
     *
     * @return Pdf
     */
    static function singleton() {
        if (!self::$instance) {
            self::$instance = new Pdf();
        }
		
        return self::$instance;
    }

    // }}}
    // Pdf::setDefaultPage() {{{

    /**
     * Size and orientation of the pages added from now on: the ones of the body tag.
     * Call it after the unit is set. A null keeps the current value.
     *
     * @param string|null $format a page size FPDF knows, such as a4 or letter
     * @param string|null $orientation P or L
     */
    public function setDefaultPage($format, $orientation) {
        if ($format !== null) {
            $this->DefPageSize = $this->_getpagesize($format);
        }
        if ($orientation !== null) {
            $this->DefOrientation = $orientation;
        }
    }

    // }}}
    // Pdf::AddPage() {{{

    /**
     * Overrided method to manage filigree.
     *
     * Call the base class method AddPage() and draw the filigrees.
     *
     * @return void
     */
	public function AddPage($orientation='', $size = '', $rotation = 0) {
        parent::AddPage($orientation, $size);
        foreach($this->filigree as $o) {
            if(is_a($o, 'xml2pdf_tag_filigree')) {
                $o->render();
            }
        }
    }
    
    // }}}
    // Pdf::addStyles() {{{

    /**
     * Add styles.
     *
     * Add styles tags, they are define using the tag 
     * <{@link xml2pdf_tag_stylesheet stylesheet}>.
     * 
     * the format of the styles array is :
     * <code>
     * array('TAGNAME' => array(
     *                      'font'       => 'times',
     *                      'font-size'  => 10,
     *                      'font-style' => 'B'
     *                      'color'      => '#000000',
     *                      'indent'     => 0),
     *       'TAGNAME2' => array(
     *                      'color' => '#ff0000')
     * );
     * </code>
     *
     * @param array $styles
     * @return void
     */
    public function addStyles($styles) {
        $this->styles = array_merge($this->styles, $styles);
    } 
    
    // }}}
    // Pdf::Close() {{{
    
    /**
     * Overrided method.
     *
     * Call the method Close() of the parent base class and unlink the files 
     * stored in $_tmpFiles.
     *
     * @return void
     */
    public function Close() {
	    parent::Close();
	    // clean up tmp files
	    foreach($this->_tmpFiles as $tmp) {
            @unlink($tmp);
        }
    }

    // }}}
    // Pdf::Footer() {{{

    /**
     * Overrided method
     * Method footer, see FPDF::footer().
     *
     * Renders the footer stored in $footer class property.
     *
     * @return void
     */
    public function Footer() {
        foreach($this->footer as $o) {
            if(is_a($o, 'xml2pdf_tag_footer')) {
                $o->render();
            }
        }
    } 
    
    // }}}
    // Pdf::Header() {{{

    /**
     * Overrided method.
     * Method header, see FPDF::header().
     *
     * Render the headers stored in $header class property.
     *
     * @return void
     */
    public function Header() {
        foreach($this->header as $o) {
            if(is_a($o, 'xml2pdf_tag_header')) {
                $o->render();
            }
        }
    } 
    
    // }}}
    // Pdf::Image() {{{

    /**
     * Like FPDF::Image(), but without width and height the image is placed
     * at 72 dpi (FPDF uses 96), as templates have always expected.
     */
    public function Image($file,$x=null,$y=null,$w=0,$h=0,$type='',$link='') {
        if($w==0 && $h==0) {
            $w = $h = -72;
        }
        parent::Image($file,$x,$y,$w,$h,$type,$link);
    }

    // }}}
    // Pdf::resetFont() {{{

    /**
     * Reset the font properties.
     *
     * Reset the font properties using page font properties.
     *
     * @return void
     */
    public function resetFont() {
        $this->SetFont($this->pageFont, $this->pageFontStyle, $this->pageFontSize);
        $color = Xml2Pdf::convertColor($this->pageFontColor);
        $this->SetTextColor($color['r'], $color['g'], $color['b']);
    } 
    
    // }}}  
    // Pdf::resetAllValues() {{{
    
    /**
     * Reset all values.
     *
     * Reset all values using the curent page values.
     *
     * @return void 
     * @access public
     */
    public function resetAllValues() {
        $dc = Xml2Pdf::convertColor($this->pageDrawColor);
        $fc = Xml2Pdf::convertColor($this->pageFillColor);
        $this->SetDrawColor($dc["r"],$dc["g"],$dc["b"]);
        $this->SetFillColor($fc["r"],$fc["g"],$fc["b"]);
        $this->resetFont();
    } 
    
    // }}} 
    // Pdf::rotate() {{{

    /**
     * Make a rotation arround a given center.
     *
     * @param float $angle Angle in degree.
     * @param float $x Abscisse of the rotaion center (0 = current x).
     * @param float $y Ordinate of the rotation center (0 = current y).
     * @return void
     */
    public function Rotate($angle, $x=0, $y=0) {
        $x = !$x ? $x : $this->x;
        $y = !$y ? $y : $this->y;
        if ($this->angle != 0) {
            $this->_out('Q');
        }
        $this->angle = $angle;
        if ($angle != 0) {
            $angle *= M_PI / 180;
            $c = cos($angle);
            $s = sin($angle);
            $cx = $x * $this->k;
            $cy = ($this->h - $y) * $this->k;
            $this->_out(sprintf(
                'q %.5f %.5f %.5f %.5f %.2f %.2f cm 1 0 0 1 %.2f %.2f cm', 
				$c, $s, - $s, $c, $cx, $cy, - $cx, - $cy));
        } 
    }
    
    // }}}
    // Pdf::_parsepng() {{{

	/**
     * Override to accept string. (like a blob). And to accept png with alpha 
     * channel.
     *
     * @param string $file file path or string
     * @return array
	 */
	public function _parsepng($file){
		if (is_file($file)) {
		    return parent::_parsepng($file);
		}
		// The content of a PNG instead of its file name
		$f = fopen('php://temp', 'r+b');
		fwrite($f, $file);
		rewind($f);
		$info = parent::_parsepngstream($f, 'image content');
		fclose($f);
		return $info;
	}

    // }}}


	function Sector($xc, $yc, $r, $a, $b, $style='FD', $cw=true, $o=90)
	{
		$d0 = $a - $b;
		if($cw){
			$d = $b;
			$b = $o - $a;
			$a = $o - $d;
		}else{
			$b += $o;
			$a += $o;
		}
		while($a<0)
			$a += 360;
		while($a>360)
			$a -= 360;
		while($b<0)
			$b += 360;
		while($b>360)
			$b -= 360;
		if ($a > $b)
			$b += 360;
		$b = $b/360*2*M_PI;
		$a = $a/360*2*M_PI;
		$d = $b - $a;
		if ($d == 0 && $d0 != 0)
			$d = 2*M_PI;
		$k = $this->k;
		$hp = $this->h;
		if (sin($d/2))
			$MyArc = 4/3*(1-cos($d/2))/sin($d/2)*$r;
		else
			$MyArc = 0;
		//first put the center
		$this->_out(sprintf('%.2F %.2F m',($xc)*$k,($hp-$yc)*$k));
		//put the first point
		$this->_out(sprintf('%.2F %.2F l',($xc+$r*cos($a))*$k,(($hp-($yc-$r*sin($a)))*$k)));
		//draw the arc
		if ($d < M_PI/2){
			$this->_Arc($xc+$r*cos($a)+$MyArc*cos(M_PI/2+$a),
						$yc-$r*sin($a)-$MyArc*sin(M_PI/2+$a),
						$xc+$r*cos($b)+$MyArc*cos($b-M_PI/2),
						$yc-$r*sin($b)-$MyArc*sin($b-M_PI/2),
						$xc+$r*cos($b),
						$yc-$r*sin($b)
						);
		}else{
			$b = $a + $d/4;
			$MyArc = 4/3*(1-cos($d/8))/sin($d/8)*$r;
			$this->_Arc($xc+$r*cos($a)+$MyArc*cos(M_PI/2+$a),
						$yc-$r*sin($a)-$MyArc*sin(M_PI/2+$a),
						$xc+$r*cos($b)+$MyArc*cos($b-M_PI/2),
						$yc-$r*sin($b)-$MyArc*sin($b-M_PI/2),
						$xc+$r*cos($b),
						$yc-$r*sin($b)
						);
			$a = $b;
			$b = $a + $d/4;
			$this->_Arc($xc+$r*cos($a)+$MyArc*cos(M_PI/2+$a),
						$yc-$r*sin($a)-$MyArc*sin(M_PI/2+$a),
						$xc+$r*cos($b)+$MyArc*cos($b-M_PI/2),
						$yc-$r*sin($b)-$MyArc*sin($b-M_PI/2),
						$xc+$r*cos($b),
						$yc-$r*sin($b)
						);
			$a = $b;
			$b = $a + $d/4;
			$this->_Arc($xc+$r*cos($a)+$MyArc*cos(M_PI/2+$a),
						$yc-$r*sin($a)-$MyArc*sin(M_PI/2+$a),
						$xc+$r*cos($b)+$MyArc*cos($b-M_PI/2),
						$yc-$r*sin($b)-$MyArc*sin($b-M_PI/2),
						$xc+$r*cos($b),
						$yc-$r*sin($b)
						);
			$a = $b;
			$b = $a + $d/4;
			$this->_Arc($xc+$r*cos($a)+$MyArc*cos(M_PI/2+$a),
						$yc-$r*sin($a)-$MyArc*sin(M_PI/2+$a),
						$xc+$r*cos($b)+$MyArc*cos($b-M_PI/2),
						$yc-$r*sin($b)-$MyArc*sin($b-M_PI/2),
						$xc+$r*cos($b),
						$yc-$r*sin($b)
						);
		}
		//terminate drawing
		if($style=='F')
			$op='f';
		elseif($style=='FD' || $style=='DF')
			$op='b';
		else
			$op='s';
		$this->_out($op);
	}

	function RoundedRect($x, $y, $w, $h, $r, $corners = '1234', $style = '')
	{
		$k = $this->k;
		$hp = $this->h;
		if($style=='F')
			$op='f';
		elseif($style=='FD' || $style=='DF')
			$op='B';
		else
			$op='S';
		$MyArc = 4/3 * (sqrt(2) - 1);
		$this->_out(sprintf('%.2F %.2F m',($x+$r)*$k,($hp-$y)*$k ));

		$xc = $x+$w-$r;
		$yc = $y+$r;
		$this->_out(sprintf('%.2F %.2F l', $xc*$k,($hp-$y)*$k ));
		if (strpos($corners, '2')===false)
			$this->_out(sprintf('%.2F %.2F l', ($x+$w)*$k,($hp-$y)*$k ));
		else
			$this->_Arc($xc + $r*$MyArc, $yc - $r, $xc + $r, $yc - $r*$MyArc, $xc + $r, $yc);

		$xc = $x+$w-$r;
		$yc = $y+$h-$r;
		$this->_out(sprintf('%.2F %.2F l',($x+$w)*$k,($hp-$yc)*$k));
		if (strpos($corners, '3')===false)
			$this->_out(sprintf('%.2F %.2F l',($x+$w)*$k,($hp-($y+$h))*$k));
		else
			$this->_Arc($xc + $r, $yc + $r*$MyArc, $xc + $r*$MyArc, $yc + $r, $xc, $yc + $r);

		$xc = $x+$r;
		$yc = $y+$h-$r;
		$this->_out(sprintf('%.2F %.2F l',$xc*$k,($hp-($y+$h))*$k));
		if (strpos($corners, '4')===false)
			$this->_out(sprintf('%.2F %.2F l',($x)*$k,($hp-($y+$h))*$k));
		else
			$this->_Arc($xc - $r*$MyArc, $yc + $r, $xc - $r, $yc + $r*$MyArc, $xc - $r, $yc);

		$xc = $x+$r ;
		$yc = $y+$r;
		$this->_out(sprintf('%.2F %.2F l',($x)*$k,($hp-$yc)*$k ));
		if (strpos($corners, '1')===false)
		{
			$this->_out(sprintf('%.2F %.2F l',($x)*$k,($hp-$y)*$k ));
			$this->_out(sprintf('%.2F %.2F l',($x+$r)*$k,($hp-$y)*$k ));
		}
		else
			$this->_Arc($xc - $r, $yc - $r*$MyArc, $xc - $r*$MyArc, $yc - $r, $xc, $yc - $r);
		$this->_out($op);
	}


	function _Arc($x1, $y1, $x2, $y2, $x3, $y3 )
	{
		$h = $this->h;
		$this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c',
			$x1*$this->k,
			($h-$y1)*$this->k,
			$x2*$this->k,
			($h-$y2)*$this->k,
			$x3*$this->k,
			($h-$y3)*$this->k));
	}

}
?>
