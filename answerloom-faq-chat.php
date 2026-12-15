<?php
/**
 * Plugin Name:       Answerloom FAQ Chat
 * Description:       A chat assistant that answers visitors from your own FAQs, in English and Arabic. Refuses personal-record questions and logs every conversation so you can see which questions still need an answer. No AI needed.
 * Version:           1.16.4
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Develop Design
 * Author URI:        https://profiles.wordpress.org/developdesign2026/
 * Text Domain:       answerloom-faq-chat
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The free and Pro editions share the same code names and data: only one may run.
if ( defined( 'SITEFAQ_VERSION' ) ) {
	return;
}

define( 'SITEFAQ_VERSION', '1.16.4' );
define( 'SITEFAQ_EDITION', 'free' );
// Link to the Pro edition, shown on the Plugins screen ('' = no link).
define( 'SITEFAQ_PRO_URL', '' );
define( 'SITEFAQ_FILE', __FILE__ );
define( 'SITEFAQ_DIR', plugin_dir_path( __FILE__ ) );
define( 'SITEFAQ_URL', plugin_dir_url( __FILE__ ) );

require_once SITEFAQ_DIR . 'includes/class-sitefaq-settings.php';
require_once SITEFAQ_DIR . 'includes/class-sitefaq-install.php';
require_once SITEFAQ_DIR . 'includes/class-sitefaq-text.php';
require_once SITEFAQ_DIR . 'includes/class-sitefaq-faq.php';
require_once SITEFAQ_DIR . 'includes/class-sitefaq-index.php';
require_once SITEFAQ_DIR . 'includes/class-sitefaq-guard.php';
require_once SITEFAQ_DIR . 'includes/class-sitefaq-search.php';
require_once SITEFAQ_DIR . 'includes/class-sitefaq-log.php';
require_once SITEFAQ_DIR . 'includes/class-sitefaq-chat.php';

register_activation_hook( __FILE__, array( 'SITEFAQ_Install', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SITEFAQ_Install', 'deactivate' ) );

add_action( 'plugins_loaded', function () {
	if ( get_option( 'sitefaq_version' ) !== SITEFAQ_VERSION || get_option( 'sitefaq_edition' ) !== SITEFAQ_EDITION ) {
		SITEFAQ_Install::upgrade();
	}
	SITEFAQ_FAQ::init();
	SITEFAQ_Index::init();
	SITEFAQ_Log::init();
	SITEFAQ_Chat::init();
	if ( is_admin() ) {
		require_once SITEFAQ_DIR . 'includes/class-sitefaq-admin.php';
		SITEFAQ_Admin::init();
	}
} );
