<?php
/**
 * Conversation log: one row per conversation, one row per message.
 * No IP address is stored (only a keyed hash), emails/long numbers can be masked,
 * old conversations are deleted after the number of days in the settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SITEFAQ_Log {

	const IDLE = 1800; // A new conversation starts after 30 minutes without messages.

	public static function init() {
		add_action( 'sitefaq_daily', array( __CLASS__, 'purge' ) );
	}

	public static function conv_table() {
		global $wpdb;
		return $wpdb->prefix . 'sitefaq_conversations';
	}

	public static function msg_table() {
		global $wpdb;
		return $wpdb->prefix . 'sitefaq_messages';
	}

	public static function visitor() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 16 );
	}

	public static function valid_token( $token ) {
		return is_string( $token ) && preg_match( '/^[a-f0-9]{32}$/', $token );
	}

	public static function get( $token ) {
		global $wpdb;
		if ( ! self::valid_token( $token ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}sitefaq_conversations WHERE token = %s", $token ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function get_by_id( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}sitefaq_conversations WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Existing conversation for the token, or a new one when missing or idle. */
	public static function open( $token, $page_url, $lang ) {
		global $wpdb;
		$conv = self::get( $token );
		if ( $conv && strtotime( $conv->last_at . ' UTC' ) > time() - self::IDLE ) {
			return $conv;
		}
		$now = current_time( 'mysql', true );
		$wpdb->insert(
			self::conv_table(),
			array(
				'token'      => bin2hex( random_bytes( 16 ) ),
				'visitor'    => self::visitor(),
				'user_id'    => get_current_user_id(),
				'page_url'   => substr( esc_url_raw( $page_url ), 0, 500 ),
				'lang'       => $lang,
				'started_at' => $now,
				'last_at'    => $now,
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		return self::get_by_id( $wpdb->insert_id );
	}

	public static function add( $conv, $role, $kind, $body, array $extra = array() ) {
		global $wpdb;
		if ( 'visitor' === $role && SITEFAQ_Settings::get( 'mask_log' ) ) {
			$body = SITEFAQ_Guard::mask( $body );
		}
		$data = array(
			'conversation_id' => (int) $conv->id,
			'role'            => $role,
			'kind'            => $kind,
			'body'            => (string) $body,
			'sources'         => isset( $extra['sources'] ) ? substr( implode( ',', array_map( 'intval', (array) $extra['sources'] ) ), 0, 250 ) : '',
			'reply_to'        => isset( $extra['reply_to'] ) ? (int) $extra['reply_to'] : 0,
			'outcome'         => isset( $extra['outcome'] ) ? $extra['outcome'] : '',
			'created_at'      => current_time( 'mysql', true ),
		);
		$fmt  = array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' );
		if ( isset( $extra['score'] ) ) {
			$data['score'] = max( 0, min( 100, (int) $extra['score'] ) );
			$fmt[]         = '%d';
		}
		$wpdb->insert( self::msg_table(), $data, $fmt );
		$id = (int) $wpdb->insert_id;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}sitefaq_conversations SET last_at = %s WHERE id = %d", current_time( 'mysql', true ), $conv->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $id;
	}

	public static function set_outcome( $msg_id, $outcome, $score = null ) {
		global $wpdb;
		$data = array( 'outcome' => $outcome );
		$fmt  = array( '%s' );
		if ( null !== $score ) {
			$data['score'] = max( 0, min( 100, (int) $score ) );
			$fmt[]         = '%d';
		}
		$wpdb->update( self::msg_table(), $data, array( 'id' => (int) $msg_id ), $fmt, array( '%d' ) );
	}

	/** Add 1 to a counter column of the conversation. */
	public static function bump( $conv, $column ) {
		global $wpdb;
		$allowed = array( 'questions', 'answered', 'unanswered', 'blocked', 'helpful', 'not_helpful' );
		if ( in_array( $column, $allowed, true ) ) {
			// Fixed SQL: only the counter named in $column goes up by 1.
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}sitefaq_conversations SET questions = questions + ( %s = 'questions' ), answered = answered + ( %s = 'answered' ), unanswered = unanswered + ( %s = 'unanswered' ), blocked = blocked + ( %s = 'blocked' ), helpful = helpful + ( %s = 'helpful' ), not_helpful = not_helpful + ( %s = 'not_helpful' ) WHERE id = %d", $column, $column, $column, $column, $column, $column, $conv->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}


	public static function message( $conv, $msg_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}sitefaq_messages WHERE id = %d AND conversation_id = %d", $msg_id, $conv->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function messages( $conv_id, $limit = 200 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}sitefaq_messages WHERE conversation_id = %d ORDER BY id ASC LIMIT %d", $conv_id, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Visitor marks a bot answer helpful (1) or not (0); counted once. */
	public static function feedback( $conv, $msg, $helpful ) {
		global $wpdb;
		if ( null !== $msg->helpful ) {
			return false;
		}
		$wpdb->update( self::msg_table(), array( 'helpful' => $helpful ? 1 : 0 ), array( 'id' => (int) $msg->id ), array( '%d' ), array( '%d' ) );
		if ( $msg->reply_to ) {
			$wpdb->update( self::msg_table(), array( 'helpful' => $helpful ? 1 : 0 ), array( 'id' => (int) $msg->reply_to ), array( '%d' ), array( '%d' ) );
		}
		self::bump( $conv, $helpful ? 'helpful' : 'not_helpful' );
		return true;
	}

	public static function resolve( array $ids, $value = 1 ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( $ids ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}sitefaq_messages SET resolved = %d WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( (int) $value ), array_values( $ids ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	public static function delete_conversations( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$ids = array_values( $ids );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sitefaq_messages WHERE conversation_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sitefaq_conversations WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function delete_messages( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( $ids ) {
			$ids = array_values( $ids );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sitefaq_messages WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', $ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	public static function purge() {
		global $wpdb;
		$days = (int) SITEFAQ_Settings::get( 'log_days' );
		if ( $days <= 0 ) {
			return;
		}
		$cut = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}sitefaq_conversations WHERE last_at < %s LIMIT 5000", $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::delete_conversations( $ids );
	}

}
