<?php
/**
 * Search the content index (BM25-style scoring with light fuzzy matching) and
 * build the reply shown to the visitor. Works without any AI service.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SITEFAQ_Search {

	private static $sim = array();

	/**
	 * Best passages for a question, one per post.
	 * Each: post_id, kind, heading, content, coverage (0–1), rank, terms (matched).
	 */
	public static function find( $question, $limit = 5 ) {
		global $wpdb;
		$terms = SITEFAQ_Text::terms( $question );
		if ( ! $terms ) {
			return array();
		}
		$terms = array_slice( $terms, 0, 12 );
		$args  = array();
		// Each search word also matches its synonyms (Settings → Content → Synonyms).
		$vars     = array();
		$prefixes = array();
		foreach ( $terms as $t ) {
			$vars[ $t ] = SITEFAQ_Text::variants( $t );
			foreach ( $vars[ $t ] as $v ) {
				$prefixes[ mb_substr( $v, 0, min( 5, mb_strlen( $v, 'UTF-8' ) ), 'UTF-8' ) ] = true;
			}
		}
		$pres = array_slice( array_keys( $prefixes ), 0, 60 );
		foreach ( $pres as $pre ) {
			$args[] = '% ' . $wpdb->esc_like( $pre ) . '%';
		}
		// One fixed "LIKE %s" per word start; the words themselves are passed as values.
		// title_norm and norm both start and end with a space, so joined they still match "word start" only.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, post_id, kind, heading, content, html, title_norm, norm, words FROM {$wpdb->prefix}sitefaq_index WHERE " . implode( ' OR ', array_fill( 0, count( $pres ), 'CONCAT(title_norm, norm) LIKE %s' ) ) . ' LIMIT 400', $args ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $rows ) {
			return array();
		}
		$total = max( 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sitefaq_index" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Pass 1: term frequency per row.
		$df    = array_fill_keys( $terms, 0 );
		$stats = array();
		$sumw  = 0;
		foreach ( $rows as $i => $row ) {
			$body  = array_count_values( array_filter( explode( ' ', trim( $row['norm'] ) ), 'strlen' ) );
			$title = array_filter( explode( ' ', trim( $row['title_norm'] ) ), 'strlen' );
			$m     = array();
			foreach ( $terms as $q ) {
				$tf = 0;
				foreach ( $body as $tok => $n ) {
					if ( self::similar_any( $vars[ $q ], (string) $tok ) ) {
						$tf += $n;
					}
				}
				$in_title = false;
				foreach ( $title as $tok ) {
					if ( self::similar_any( $vars[ $q ], $tok ) ) {
						$in_title = true;
						break;
					}
				}
				if ( $tf || $in_title ) {
					$m[ $q ] = array( $tf, $in_title );
					$df[ $q ]++;
				}
			}
			$stats[ $i ] = $m;
			$sumw       += max( 1, (int) $row['words'] );
		}
		$avg = $sumw / count( $rows );

		$idf = array();
		$all = 0;
		foreach ( $terms as $q ) {
			$idf[ $q ] = max( 0.1, log( 1 + ( $total - $df[ $q ] + 0.5 ) / ( $df[ $q ] + 0.5 ) ) );
			$all      += $idf[ $q ];
		}

		// Pass 2: score.
		$best = array();
		foreach ( $rows as $i => $row ) {
			if ( ! $stats[ $i ] ) {
				continue;
			}
			$len   = max( 1, (int) $row['words'] );
			$score = 0;
			$cov   = 0;
			foreach ( $stats[ $i ] as $q => $hit ) {
				list( $tf, $in_title ) = $hit;
				$score += $idf[ $q ] * ( $tf * 2.2 ) / ( $tf + 1.2 * ( 0.25 + 0.75 * $len / $avg ) );
				if ( $in_title ) {
					$score += $idf[ $q ] * 1.5;
				}
				$cov += $idf[ $q ];
			}
			$coverage = $cov / $all;
			$rank     = $score * ( 0.4 + $coverage ) * ( 'faq' === $row['kind'] ? 1.15 : 1 );
			$pid      = (int) $row['post_id'];
			if ( ! isset( $best[ $pid ] ) || $rank > $best[ $pid ]['rank'] ) {
				$best[ $pid ] = array(
					'post_id'  => $pid,
					'kind'     => $row['kind'],
					'heading'  => $row['heading'],
					'content'  => $row['content'],
					'html'     => $row['html'],
					'coverage' => $coverage,
					'rank'     => $rank,
					'terms'    => array_values( array_unique( call_user_func_array( 'array_merge', array_values( array_intersect_key( $vars, $stats[ $i ] ) ) ) ) ),
				);
			}
		}
		usort(
			$best,
			function ( $a, $b ) {
				return $b['rank'] <=> $a['rank'];
			}
		);
		return array_slice( $best, 0, $limit );
	}

	private static function similar_any( array $variants, $tok ) {
		foreach ( $variants as $v ) {
			if ( self::similar( $v, $tok ) ) {
				return true;
			}
		}
		return false;
	}

	private static function similar( $a, $b ) {
		if ( $a === $b ) {
			return true;
		}
		if ( strlen( $a ) < 5 || strlen( $b ) < 5 || 0 !== strncmp( $a, $b, 5 ) ) {
			return false;
		}
		$key = $a . '|' . $b;
		if ( ! isset( self::$sim[ $key ] ) ) {
			self::$sim[ $key ] = SITEFAQ_Text::similar( $a, $b );
		}
		return self::$sim[ $key ];
	}

	/**
	 * Reply for a question from the site content.
	 * Returns array( type answer|no_answer, html, sources (post ids), score (0–100), passages ).
	 */
	public static function answer( $question ) {
		$results = self::find( $question, 4 );
		$min     = max( 10, min( 100, (int) SITEFAQ_Settings::get( 'min_match' ) ) ) / 100;
		$best    = $results ? $results[0] : null;
		$score   = $best ? (int) round( $best['coverage'] * 100 ) : 0;
		if ( ! $best || $best['coverage'] < $min ) {
			return array( 'type' => 'no_answer', 'html' => '', 'sources' => array(), 'score' => $score, 'passages' => $results );
		}
		$post = get_post( $best['post_id'] );
		if ( ! $post ) {
			return array( 'type' => 'no_answer', 'html' => '', 'sources' => array(), 'score' => 0, 'passages' => array() );
		}
		$html = '';
		if ( 'faq' === $best['kind'] ) {
			$html .= '<div class="sitefaq-answer">' . SITEFAQ_FAQ::answer_html( $post ) . '</div>';
		} else {
			if ( '' !== trim( (string) $best['html'] ) ) {
				// The page's own formatting (paragraphs, lists, bold, links, tables), re-filtered on output.
				$html .= '<div class="sitefaq-answer">' . ( '' !== $best['heading'] ? '<p class="sitefaq-answer-title">' . esc_html( $best['heading'] ) . '</p>' : '' ) . wp_kses( $best['html'], SITEFAQ_Index::allowed_tags() ) . '</div>';
			} else {
				$html .= '<div class="sitefaq-answer"><p>' . nl2br( esc_html( self::excerpt( $best['content'], $best['terms'] ) ) ) . '</p></div>';
			}
			$label = get_the_title( $post ) . ( '' !== $best['heading'] ? ' › ' . $best['heading'] : '' );
			$html .= '<p class="sitefaq-source">' . esc_html__( 'Read more:', 'answerloom-faq-chat' ) . ' <a href="' . esc_url( get_permalink( $post ) ) . '">' . esc_html( $label ) . '</a></p>';
		}
		$sources = array( $post->ID );
		$related = array();
		foreach ( array_slice( $results, 1 ) as $r ) {
			if ( $r['coverage'] < $min || count( $related ) >= 2 ) {
				continue;
			}
			$rp = get_post( $r['post_id'] );
			if ( ! $rp ) {
				continue;
			}
			$sources[] = $rp->ID;
			if ( 'faq' === $r['kind'] ) {
				$related[] = '<button type="button" class="sitefaq-chip" data-ask="' . esc_attr( get_the_title( $rp ) ) . '">' . esc_html( get_the_title( $rp ) ) . '</button>';
			} else {
				$related[] = '<a class="sitefaq-chip" href="' . esc_url( get_permalink( $rp ) ) . '">' . esc_html( get_the_title( $rp ) ) . '</a>';
			}
		}
		if ( $related ) {
			$html .= '<div class="sitefaq-related"><span>' . esc_html__( 'Related:', 'answerloom-faq-chat' ) . '</span> ' . implode( ' ', $related ) . '</div>';
		}
		return array( 'type' => 'answer', 'html' => $html, 'sources' => $sources, 'score' => $score, 'passages' => $results );
	}

	/** The sentences of a passage that best match the terms, about 400 characters. */
	public static function excerpt( $content, array $terms ) {
		$parts = preg_split( '/(?<=[.!?؟])\s+|\n+/u', $content, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $parts ) {
			return '';
		}
		$scores = array();
		foreach ( $parts as $i => $p ) {
			$toks = SITEFAQ_Text::index_tokens( $p );
			$hit  = 0;
			foreach ( $terms as $q ) {
				foreach ( $toks as $tok ) {
					if ( self::similar( $q, $tok ) ) {
						$hit++;
						break;
					}
				}
			}
			$scores[ $i ] = $hit;
		}
		arsort( $scores );
		$start = (int) key( $scores );
		$out   = array();
		$len   = 0;
		for ( $i = $start; $i < count( $parts ) && $len < 400; $i++ ) {
			$out[] = trim( $parts[ $i ] );
			$len  += mb_strlen( $parts[ $i ], 'UTF-8' );
		}
		// A heading-like first line alone is too little: add the previous sentence when short.
		if ( $len < 120 && $start > 0 ) {
			array_unshift( $out, trim( $parts[ $start - 1 ] ) );
		}
		$text = implode( ' ', $out );
		if ( mb_strlen( $text, 'UTF-8' ) > 600 ) {
			$text = rtrim( mb_substr( $text, 0, 600, 'UTF-8' ) ) . '…';
		}
		return $text;
	}
}
