<?php
/**
 * Content index: published FAQs, pages and posts split into searchable passages.
 * Shortcodes are never executed (they could print one user's private data).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SITEFAQ_Index {

	const BATCH = 100;

	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 20, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'remove' ) );
		add_action( 'trashed_post', array( __CLASS__, 'remove' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'sitefaq_index';
	}

	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		self::sync( $post );
	}

	public static function remove( $post_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'post_id' => (int) $post_id ), array( '%d' ) );
	}

	/** Why a post is not used ('' = it is used). */
	public static function skip_reason( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return 'missing';
		}
		if ( ! in_array( $post->post_type, (array) SITEFAQ_Settings::get( 'post_types' ), true ) ) {
			return 'type';
		}
		if ( 'publish' !== $post->post_status ) {
			return 'not_published';
		}
		if ( '' !== $post->post_password ) {
			return 'password';
		}
		return '';
	}

	public static function sync( $post ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return 0;
		}
		self::remove( $post->ID );
		if ( '' !== self::skip_reason( $post ) ) {
			return 0;
		}
		global $wpdb;
		$now    = current_time( 'mysql', true );
		$chunks = self::chunks( $post );
		foreach ( $chunks as $i => $ch ) {
			$wpdb->insert(
				self::table(),
				array(
					'post_id'    => $post->ID,
					'chunk'      => $i,
					'kind'       => SITEFAQ_FAQ::TYPE === $post->post_type ? 'faq' : substr( $post->post_type, 0, 20 ),
					'heading'    => mb_substr( $ch['heading'], 0, 250, 'UTF-8' ),
					'content'    => $ch['content'],
					'html'       => isset( $ch['html'] ) ? $ch['html'] : '',
					'title_norm' => ' ' . implode( ' ', SITEFAQ_Text::index_tokens( $ch['title'] ) ) . ' ',
					'norm'       => ' ' . implode( ' ', SITEFAQ_Text::index_tokens( $ch['content'] ) ) . ' ',
					'words'      => min( 65000, count( SITEFAQ_Text::index_tokens( $ch['content'] ) ) ),
					'updated_at' => $now,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
			);
		}
		return count( $chunks );
	}

	/** Split a post into passages: array( title, heading, content ). */
	public static function chunks( $post ) {
		$title = get_the_title( $post );
		if ( SITEFAQ_FAQ::TYPE === $post->post_type ) {
			$alt  = (string) get_post_meta( $post->ID, '_sitefaq_alt', true );
			$text = self::plain( $post->post_content );
			if ( '' === $text ) {
				return array();
			}
			return array( array( 'title' => $title . "\n" . $alt, 'heading' => '', 'content' => $text ) );
		}
		$blocks = self::blocks( apply_filters( 'sitefaq_index_content', $post->post_content, $post ) );
		$out     = array();
		$heading = '';
		$buf     = '';
		$html    = '';
		$flush   = function () use ( &$out, &$buf, &$html, &$heading, $title ) {
			if ( '' !== trim( $buf ) ) {
				$out[] = array( 'title' => $title . ' ' . $heading, 'heading' => $heading, 'content' => trim( $buf ), 'html' => $html );
			}
			$buf  = '';
			$html = '';
		};
		foreach ( $blocks as $b ) {
			if ( 'heading' === $b['type'] ) {
				$flush();
				$heading = $b['text'];
				continue;
			}
			if ( '' !== $buf && mb_strlen( $buf, 'UTF-8' ) + mb_strlen( $b['text'], 'UTF-8' ) > 900 ) {
				$flush();
			}
			$buf  .= $b['text'] . "\n";
			$html .= $b['html'];
			if ( count( $out ) >= 60 ) {
				break;
			}
		}
		$flush();
		return array_slice( $out, 0, 60 );
	}

	/** Tags kept in answers (formatting only; no images, scripts, forms or styles). */
	public static function allowed_tags() {
		$cell = array( 'colspan' => true, 'rowspan' => true );
		return array(
			'p'          => array(),
			'br'         => array(),
			'ul'         => array(),
			'ol'         => array( 'start' => true ),
			'li'         => array(),
			'strong'     => array(),
			'b'          => array(),
			'em'         => array(),
			'i'          => array(),
			'u'          => array(),
			'mark'       => array(),
			'code'       => array(),
			'pre'        => array(),
			'blockquote' => array(),
			'a'          => array( 'href' => true, 'title' => true ),
			'table'      => array(),
			'thead'      => array(),
			'tbody'      => array(),
			'tr'         => array(),
			'th'         => $cell,
			'td'         => $cell,
			'dl'         => array(),
			'dt'         => array(),
			'dd'         => array(),
		);
	}

	/**
	 * Split post HTML into headings and formatted blocks (paragraphs, lists, tables…).
	 * Each item: type heading|block, text (plain), html (safe formatting).
	 */
	public static function blocks( $html ) {
		$html = strip_shortcodes( (string) $html );
		$html = preg_replace( '/\[[^\[\]]{1,200}\]/', ' ', $html );
		$html = preg_replace( '#<!--.*?-->#s', '', $html );
		$html = preg_replace( '#<(script|style|noscript|iframe|form|svg|template)[^>]*>.*?</\1>#is', ' ', $html );
		if ( ! function_exists( 'has_blocks' ) || ! has_blocks( $html ) ) {
			$html = wpautop( $html );
		}
		$out = array();
		if ( ! class_exists( 'DOMDocument' ) ) {
			foreach ( preg_split( '/\n+/', self::plain( $html, true ) ) as $line ) {
				$line = trim( $line );
				if ( 0 === strpos( $line, '## ' ) ) {
					$out[] = array( 'type' => 'heading', 'text' => trim( substr( $line, 3 ) ), 'html' => '' );
				} elseif ( '' !== $line ) {
					$out[] = array( 'type' => 'block', 'text' => $line, 'html' => '<p>' . esc_html( $line ) . '</p>' );
				}
			}
			return $out;
		}
		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><html><body><div>' . $html . '</div></body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$body = $doc->getElementsByTagName( 'body' )->item( 0 );
		if ( $body && $body->firstChild ) {
			self::walk( $body->firstChild, $doc, $out );
		}
		return $out;
	}

	private static function walk( $node, $doc, array &$out ) {
		$wrappers = array( 'div', 'section', 'article', 'main', 'header', 'footer', 'aside', 'figure', 'details', 'center', 'nav' );
		$blocks   = array( 'p', 'ul', 'ol', 'table', 'blockquote', 'pre', 'dl' );
		foreach ( $node->childNodes as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType ) {
				$t = trim( preg_replace( '/\s+/u', ' ', $child->textContent ) );
				if ( '' !== $t ) {
					$out[] = array( 'type' => 'block', 'text' => $t, 'html' => '<p>' . esc_html( $t ) . '</p>' );
				}
				continue;
			}
			if ( XML_ELEMENT_NODE !== $child->nodeType ) {
				continue;
			}
			$tag = strtolower( $child->nodeName );
			if ( preg_match( '/^h[1-6]$/', $tag ) ) {
				$t = trim( preg_replace( '/\s+/u', ' ', $child->textContent ) );
				if ( '' !== $t ) {
					$out[] = array( 'type' => 'heading', 'text' => $t, 'html' => '' );
				}
				continue;
			}
			if ( in_array( $tag, $wrappers, true ) ) {
				self::walk( $child, $doc, $out );
				continue;
			}
			$raw  = $doc->saveHTML( $child );
			$text = self::plain( $raw );
			if ( '' === $text ) {
				continue;
			}
			$safe = trim( wp_kses( $raw, self::allowed_tags() ) );
			if ( ! in_array( $tag, $blocks, true ) ) {
				$safe = '<p>' . $safe . '</p>'; // Inline element at top level.
			}
			$out[] = array( 'type' => 'block', 'text' => $text, 'html' => $safe );
		}
	}

	/** HTML → plain text with line breaks; headings become "## heading" lines when $mark_headings. */
	public static function plain( $html, $mark_headings = false ) {
		$html = strip_shortcodes( (string) $html );
		$html = preg_replace( '/\[[^\[\]]{1,200}\]/', ' ', $html );
		$html = preg_replace( '#<(script|style|noscript)[^>]*>.*?</\1>#is', ' ', $html );
		if ( $mark_headings ) {
			$html = preg_replace_callback(
				'#<h[1-6][^>]*>(.*?)</h[1-6]>#is',
				function ( $m ) {
					return "\n## " . trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $m[1] ) ) ) . "\n";
				},
				$html
			);
		}
		$html = preg_replace( '#</(p|div|li|tr|blockquote|section|article|h[1-6]|ul|ol|table|figure)>|<br\s*/?>#i', "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t\x{00A0}]+/u", ' ', $text );
		return trim( preg_replace( "/\n\s*\n+/", "\n", $text ) );
	}

	/** Rebuild step: from $offset, BATCH posts. Returns array( done, next_offset, total ). */
	public static function rebuild_step( $offset ) {
		global $wpdb;
		$types = (array) SITEFAQ_Settings::get( 'post_types' );
		if ( 0 === $offset ) {
			$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}sitefaq_index" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		if ( ! $types ) {
			return array( true, 0, 0 );
		}
		$q   = new WP_Query(
			array(
				'post_type'      => $types,
				'post_status'    => 'publish',
				'posts_per_page' => self::BATCH,
				'offset'         => $offset,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		foreach ( $q->posts as $id ) {
			self::sync( $id );
		}
		$next = $offset + count( $q->posts );
		$done = $next >= (int) $q->found_posts || ! $q->posts;
		if ( $done ) {
			update_option( 'sitefaq_index_built', current_time( 'mysql', true ), false );
			delete_option( 'sitefaq_needs_index' );
		}
		return array( $done, $next, (int) $q->found_posts );
	}

	public static function stats() {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT kind, COUNT(DISTINCT post_id) AS items, COUNT(*) AS passages FROM {$wpdb->prefix}sitefaq_index GROUP BY kind ORDER BY kind", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $rows ? $rows : array();
	}
}
