<?php
/**
 * Text helpers: normalising English/Arabic text, terms, light stemming.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SITEFAQ_Text {

	private static $stop = null;

	/** Lower-case, strip Arabic diacritics, unify letter forms and digits, keep letters/digits only. */
	public static function normalize( $s ) {
		$s = html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' );
		$s = mb_strtolower( $s, 'UTF-8' );
		$s = preg_replace( '/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s );
		$s = strtr(
			$s,
			array(
				'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي',
				'٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
				'’' => "'", '‘' => "'",
			)
		);
		$s = preg_replace( "/'s\b/u", '', $s );
		$s = preg_replace( '/[^\p{L}\p{N}]+/u', ' ', $s );
		return trim( preg_replace( '/\s+/u', ' ', $s ) );
	}

	public static function is_arabic( $s ) {
		$letters = preg_match_all( '/\p{L}/u', (string) $s );
		$arabic  = preg_match_all( '/\p{Arabic}/u', (string) $s );
		return $letters > 0 && $arabic / $letters >= 0.3;
	}

	/** Search terms: normalised, no stop words, stemmed, unique, in order. */
	public static function terms( $s ) {
		$out = array();
		foreach ( explode( ' ', self::normalize( $s ) ) as $w ) {
			if ( '' === $w || isset( self::stopwords()[ $w ] ) ) {
				continue;
			}
			$t = self::stem( $w );
			if ( mb_strlen( $t, 'UTF-8' ) < 2 && ! ctype_digit( $t ) ) {
				continue;
			}
			$out[ $t ] = true;
		}
		return array_keys( $out );
	}

	/** Stemmed tokens of a text, stop words removed, with duplicates (for indexing). */
	public static function index_tokens( $s ) {
		$out = array();
		foreach ( explode( ' ', self::normalize( $s ) ) as $w ) {
			if ( '' === $w || isset( self::stopwords()[ $w ] ) ) {
				continue;
			}
			$out[] = self::stem( $w );
		}
		return $out;
	}

	public static function stem( $w ) {
		if ( preg_match( '/\p{Arabic}/u', $w ) ) {
			foreach ( array( 'وال', 'بال', 'كال', 'فال', 'لل', 'ال' ) as $pre ) {
				if ( 0 === strpos( $w, $pre ) && mb_strlen( $w, 'UTF-8' ) - mb_strlen( $pre, 'UTF-8' ) >= 2 ) {
					$w = mb_substr( $w, mb_strlen( $pre, 'UTF-8' ), null, 'UTF-8' );
					break;
				}
			}
			foreach ( array( 'ات', 'ون', 'ين', 'ها', 'هم', 'ه' ) as $suf ) {
				$l = mb_strlen( $suf, 'UTF-8' );
				if ( mb_strlen( $w, 'UTF-8' ) - $l >= 3 && mb_substr( $w, -$l, null, 'UTF-8' ) === $suf ) {
					$w = mb_substr( $w, 0, -$l, 'UTF-8' );
					break;
				}
			}
			return $w;
		}
		$len = strlen( $w );
		if ( $len > 4 && 'ies' === substr( $w, -3 ) ) {
			return substr( $w, 0, -3 ) . 'y';
		}
		if ( $len > 5 && 'ing' === substr( $w, -3 ) ) {
			return substr( $w, 0, -3 );
		}
		if ( $len > 4 && 'ed' === substr( $w, -2 ) && 'eed' !== substr( $w, -3 ) ) {
			return substr( $w, 0, -2 );
		}
		if ( $len > 4 && preg_match( '/(s|x|z|ch|sh)es$/', $w ) ) {
			return substr( $w, 0, -2 );
		}
		if ( $len > 3 && 's' === substr( $w, -1 ) && ! preg_match( '/(ss|us|is)$/', $w ) ) {
			return substr( $w, 0, -1 );
		}
		return $w;
	}

	/**
	 * Do two stemmed terms match? Exact, or both 5+ letters with a long common start
	 * (register ~ registration, program ~ programs).
	 */
	public static function similar( $a, $b ) {
		if ( $a === $b ) {
			return true;
		}
		$la = mb_strlen( $a, 'UTF-8' );
		$lb = mb_strlen( $b, 'UTF-8' );
		if ( $la < 5 || $lb < 5 ) {
			return false;
		}
		$min    = min( $la, $lb );
		$common = 0;
		while ( $common < $min && mb_substr( $a, $common, 1, 'UTF-8' ) === mb_substr( $b, $common, 1, 'UTF-8' ) ) {
			$common++;
		}
		return $common >= max( 5, (int) ceil( 0.75 * $min ) );
	}

	private static $syn = null;

	/**
	 * Synonym groups from the settings, as lists of stemmed single words.
	 * Entries with several words are ignored (one word per entry).
	 */
	public static function synonym_groups() {
		if ( null === self::$syn ) {
			self::$syn = array();
			foreach ( SITEFAQ_Settings::lines( 'synonyms' ) as $line ) {
				$group = array();
				foreach ( preg_split( '/[,،;]+/u', $line ) as $word ) {
					$t = self::terms( $word );
					if ( 1 === count( $t ) ) {
						$group[ $t[0] ] = true;
					}
				}
				if ( count( $group ) > 1 ) {
					self::$syn[] = array_keys( $group );
				}
			}
		}
		return self::$syn;
	}

	/** A search term plus its synonyms (stemmed), the term first. */
	public static function variants( $term ) {
		$out = array( $term => true );
		foreach ( self::synonym_groups() as $group ) {
			foreach ( $group as $w ) {
				if ( self::similar( $term, $w ) ) {
					foreach ( $group as $g ) {
						$out[ $g ] = true;
					}
					break;
				}
			}
		}
		return array_slice( array_keys( $out ), 0, 15 );
	}

	/** Forget cached synonyms (after the setting changes in this request). */
	public static function reset_synonyms() {
		self::$syn = null;
	}

	public static function stopwords() {
		if ( null === self::$stop ) {
			$words = 'a an the and or but if then else of to in on at by for from with without about into over under is are was were be been being am do does did done doing have has had having i me my mine we us our you your he him his she her it its they them their this that these those what which who whom whose when where why how can could should would will shall may might must not no yes please tell know want need there here any some all also just than too very much many more most other such only own same so as up down out off again once get got give let make via per
			في من على الى إلى عن مع هل ما ماذا متى اين أين كيف لماذا كم هو هي هم انا أنا انت أنت نحن هذا هذه ذلك تلك التي الذي الذين او أو ثم قد لقد لا لم لن ان أن إن كان كانت يكون عند عندكم لكم لنا كل بعض اي أي غير بين حتى اذا إذا لو يا ممكن عايز عاوز اريد أريد ازاي إزاي فين ايه إيه امتى إمتى';
			$list = preg_split( '/\s+/u', trim( $words ) );
			$set  = array();
			foreach ( $list as $w ) {
				$set[ self::normalize( $w ) ] = true;
			}
			self::$stop = $set;
		}
		return self::$stop;
	}
}
