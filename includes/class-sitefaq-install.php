<?php
/**
 * Tables, cron, activation.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SITEFAQ_Install {

	public static function activate() {
		self::upgrade();
		SITEFAQ_FAQ::register();
		flush_rewrite_rules();
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'sitefaq_daily' );
	}

	public static function upgrade() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$p = $wpdb->prefix;

		self::migrate_prefix();

		dbDelta( "CREATE TABLE {$p}sitefaq_index (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			post_id bigint(20) unsigned NOT NULL,
			chunk smallint(5) unsigned NOT NULL DEFAULT 0,
			kind varchar(20) NOT NULL DEFAULT '',
			heading varchar(255) NOT NULL DEFAULT '',
			content mediumtext NOT NULL,
			html mediumtext NOT NULL,
			title_norm text NOT NULL,
			norm mediumtext NOT NULL,
			words smallint(5) unsigned NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY post_id (post_id),
			KEY kind (kind)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}sitefaq_conversations (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token char(32) NOT NULL,
			visitor char(16) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			page_url varchar(500) NOT NULL DEFAULT '',
			lang varchar(5) NOT NULL DEFAULT '',
			started_at datetime NOT NULL,
			last_at datetime NOT NULL,
			questions smallint(5) unsigned NOT NULL DEFAULT 0,
			answered smallint(5) unsigned NOT NULL DEFAULT 0,
			unanswered smallint(5) unsigned NOT NULL DEFAULT 0,
			blocked smallint(5) unsigned NOT NULL DEFAULT 0,
			helpful smallint(5) unsigned NOT NULL DEFAULT 0,
			not_helpful smallint(5) unsigned NOT NULL DEFAULT 0,
			contact_opened tinyint(1) NOT NULL DEFAULT 0,
			contact_sent tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY last_at (last_at)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}sitefaq_messages (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			role varchar(10) NOT NULL DEFAULT '',
			kind varchar(20) NOT NULL DEFAULT '',
			body text NOT NULL,
			sources varchar(255) NOT NULL DEFAULT '',
			score tinyint(3) unsigned DEFAULT NULL,
			reply_to bigint(20) unsigned NOT NULL DEFAULT 0,
			outcome varchar(20) NOT NULL DEFAULT '',
			helpful tinyint(1) DEFAULT NULL,
			resolved tinyint(1) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY outcome (outcome),
			KEY created_at (created_at)
		) $c;" );

		$old = get_option( 'sitefaq_version' );
		if ( $old && version_compare( $old, '1.1.0', '<' ) ) {
			// 1.1.0 keeps the pages' formatting: passages must be indexed again.
			update_option( 'sitefaq_needs_index', 1, false );
		}
		if ( false === get_option( SITEFAQ_Settings::OPTION ) ) {
			add_option( SITEFAQ_Settings::OPTION, array(), '', 'no' );
			update_option( 'sitefaq_needs_index', 1, false );
		}
		if ( ! wp_next_scheduled( 'sitefaq_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'sitefaq_daily' );
		}
		self::switch_edition();
		update_option( 'sitefaq_version', SITEFAQ_VERSION );
	}

	/** Free and Pro share the same data. After a switch, the index must match what this edition uses. */
	private static function switch_edition() {
		global $wpdb;
		$before = get_option( 'sitefaq_edition' );
		if ( SITEFAQ_EDITION === $before ) {
			return;
		}
		// The free edition answers from FAQs only: drop passages of pages and posts at once.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}sitefaq_index WHERE kind <> %s", 'faq' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( 'sitefaq_edition', SITEFAQ_EDITION );
	}

	/**
	 * 1.15.0 renamed the prefix sfa_ → sitefaq_ (WordPress.org asks for longer prefixes).
	 * Moves the data of an older install once: tables, options, FAQs, FAQ categories, post meta.
	 */
	private static function migrate_prefix() {
		global $wpdb;
		if ( false !== get_option( 'sitefaq_version' ) || false === get_option( 'sfa_version' ) ) {
			return;
		}
		$has = function ( $name ) use ( $wpdb ) {
			return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		};
		// Fixed table names only.
		if ( $has( 'sfa_index' ) && ! $has( 'sitefaq_index' ) ) {
			$wpdb->query( "RENAME TABLE {$wpdb->prefix}sfa_index TO {$wpdb->prefix}sitefaq_index" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SchemaChange
		}
		if ( $has( 'sfa_conversations' ) && ! $has( 'sitefaq_conversations' ) ) {
			$wpdb->query( "RENAME TABLE {$wpdb->prefix}sfa_conversations TO {$wpdb->prefix}sitefaq_conversations" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SchemaChange
		}
		if ( $has( 'sfa_messages' ) && ! $has( 'sitefaq_messages' ) ) {
			$wpdb->query( "RENAME TABLE {$wpdb->prefix}sfa_messages TO {$wpdb->prefix}sitefaq_messages" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SchemaChange
		}

		// Only the options this plugin used before 1.15.0, never every option that starts with sfa_.
		$legacy = array( 'sfa_version', 'sfa_settings', 'sfa_needs_index', 'sfa_index_built', 'sfa_edition' );
		foreach ( $legacy as $name ) {
			$value = get_option( $name );
			if ( false === $value ) {
				continue;
			}
			$new = 'sitefaq_' . substr( $name, 4 );
			if ( false === get_option( $new ) ) {
				if ( 'sfa_settings' === $name && is_array( $value ) && ! isset( $value['skip_shortcodes'] ) ) {
					// The old default skipped sap_* pages; keep it for sites that never changed it.
					$value['skip_shortcodes'] = "sap_*\nwoocommerce_my_account\nwoocommerce_checkout\nwoocommerce_cart";
				}
				add_option( $new, $value, '', 'sitefaq_settings' === $new ? 'no' : 'yes' );
			}
			delete_option( $name );
		}

		$wpdb->update( $wpdb->posts, array( 'post_type' => 'sitefaq_faq' ), array( 'post_type' => 'sfa_faq' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->term_taxonomy, array( 'taxonomy' => 'sitefaq_faq_cat' ), array( 'taxonomy' => 'sfa_faq_cat' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $wpdb->postmeta, array( 'meta_key' => '_sitefaq_alt' ), array( 'meta_key' => '_sfa_alt' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery

		wp_clear_scheduled_hook( 'sfa_daily' );
		wp_cache_flush();
	}
}
