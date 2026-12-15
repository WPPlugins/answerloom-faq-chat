<?php
/**
 * Removes the plugin's tables and options when it is deleted from the Plugins screen.
 * FAQs (posts of type sitefaq_faq) are kept so they are not lost by accident.
 * Nothing is removed while the other edition (free / Pro) is still installed: they share the data.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$sitefaq_others = array( 'answerloom-faq-chat-pro/answerloom-faq-chat-pro.php', 'site-faq-assistant-pro/site-faq-assistant-pro.php' );
foreach ( $sitefaq_others as $sitefaq_other ) {
	if ( file_exists( WP_PLUGIN_DIR . '/' . $sitefaq_other ) ) {
		return;
	}
}

global $wpdb;
// Dropping the plugin's own tables is the point of uninstalling.
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sitefaq_index" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sitefaq_messages" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SchemaChange
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}sitefaq_conversations" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SchemaChange
$sitefaq_options = array( 'sitefaq_version', 'sitefaq_settings', 'sitefaq_needs_index', 'sitefaq_index_built', 'sitefaq_edition' );
foreach ( $sitefaq_options as $sitefaq_option ) {
	delete_option( $sitefaq_option );
}
wp_clear_scheduled_hook( 'sitefaq_daily' );
