<?php
/**
 * Admin screens: conversations, unanswered questions, content index (+ test), settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SITEFAQ_Admin {

	const CAP = 'manage_options';

	public static function init() {
		require_once SITEFAQ_DIR . 'includes/class-sitefaq-tables.php';
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_init', array( __CLASS__, 'bulk' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
		add_action( 'admin_post_sitefaq_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_sitefaq_rebuild', array( __CLASS__, 'rebuild' ) );
		add_action( 'admin_post_sitefaq_conv_delete', array( __CLASS__, 'conv_delete' ) );
		add_action( 'admin_post_sitefaq_msg_action', array( __CLASS__, 'msg_action' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SITEFAQ_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/** Suggested text for Settings → Privacy → Policy guide. */
	public static function privacy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$days = (int) SITEFAQ_Settings::get( 'log_days' );
		$text = '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested text for the chat assistant. Change it to match your settings.', 'answerloom-faq-chat' ) . '</p>'
			. '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'answerloom-faq-chat' ) . ' </strong>'
			. '<p>' . esc_html__( 'Our website has a chat assistant that answers questions from the content of this website. We keep a log of the questions you ask and the answers given, so we can improve our answers. We do not store your IP address; a one-way code made from it is used to tell visitors apart and to limit the number of questions per hour. Email addresses and long numbers in your questions are hidden in the log.', 'answerloom-faq-chat' ) . '</p>'
			. '<p>' . ( $days > 0
				/* translators: %d: number of days */
				? esc_html( sprintf( __( 'Conversations are deleted automatically after %d days.', 'answerloom-faq-chat' ), $days ) )
				: esc_html__( 'Conversations are kept until we delete them.', 'answerloom-faq-chat' ) ) . '</p>'
			. '';
		wp_add_privacy_policy_content( __( 'Answerloom FAQ Chat', 'answerloom-faq-chat' ), wp_kses_post( $text ) );
	}

	public static function date( $gmt ) {
		return $gmt ? get_date_from_gmt( $gmt, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '';
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=sitefaq-settings' ) ) . '">' . esc_html__( 'Settings', 'answerloom-faq-chat' ) . '</a>' );
		if ( '' !== SITEFAQ_PRO_URL ) {
			$links[] = '<a href="' . esc_url( SITEFAQ_PRO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Get Pro', 'answerloom-faq-chat' ) . '</a>';
		}
		return $links;
	}

	public static function menu() {
		add_menu_page( __( 'FAQ Assistant', 'answerloom-faq-chat' ), __( 'FAQ Assistant', 'answerloom-faq-chat' ), self::CAP, 'sitefaq', array( __CLASS__, 'page_conversations' ), 'dashicons-format-chat', 58 );
		add_submenu_page( 'sitefaq', __( 'Conversations', 'answerloom-faq-chat' ), __( 'Conversations', 'answerloom-faq-chat' ), self::CAP, 'sitefaq', array( __CLASS__, 'page_conversations' ), 0 );
		add_submenu_page( 'sitefaq', __( 'Unanswered questions', 'answerloom-faq-chat' ), self::unanswered_label(), self::CAP, 'sitefaq-unanswered', array( __CLASS__, 'page_unanswered' ), 2 );
		add_submenu_page( 'sitefaq', __( 'FAQ categories', 'answerloom-faq-chat' ), __( 'FAQ categories', 'answerloom-faq-chat' ), 'manage_categories', 'edit-tags.php?taxonomy=' . SITEFAQ_FAQ::TAX . '&post_type=' . SITEFAQ_FAQ::TYPE );
		add_submenu_page( 'sitefaq', __( 'Content index', 'answerloom-faq-chat' ), __( 'Content & test', 'answerloom-faq-chat' ), self::CAP, 'sitefaq-index', array( __CLASS__, 'page_index' ) );
		add_submenu_page( 'sitefaq', __( 'Settings', 'answerloom-faq-chat' ), __( 'Settings', 'answerloom-faq-chat' ), self::CAP, 'sitefaq-settings', array( __CLASS__, 'page_settings' ) );
	}

	private static function unanswered_label() {
		global $wpdb;
		$n     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sitefaq_messages WHERE role = 'visitor' AND (outcome = 'no_answer' OR helpful = 0) AND resolved = 0" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$label = __( 'Unanswered questions', 'answerloom-faq-chat' );
		return $n ? $label . ' <span class="awaiting-mod"><span class="pending-count">' . $n . '</span></span>' : $label;
	}

	public static function parent_file( $file ) {
		global $current_screen;
		if ( $current_screen && SITEFAQ_FAQ::TAX === $current_screen->taxonomy ) {
			return 'sitefaq';
		}
		return $file;
	}

	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( false !== strpos( $hook, 'sitefaq' ) || ( $screen && SITEFAQ_FAQ::TYPE === $screen->post_type ) ) {
			wp_enqueue_style( 'sitefaq-admin', SITEFAQ_URL . 'assets/admin.css', array(), SITEFAQ_VERSION );
		}
		if ( false !== strpos( $hook, 'sitefaq-index' ) || false !== strpos( $hook, 'sitefaq-settings' ) || ( false !== strpos( $hook, '_page_sitefaq' ) && isset( $_GET['view'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_enqueue_style( 'sitefaq-chat', SITEFAQ_URL . 'assets/chat.css', array(), SITEFAQ_VERSION );
		}
		if ( false !== strpos( $hook, 'sitefaq-settings' ) ) {
			$deps = array();
			wp_enqueue_script( 'sitefaq-admin', SITEFAQ_URL . 'assets/admin.js', $deps, SITEFAQ_VERSION, true );
			$data = array(
				'icons'      => SITEFAQ_Settings::icons(),
				'synDefault' => implode( "\n", SITEFAQ_Settings::default_synonyms() ),
				'synConfirm' => __( 'Replace the list with the starter list?', 'answerloom-faq-chat' ),
			);
			wp_localize_script( 'sitefaq-admin', 'SITEFAQ_ADMIN', $data );
		} elseif ( false !== strpos( $hook, 'sitefaq' ) ) {
			// Conversation screens: only the delete confirmation is needed.
			wp_enqueue_script( 'sitefaq-admin', SITEFAQ_URL . 'assets/admin.js', array(), SITEFAQ_VERSION, true );
		}
	}

	private static function guard() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'answerloom-faq-chat' ), 403 );
		}
	}

	public static function notices() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( get_option( 'sitefaq_needs_index' ) && 'sitefaq-index' !== $page ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'FAQ Assistant: the content index needs to be built before the assistant can answer.', 'answerloom-faq-chat' ) . ' <a class="button button-primary" href="' . esc_url( self::rebuild_url() ) . '">' . esc_html__( 'Build the index now', 'answerloom-faq-chat' ) . '</a></p></div>';
		}
		if ( 0 !== strpos( $page, 'sitefaq' ) || empty( $_GET['sitefaq_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$msgs = array(
			'saved'        => __( 'Settings saved.', 'answerloom-faq-chat' ),
			'saved_index'  => __( 'Settings saved. The content index was rebuilt with the new content settings.', 'answerloom-faq-chat' ),
			'built'        => __( 'The content index was rebuilt.', 'answerloom-faq-chat' ),
			'deleted'      => __( 'Deleted.', 'answerloom-faq-chat' ),
			'updated'      => __( 'Updated.', 'answerloom-faq-chat' ),
		);
		$key = sanitize_key( $_GET['sitefaq_msg'] ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $msgs[ $key ] ) ) {
			$cls = 'form_error' === $key ? 'notice-error' : 'notice-success';
			echo '<div class="notice ' . esc_attr( $cls ) . ' is-dismissible"><p>' . esc_html( $msgs[ $key ] ) . '</p></div>';
		}
	}

	private static function back( $page, $msg, array $extra = array() ) {
		wp_safe_redirect( add_query_arg( array_merge( array( 'page' => $page, 'sitefaq_msg' => $msg ), $extra ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ---------- Conversations ---------- */

	public static function page_conversations() {
		self::guard();
		$view = isset( $_GET['view'] ) ? absint( $_GET['view'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $view ) {
			self::conversation( $view );
			return;
		}
		$table = new SITEFAQ_Conversations_Table();
		$table->prepare_items();
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Conversations', 'answerloom-faq-chat' ) . '</h1>';
		self::summary();
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="sitefaq">';
		if ( isset( $_GET['status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<input type="hidden" name="status" value="' . esc_attr( sanitize_key( $_GET['status'] ) ) . '">'; // phpcs:ignore WordPress.Security.NonceVerification
		}
		$table->search_box( __( 'Search messages', 'answerloom-faq-chat' ), 'sitefaq-conv' );
		wp_nonce_field( 'bulk-sitefaq_conversations' );
		$table->display();
		echo '</form>';
		$days = (int) SITEFAQ_Settings::get( 'log_days' );
		/* translators: %d: days */
		echo '<p class="description">' . esc_html( $days > 0 ? sprintf( __( 'Conversations are deleted automatically %d days after their last message (Settings → Privacy & safety). No IP addresses are stored.', 'answerloom-faq-chat' ), $days ) : __( 'Conversations are kept until you delete them. No IP addresses are stored.', 'answerloom-faq-chat' ) ) . '</p>';
		echo '</div>';
	}

	private static function summary() {
		global $wpdb;
		$cut = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS convs, COALESCE(SUM(questions),0) AS q, COALESCE(SUM(answered),0) AS a, COALESCE(SUM(unanswered),0) AS u, COALESCE(SUM(blocked),0) AS b FROM {$wpdb->prefix}sitefaq_conversations WHERE started_at >= %s", $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rate = $row->q ? round( 100 * $row->a / max( 1, $row->q - $row->b ) ) : 0;
		$kpis = array(
			__( 'Conversations', 'answerloom-faq-chat' )            => (int) $row->convs,
			__( 'Questions', 'answerloom-faq-chat' )                => (int) $row->q,
			__( 'Answered', 'answerloom-faq-chat' )                 => (int) $row->a . ( $row->q ? ' (' . $rate . '%)' : '' ),
			__( 'Not answered', 'answerloom-faq-chat' )             => (int) $row->u,
			__( 'Personal-data questions', 'answerloom-faq-chat' )  => (int) $row->b,
		);
		echo '<div class="sitefaq-kpis" aria-label="' . esc_attr__( 'Last 30 days', 'answerloom-faq-chat' ) . '"><span class="sitefaq-kpi-title">' . esc_html__( 'Last 30 days', 'answerloom-faq-chat' ) . '</span>';
		foreach ( $kpis as $label => $value ) {
			echo '<div class="sitefaq-kpi"><strong>' . esc_html( $value ) . '</strong><span>' . esc_html( $label ) . '</span></div>';
		}
		echo '</div>';
	}

	private static function conversation( $id ) {
		$conv = SITEFAQ_Log::get_by_id( $id );
		echo '<div class="wrap"><h1>' . esc_html__( 'Conversation', 'answerloom-faq-chat' ) . '</h1>';
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=sitefaq' ) ) . '">&larr; ' . esc_html__( 'All conversations', 'answerloom-faq-chat' ) . '</a></p>';
		if ( ! $conv ) {
			echo '<p>' . esc_html__( 'This conversation does not exist (it may have been deleted).', 'answerloom-faq-chat' ) . '</p></div>';
			return;
		}
		$who = esc_html__( 'Guest', 'answerloom-faq-chat' );
		if ( $conv->user_id ) {
			$u   = get_userdata( $conv->user_id );
			$who = $u ? esc_html( $u->display_name ) : $who;
		}
		echo '<table class="widefat striped sitefaq-meta"><tbody>';
		echo '<tr><th>' . esc_html__( 'Started', 'answerloom-faq-chat' ) . '</th><td>' . esc_html( self::date( $conv->started_at ) ) . '</td><th>' . esc_html__( 'Last message', 'answerloom-faq-chat' ) . '</th><td>' . esc_html( self::date( $conv->last_at ) ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Visitor', 'answerloom-faq-chat' ) . '</th><td>' . $who . ' <code>' . esc_html( substr( $conv->visitor, 0, 6 ) ) . '</code></td><th>' . esc_html__( 'Page', 'answerloom-faq-chat' ) . '</th><td>' . ( $conv->page_url ? '<a href="' . esc_url( $conv->page_url ) . '" target="_blank" rel="noopener">' . esc_html( $conv->page_url ) . '</a>' : '—' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
		/* translators: 1: questions, 2: answered, 3: not answered, 4: personal-data */
		echo '<tr><th>' . esc_html__( 'Questions', 'answerloom-faq-chat' ) . '</th><td>' . esc_html( sprintf( __( '%1$d asked · %2$d answered · %3$d not answered · %4$d personal-data', 'answerloom-faq-chat' ), $conv->questions, $conv->answered, $conv->unanswered, $conv->blocked ) ) . '</td>';
		echo '<th></th><td></td>';
		echo '</tr>';
		echo '</tbody></table>';

		echo '<div class="sitefaq-widget sitefaq-transcript"><div class="sitefaq-msgs">';
		foreach ( SITEFAQ_Log::messages( $conv->id, 500 ) as $m ) {
			$time = esc_html( get_date_from_gmt( $m->created_at, get_option( 'time_format' ) ) );
			if ( 'system' === $m->role ) {
				echo '<div class="sitefaq-system" id="m' . (int) $m->id . '">' . esc_html( $m->body ) . ' · ' . $time . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput
				continue;
			}
			$tags = array();
			if ( 'visitor' === $m->role ) {
				$labels = array(
					'answered'  => __( 'Answered', 'answerloom-faq-chat' ),
					'no_answer' => __( 'No answer found', 'answerloom-faq-chat' ),
					'blocked'   => __( 'Personal-data question – not answered', 'answerloom-faq-chat' ),
					'greeting'  => __( 'Greeting', 'answerloom-faq-chat' ),
					'thanks'    => __( 'Thanks', 'answerloom-faq-chat' ),
				);
				if ( isset( $labels[ $m->outcome ] ) ) {
					$tags[] = $labels[ $m->outcome ] . ( null !== $m->score && in_array( $m->outcome, array( 'answered', 'no_answer' ), true ) ? ' · ' . (int) $m->score . '%' : '' );
				}
				if ( '0' === (string) $m->helpful ) {
					$tags[] = __( 'Visitor: not helpful', 'answerloom-faq-chat' );
				} elseif ( '1' === (string) $m->helpful ) {
					$tags[] = __( 'Visitor: helpful', 'answerloom-faq-chat' );
				}
				if ( $m->resolved ) {
					$tags[] = __( 'Done', 'answerloom-faq-chat' );
				}
				echo '<div class="sitefaq-msg sitefaq-visitor" id="m' . (int) $m->id . '"><div class="sitefaq-bubble">' . esc_html( $m->body ) . '</div><div class="sitefaq-msg-meta">' . $time . ( $tags ? ' · ' . esc_html( implode( ' · ', $tags ) ) : '' ) . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			} else {
				$src = array();
				foreach ( array_filter( array_map( 'intval', explode( ',', $m->sources ) ) ) as $pid ) {
					$link  = get_edit_post_link( $pid );
					$src[] = $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( get_the_title( $pid ) ) . '</a>' : esc_html( '#' . $pid );
				}
				$meta = $time . ( 'ai' === $m->outcome ? ' · AI' : '' ) . ( $src ? ' · ' . esc_html__( 'Source:', 'answerloom-faq-chat' ) . ' ' . implode( ', ', $src ) : '' );
				echo '<div class="sitefaq-msg sitefaq-bot" id="m' . (int) $m->id . '"><div class="sitefaq-bubble">' . wp_kses_post( $m->body ) . '</div><div class="sitefaq-msg-meta">' . $meta . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
			}
		}
		echo '</div></div>';
		$del = wp_nonce_url( admin_url( 'admin-post.php?action=sitefaq_conv_delete&id=' . (int) $conv->id ), 'sitefaq_conv_delete_' . (int) $conv->id );
		echo '<p><a class="button button-link-delete" href="' . esc_url( $del ) . '" data-sitefaq-confirm="' . esc_attr__( 'Delete this conversation?', 'answerloom-faq-chat' ) . '">' . esc_html__( 'Delete this conversation', 'answerloom-faq-chat' ) . '</a></p>';
		echo '</div>';
	}

	public static function conv_delete() {
		self::guard();
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'sitefaq_conv_delete_' . $id );
		SITEFAQ_Log::delete_conversations( array( $id ) );
		self::back( 'sitefaq', 'deleted' );
	}

	/* ---------- Unanswered ---------- */

	public static function page_unanswered() {
		self::guard();
		$table = new SITEFAQ_Unanswered_Table();
		$table->prepare_items();
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Unanswered questions', 'answerloom-faq-chat' ) . '</h1>';
		echo '<a class="page-title-action" href="' . esc_url( admin_url( 'post-new.php?post_type=' . SITEFAQ_FAQ::TYPE ) ) . '">' . esc_html__( 'Add FAQ', 'answerloom-faq-chat' ) . '</a>';
		echo '<p>' . esc_html__( 'Questions the assistant could not answer, or whose answer the visitor marked as not helpful. Turn them into FAQs ("Create FAQ") so the assistant can answer next time, then mark them as done.', 'answerloom-faq-chat' ) . '</p>';
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="sitefaq-unanswered"><input type="hidden" name="status" value="' . esc_attr( $table->view() ) . '">';
		$table->search_box( __( 'Search questions', 'answerloom-faq-chat' ), 'sitefaq-q' );
		wp_nonce_field( 'bulk-sitefaq_questions' );
		$table->display();
		echo '</form></div>';
	}

	public static function msg_action() {
		self::guard();
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'sitefaq_msg_' . $id );
		$op = isset( $_GET['op'] ) ? sanitize_key( $_GET['op'] ) : '';
		SITEFAQ_Log::resolve( array( $id ), 'reopen' === $op ? 0 : 1 );
		self::back( 'sitefaq-unanswered', 'updated', array( 'status' => 'reopen' === $op ? 'done' : 'todo' ) );
	}

	/** Bulk actions of both lists (GET forms, nonce checked). */
	public static function bulk() {
		$page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $page, array( 'sitefaq', 'sitefaq-unanswered' ), true ) || empty( $_GET['ids'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$action = isset( $_GET['action'] ) && '-1' !== $_GET['action'] ? sanitize_key( $_GET['action'] ) : ( isset( $_GET['action2'] ) ? sanitize_key( $_GET['action2'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $action || '-1' === $action ) {
			return;
		}
		self::guard();
		check_admin_referer( 'sitefaq' === $page ? 'bulk-sitefaq_conversations' : 'bulk-sitefaq_questions' );
		$ids    = array_map( 'absint', (array) wp_unslash( $_GET['ids'] ) );
		$status = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : '';
		if ( 'sitefaq' === $page && 'delete' === $action ) {
			SITEFAQ_Log::delete_conversations( $ids );
			self::back( 'sitefaq', 'deleted', array( 'status' => $status ) );
		}
		if ( 'sitefaq-unanswered' === $page ) {
			if ( 'delete' === $action ) {
				SITEFAQ_Log::delete_messages( $ids );
				self::back( 'sitefaq-unanswered', 'deleted', array( 'status' => $status ) );
			}
			if ( 'resolve' === $action || 'reopen' === $action ) {
				SITEFAQ_Log::resolve( $ids, 'reopen' === $action ? 0 : 1 );
				self::back( 'sitefaq-unanswered', 'updated', array( 'status' => $status ) );
			}
		}
	}

	/* ---------- Content index + test ---------- */

	private static function rebuild_url( $offset = 0, $from = '' ) {
		$args = array( 'action' => 'sitefaq_rebuild', 'offset' => (int) $offset, '_wpnonce' => wp_create_nonce( 'sitefaq_rebuild' ) );
		if ( $from ) {
			$args['from'] = $from;
		}
		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	public static function rebuild() {
		self::guard();
		check_admin_referer( 'sitefaq_rebuild' );
		$offset = isset( $_GET['offset'] ) ? absint( $_GET['offset'] ) : 0;
		$from   = isset( $_GET['from'] ) ? sanitize_key( $_GET['from'] ) : '';
		list( $done, $next ) = SITEFAQ_Index::rebuild_step( $offset );
		if ( ! $done ) {
			wp_safe_redirect( self::rebuild_url( $next, $from ) );
			exit;
		}
		if ( 'settings' === $from ) {
			self::back( 'sitefaq-settings', 'saved_index', array( 'tab' => 'content' ) );
		}
		self::back( 'sitefaq-index', 'built' );
	}

	public static function page_index() {
		self::guard();
		$labels = array( 'faq' => __( 'FAQs', 'answerloom-faq-chat' ), 'page' => __( 'Pages', 'answerloom-faq-chat' ), 'post' => __( 'Posts', 'answerloom-faq-chat' ) );
		echo '<div class="wrap"><h1>' . esc_html__( 'Content & test', 'answerloom-faq-chat' ) . '</h1>';
		echo '<div class="sitefaq-cols"><div class="sitefaq-col">';
		echo '<h2>' . esc_html__( 'Content the assistant uses', 'answerloom-faq-chat' ) . '</h2>';
		echo '<p>' . esc_html__( 'The assistant answers only from your published FAQs. It updates by itself when you publish, edit or delete an FAQ.', 'answerloom-faq-chat' ) . '</p>';
		$stats = SITEFAQ_Index::stats();
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Content', 'answerloom-faq-chat' ) . '</th><th>' . esc_html__( 'Items', 'answerloom-faq-chat' ) . '</th><th>' . esc_html__( 'Passages', 'answerloom-faq-chat' ) . '</th></tr></thead><tbody>';
		if ( ! $stats ) {
			echo '<tr><td colspan="3">' . esc_html__( 'Nothing indexed yet.', 'answerloom-faq-chat' ) . '</td></tr>';
		}
		foreach ( $stats as $s ) {
			$obj  = get_post_type_object( 'faq' === $s['kind'] ? SITEFAQ_FAQ::TYPE : $s['kind'] );
			$name = isset( $labels[ $s['kind'] ] ) ? $labels[ $s['kind'] ] : ( $obj ? $obj->labels->name : $s['kind'] );
			echo '<tr><td>' . esc_html( $name ) . '</td><td>' . (int) $s['items'] . '</td><td>' . (int) $s['passages'] . '</td></tr>';
		}
		echo '</tbody></table>';
		$built = get_option( 'sitefaq_index_built' );
		/* translators: %s: date */
		echo '<p>' . ( $built ? esc_html( sprintf( __( 'Last full rebuild: %s', 'answerloom-faq-chat' ), self::date( $built ) ) ) . ' ' : '' ) . '<a class="button" href="' . esc_url( self::rebuild_url() ) . '">' . esc_html__( 'Rebuild the index', 'answerloom-faq-chat' ) . '</a></p>';

		echo '</div><div class="sitefaq-col">';

		// Test box (nothing is logged).
		$q = isset( $_GET['sitefaq_test'] ) ? sanitize_textarea_field( wp_unslash( $_GET['sitefaq_test'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<h2>' . esc_html__( 'Test the assistant', 'answerloom-faq-chat' ) . '</h2>';
		echo '<form method="get"><input type="hidden" name="page" value="sitefaq-index"><p><textarea name="sitefaq_test" rows="2" class="large-text" placeholder="' . esc_attr__( 'Type a question as a visitor would…', 'answerloom-faq-chat' ) . '">' . esc_textarea( $q ) . '</textarea></p><p><button class="button button-primary">' . esc_html__( 'Test', 'answerloom-faq-chat' ) . '</button> <span class="description">' . esc_html__( 'Tests are not saved in the conversation log.', 'answerloom-faq-chat' ) . '</span></p></form>';
		if ( '' !== $q ) {
			self::test_result( $q );
		}
		echo '</div></div></div>';
	}

	private static function test_result( $q ) {
		$lang   = SITEFAQ_Text::is_arabic( $q ) ? 'ar' : 'en';
		$reason = SITEFAQ_Guard::check( $q );
		echo '<div class="sitefaq-test">';
		if ( '' !== $reason ) {
			$why = array(
				'phrase'     => __( 'it contains a blocked phrase', 'answerloom-faq-chat' ),
				'topic'      => __( 'it asks about a personal record (topic + "my/his/…")', 'answerloom-faq-chat' ),
				'identifier' => __( 'it contains an email address or an ID number', 'answerloom-faq-chat' ),
			);
			/* translators: %s: reason */
			echo '<p><span class="sitefaq-badge sitefaq-block">' . esc_html__( 'Not answered', 'answerloom-faq-chat' ) . '</span> ' . esc_html( sprintf( __( 'Personal-data question: %s.', 'answerloom-faq-chat' ), $why[ $reason ] ) ) . '</p>';
			echo '<div class="sitefaq-widget"><div class="sitefaq-msg sitefaq-bot"><div class="sitefaq-bubble"><p>' . esc_html( SITEFAQ_Settings::text( 'blocked', $lang ) ) . '</p></div></div></div></div>';
			return;
		}
		$talk = SITEFAQ_Chat::small_talk( $q );
		if ( '' !== $talk ) {
			echo '<p><span class="sitefaq-badge sitefaq-ok">' . esc_html( 'thanks' === $talk ? __( 'Thanks', 'answerloom-faq-chat' ) : __( 'Greeting', 'answerloom-faq-chat' ) ) . '</span></p>';
			echo '<div class="sitefaq-widget"><div class="sitefaq-msg sitefaq-bot"><div class="sitefaq-bubble"><p>' . esc_html( SITEFAQ_Settings::text( 'thanks' === $talk ? 'thanks' : 'welcome', $lang ) ) . '</p></div></div></div></div>';
			return;
		}
		$res = SITEFAQ_Search::answer( $q );
		/* translators: 1: search terms, 2: minimum match */
		$words = array();
		foreach ( SITEFAQ_Text::terms( $q ) as $t ) {
			$more    = array_slice( SITEFAQ_Text::variants( $t ), 1 );
			$words[] = $t . ( $more ? ' (+ ' . implode( ', ', $more ) . ')' : '' );
		}
		/* translators: 1: search words with their synonyms, 2: percent */
		echo '<p class="description">' . esc_html( sprintf( __( 'Search words: %1$s · minimum match to answer: %2$d%%', 'answerloom-faq-chat' ), implode( ' · ', $words ), (int) SITEFAQ_Settings::get( 'min_match' ) ) ) . '</p>';
		if ( 'answer' === $res['type'] ) {
			echo '<p><span class="sitefaq-badge sitefaq-ok">' . esc_html__( 'Answered', 'answerloom-faq-chat' ) . '</span></p>';
			echo '<div class="sitefaq-widget"><div class="sitefaq-msg sitefaq-bot"><div class="sitefaq-bubble">' . wp_kses_post( $res['html'] ) . '</div></div></div>';
		} else {
			echo '<p><span class="sitefaq-badge sitefaq-warn">' . esc_html__( 'No answer', 'answerloom-faq-chat' ) . '</span> ' . esc_html__( 'The visitor would get the "no answer" message.', 'answerloom-faq-chat' ) . '</p>';
		}
		if ( $res['passages'] ) {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Best matches', 'answerloom-faq-chat' ) . '</th><th>' . esc_html__( 'Match', 'answerloom-faq-chat' ) . '</th><th>' . esc_html__( 'Rank', 'answerloom-faq-chat' ) . '</th></tr></thead><tbody>';
			foreach ( $res['passages'] as $p ) {
				echo '<tr><td><a href="' . esc_url( get_edit_post_link( $p['post_id'] ) ) . '">' . esc_html( get_the_title( $p['post_id'] ) ) . '</a>' . ( '' !== $p['heading'] ? ' › ' . esc_html( $p['heading'] ) : '' ) . ' <span class="description">(' . esc_html( $p['kind'] ) . ')</span></td><td>' . (int) round( $p['coverage'] * 100 ) . '%</td><td>' . esc_html( number_format_i18n( $p['rank'], 2 ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/* ---------- Settings ---------- */

	private static function tabs() {
		return array(
			'general'    => __( 'General', 'answerloom-faq-chat' ),
			'appearance' => __( 'Appearance', 'answerloom-faq-chat' ),
			'content' => __( 'Content', 'answerloom-faq-chat' ),
			'privacy' => __( 'Privacy & safety', 'answerloom-faq-chat' ),
		);
	}

	public static function page_settings() {
		self::guard();
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'general';
		$s    = SITEFAQ_Settings::all();
		echo '<div class="wrap"><h1>' . esc_html__( 'FAQ Assistant settings', 'answerloom-faq-chat' ) . '</h1><nav class="nav-tab-wrapper">';
		foreach ( $tabs as $k => $label ) {
			echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( admin_url( 'admin.php?page=sitefaq-settings&tab=' . $k ) ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sitefaq_save_settings"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		wp_nonce_field( 'sitefaq_settings' );
		echo '<table class="form-table" role="presentation"><tbody>';
		call_user_func( array( __CLASS__, 'tab_' . $tab ), $s );
		echo '</tbody></table>';
		submit_button();
		echo '</form>';
		echo '</div>';
	}

	private static function row( $label, $html, $help = '', $for = '' ) {
		echo '<tr><th scope="row">' . ( $for ? '<label for="' . esc_attr( $for ) . '">' . esc_html( $label ) . '</label>' : esc_html( $label ) ) . '</th><td>' . $html . ( $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private static function textarea( $name, $value, $rows = 3, $dir = '' ) {
		return '<textarea id="sitefaq_' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" rows="' . (int) $rows . '" class="large-text"' . ( $dir ? ' dir="' . esc_attr( $dir ) . '"' : '' ) . '>' . esc_textarea( $value ) . '</textarea>';
	}

	/** Checkbox list with "Select all / Select none" and a filter box. $items = id => label. */
	private static function checklist( $name, array $items, $selected ) {
		$selected = array_map( 'intval', (array) $selected );
		if ( ! $items ) {
			return '<em>' . esc_html__( 'Nothing to choose yet.', 'answerloom-faq-chat' ) . '</em>';
		}
		$html  = '<div class="sitefaq-checklist-wrap">';
		$html .= '<div class="sitefaq-checklist-tools"><button type="button" class="button-link sitefaq-all">' . esc_html__( 'Select all', 'answerloom-faq-chat' ) . '</button> | <button type="button" class="button-link sitefaq-none">' . esc_html__( 'Select none', 'answerloom-faq-chat' ) . '</button>';
		if ( count( $items ) > 8 ) {
			$html .= ' <input type="search" class="sitefaq-filter" placeholder="' . esc_attr__( 'Filter…', 'answerloom-faq-chat' ) . '" aria-label="' . esc_attr__( 'Filter the list', 'answerloom-faq-chat' ) . '">';
		}
		$html .= ' <span class="sitefaq-count description"></span></div><div class="sitefaq-checklist">';
		foreach ( $items as $id => $label ) {
			$html .= '<label><input type="checkbox" name="' . esc_attr( $name ) . '[]" value="' . (int) $id . '" ' . checked( in_array( (int) $id, $selected, true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		return $html . '</div></div>';
	}


	/** Taxonomies (built-in or custom) used by the chosen content types. */
	public static function term_taxonomies( $types ) {
		$out = array();
		foreach ( (array) $types as $type ) {
			foreach ( get_object_taxonomies( $type, 'objects' ) as $tax ) {
				if ( $tax->show_ui && ! in_array( $tax->name, array( 'post_format', 'wp_pattern_category' ), true ) ) {
					$out[ $tax->name ] = $tax;
				}
			}
		}
		return $out;
	}

	private static function page_items() {
		$items = array();
		foreach ( get_pages( array( 'sort_column' => 'post_title' ) ) as $p ) {
			$items[ $p->ID ] = '' !== $p->post_title ? $p->post_title : '#' . $p->ID;
		}
		return $items;
	}

	private static function page_select( $name, $value, $none ) {
		return wp_dropdown_pages( array( 'name' => esc_attr( $name ), 'id' => esc_attr( 'sitefaq_' . $name ), 'selected' => (int) $value, 'show_option_none' => esc_html( $none ), 'option_none_value' => 0, 'echo' => 0 ) );
	}

	private static function tab_general( $s ) {
		self::row( __( 'Assistant', 'answerloom-faq-chat' ), '<label><input type="checkbox" name="enabled" value="1" ' . checked( $s['enabled'], 1, false ) . '> ' . esc_html__( 'Turned on', 'answerloom-faq-chat' ) . '</label>' );
		self::row( __( 'Title', 'answerloom-faq-chat' ), '<input id="sitefaq_title" type="text" name="title" class="regular-text" value="' . esc_attr( $s['title'] ) . '">', '', 'sitefaq_title' );
		$opts = array(
			'all'   => __( 'On every page (floating button)', 'answerloom-faq-chat' ),
			'pages' => __( 'Only on the pages chosen below', 'answerloom-faq-chat' ),
		);
		$html = '';
		foreach ( $opts as $k => $label ) {
			$html .= '<label><input type="radio" name="show_on" value="' . esc_attr( $k ) . '" ' . checked( $s['show_on'], $k, false ) . '> ' . esc_html( $label ) . '</label><br>';
		}
		self::row( __( 'Show the chat', 'answerloom-faq-chat' ), $html );
		self::row( __( 'Pages', 'answerloom-faq-chat' ), self::checklist( 'show_pages', self::page_items(), $s['show_pages'] ) );
		self::row( __( 'Position', 'answerloom-faq-chat' ), '<select name="position"><option value="right" ' . selected( $s['position'], 'right', false ) . '>' . esc_html__( 'Bottom right', 'answerloom-faq-chat' ) . '</option><option value="left" ' . selected( $s['position'], 'left', false ) . '>' . esc_html__( 'Bottom left', 'answerloom-faq-chat' ) . '</option></select>', __( 'On right-to-left (Arabic) sites the sides are swapped automatically.', 'answerloom-faq-chat' ) );
		self::row( __( 'Colors', 'answerloom-faq-chat' ), '<a href="' . esc_url( admin_url( 'admin.php?page=sitefaq-settings&tab=appearance' ) ) . '">' . esc_html__( 'Appearance tab', 'answerloom-faq-chat' ) . ' &rarr;</a>' );
		echo '<tr><th colspan="2"><h2>' . esc_html__( 'Starter questions', 'answerloom-faq-chat' ) . '</h2></th></tr>';
		self::row( __( 'Starter questions – English', 'answerloom-faq-chat' ), self::textarea( 'starters_en', $s['starters_en'], 4, 'ltr' ), __( 'One question per line, shown as buttons under the welcome message. Leave empty to use your first FAQs instead.', 'answerloom-faq-chat' ), 'sitefaq_starters_en' );
		self::row( __( 'Starter questions – العربية', 'answerloom-faq-chat' ), self::textarea( 'starters_ar', $s['starters_ar'], 4, 'rtl' ), __( 'Used when the site language is Arabic. Leave empty to use the English list / FAQs.', 'answerloom-faq-chat' ), 'sitefaq_starters_ar' );
		self::row( __( 'When the list is empty', 'answerloom-faq-chat' ), '<input id="sitefaq_suggested" type="number" min="0" max="8" name="suggested" value="' . (int) $s['suggested'] . '" class="small-text"> ' . esc_html__( 'FAQs', 'answerloom-faq-chat' ), __( 'How many FAQs to offer instead (the first FAQs by their Order number). 0 = none.', 'answerloom-faq-chat' ), 'sitefaq_suggested' );
		self::row(
			__( '"Different question" button', 'answerloom-faq-chat' ),
			'<label><input type="checkbox" name="different_btn" value="1" ' . checked( $s['different_btn'], 1, false ) . '> ' . esc_html__( 'Show it after the starter questions (it puts the cursor in the question box)', 'answerloom-faq-chat' ) . '</label><br>'
			. '<input type="text" name="different_en" class="regular-text" dir="ltr" value="' . esc_attr( $s['different_en'] ) . '" aria-label="' . esc_attr__( 'Button text – English', 'answerloom-faq-chat' ) . '"> '
			. '<input type="text" name="different_ar" class="regular-text" dir="rtl" value="' . esc_attr( $s['different_ar'] ) . '" aria-label="' . esc_attr__( 'Button text – Arabic', 'answerloom-faq-chat' ) . '">'
		);
		$teaser_help = __( 'The welcome message and the starter questions appear above the chat icon. A visitor who closes them with × does not see them again in that browser session.', 'answerloom-faq-chat' );
		self::row(
			__( 'Above the icon', 'answerloom-faq-chat' ),
			'<label>' . esc_html__( 'Appears after', 'answerloom-faq-chat' ) . ' <input type="number" min="0" max="120" name="teaser_delay" value="' . (int) $s['teaser_delay'] . '" class="small-text"> ' . esc_html__( 'seconds', 'answerloom-faq-chat' ) . '</label>',
			$teaser_help
		);
		echo '<tr><th colspan="2"><h2>' . esc_html__( 'Messages', 'answerloom-faq-chat' ) . '</h2><p class="description" style="font-weight:normal">' . esc_html__( 'The assistant replies in Arabic when the question is written in Arabic, otherwise in English.', 'answerloom-faq-chat' ) . '</p></th></tr>';
		foreach ( array(
			'welcome'  => __( 'Welcome message', 'answerloom-faq-chat' ),
			'noanswer' => __( 'When there is no answer', 'answerloom-faq-chat' ),
			'blocked'  => __( 'Personal-data question', 'answerloom-faq-chat' ),
			'thanks'   => __( 'Reply to "thank you"', 'answerloom-faq-chat' ),
		) as $k => $label ) {
			self::row( $label . ' – English', self::textarea( $k . '_en', $s[ $k . '_en' ], 2, 'ltr' ), '', 'sitefaq_' . $k . '_en' );
			self::row( $label . ' – العربية', self::textarea( $k . '_ar', $s[ $k . '_ar' ], 2, 'rtl' ), '', 'sitefaq_' . $k . '_ar' );
		}
	}

	private static function tab_appearance( $s ) {
		$themes = SITEFAQ_Settings::themes();
		$fields = SITEFAQ_Settings::color_fields();
		$cur    = isset( $themes[ $s['theme'] ] ) || 'custom' === $s['theme'] ? $s['theme'] : 'custom';
		// Older sites: show the colors they really use (visitor bubbles followed the main color).
		$saved = get_option( SITEFAQ_Settings::OPTION, array() );
		if ( is_array( $saved ) && isset( $saved['color'] ) && ! isset( $saved['color_visitor_bg'] ) ) {
			$s['color_visitor_bg'] = $s['color'];
			$cur                   = 'custom';
		}

		$html = '<div class="sitefaq-themes" role="radiogroup">';
		foreach ( $themes as $key => $t ) {
			$html .= '<label class="sitefaq-theme"><input type="radio" name="theme" value="' . esc_attr( $key ) . '" ' . checked( $cur, $key, false ) . ' data-colors="' . esc_attr( wp_json_encode( array_intersect_key( $t, $fields ) ) ) . '">'
				. '<span class="sitefaq-swatches"><i style="background:' . esc_attr( $t['color'] ) . '"></i><i style="background:' . esc_attr( $t['color_chat'] ) . '"></i><i style="background:' . esc_attr( $t['color_bot_bg'] ) . '"></i><i style="background:' . esc_attr( $t['color_visitor_bg'] ) . '"></i></span>'
				. '<span>' . esc_html( $t['label'] ) . '</span></label>';
		}
		$html .= '</div>';
		self::row( __( 'Theme', 'answerloom-faq-chat' ), $html );

		$inputs = '<div class="sitefaq-appearance"><div class="sitefaq-colors">';
		$inputs .= '</div><div class="sitefaq-preview-wrap"><p class="sitefaq-preview-title">' . esc_html__( 'Preview', 'answerloom-faq-chat' ) . '</p>' . self::preview_markup( $s ) . '</div></div>';
		self::row( __( 'Preview', 'answerloom-faq-chat' ), $inputs );

		// Chat icon.
		echo '<tr><th colspan="2"><h2 id="sitefaq-icon-settings">' . esc_html__( 'Chat icon', 'answerloom-faq-chat' ) . '</h2></th></tr>';
		$icons = SITEFAQ_Settings::icons();
		$html  = '<div class="sitefaq-icon-choices" role="radiogroup">';
		foreach ( $icons as $key => $ic ) {
			$html .= '<label class="sitefaq-icon-choice" title="' . esc_attr( $ic[0] ) . '"><input type="radio" name="icon" value="' . esc_attr( $key ) . '" ' . checked( $s['icon'], $key, false ) . '><span class="sitefaq-icon-tile"><svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><path fill="currentColor" d="' . esc_attr( $ic[1] ) . '"/></svg></span><span>' . esc_html( $ic[0] ) . '</span></label>';
		}
		self::row( __( 'Icon', 'answerloom-faq-chat' ), $html . '</div>' );

		$sizes = array( 's' => __( 'Small', 'answerloom-faq-chat' ), 'm' => __( 'Medium', 'answerloom-faq-chat' ), 'l' => __( 'Large', 'answerloom-faq-chat' ) );
		$sel   = '<select name="icon_size" id="sitefaq_icon_size">';
		foreach ( $sizes as $k => $label ) {
			$sel .= '<option value="' . esc_attr( $k ) . '" ' . selected( $s['icon_size'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		self::row( __( 'Icon size', 'answerloom-faq-chat' ), $sel . '</select>', '', 'sitefaq_icon_size' );

		self::row(
			__( 'Text next to the icon', 'answerloom-faq-chat' ),
			'<input type="text" name="icon_label_en" id="sitefaq_icon_label_en" class="regular-text" dir="ltr" maxlength="40" value="' . esc_attr( $s['icon_label_en'] ) . '" placeholder="' . esc_attr__( 'e.g. Need help?', 'answerloom-faq-chat' ) . '" aria-label="' . esc_attr__( 'Text next to the icon – English', 'answerloom-faq-chat' ) . '"> '
			. '<input type="text" name="icon_label_ar" class="regular-text" dir="rtl" maxlength="40" value="' . esc_attr( $s['icon_label_ar'] ) . '" placeholder="مثال: تحتاج مساعدة؟" aria-label="' . esc_attr__( 'Text next to the icon – Arabic', 'answerloom-faq-chat' ) . '">',
			__( 'Optional. English / Arabic (used when the site language is Arabic). Empty = icon only.', 'answerloom-faq-chat' )
		);

		$fx   = array(
			'none'   => __( 'None', 'answerloom-faq-chat' ),
			'pulse'  => __( 'Pulse (a soft ring around the icon)', 'answerloom-faq-chat' ),
			'bounce' => __( 'Bounce (the icon jumps twice)', 'answerloom-faq-chat' ),
		);
		$html = '';
		foreach ( $fx as $k => $label ) {
			$html .= '<label><input type="radio" name="icon_effect" value="' . esc_attr( $k ) . '" ' . checked( $s['icon_effect'], $k, false ) . '> ' . esc_html( $label ) . '</label><br>';
		}
		$html .= '<button type="button" class="button-link" id="sitefaq_fx_try">' . esc_html__( 'Try it in the preview', 'answerloom-faq-chat' ) . '</button>';
		self::row( __( 'Attention effect', 'answerloom-faq-chat' ), $html, __( 'Plays once when the greeting/questions pop up (or a few seconds after the page opens). Not played for visitors who prefer reduced motion.', 'answerloom-faq-chat' ) );


		// Text.
		echo '<tr><th colspan="2"><h2>' . esc_html__( 'Text', 'answerloom-faq-chat' ) . '</h2></th></tr>';
		$fonts    = SITEFAQ_Settings::fonts();
		$cur_font = isset( $fonts[ $s['font'] ] ) ? $s['font'] : 'site'; // A font removed in 1.15.0 falls back to the website's font.
		$html     = '<div class="sitefaq-fonts" role="radiogroup">';
		foreach ( $fonts as $k => $fo ) {
			$html .= '<label class="sitefaq-font-choice"><input type="radio" name="font" value="' . esc_attr( $k ) . '" ' . checked( $cur_font, $k, false ) . ' data-css="' . esc_attr( $fo['css'] ) . '">'
				. '<span class="sitefaq-font-sample" style="font-family:' . esc_attr( 'inherit' === $fo['css'] ? 'inherit' : $fo['css'] ) . '">Aa أهلاً</span>'
				. '<span class="sitefaq-font-name">' . esc_html( $fo['label'] ) . '</span><span class="description">' . esc_html( $fo['note'] ) . '</span></label>';
		}
		$html .= '</div>';
		self::row(
			__( 'Font', 'answerloom-faq-chat' ),
			$html,
			__( 'Fonts are never downloaded from other websites. "The website\'s font" in the admin preview shows the admin font, not your theme\'s.', 'answerloom-faq-chat' )
		);
		$html = '';
		foreach ( SITEFAQ_Settings::text_sizes() as $k => $z ) {
			$html .= '<label><input type="radio" name="text_size" value="' . esc_attr( $k ) . '" ' . checked( $s['text_size'], $k, false ) . ' data-px="' . esc_attr( $z['px'] ) . '"> ' . esc_html( $z['label'] ) . ' <span class="description">(' . esc_html( $z['px'] ) . ' px)</span></label><br>';
		}
		self::row( __( 'Text size', 'answerloom-faq-chat' ), $html, __( 'All the text in the chat (messages, buttons, pop-up) grows or shrinks together.', 'answerloom-faq-chat' ) );

	}

	/** Static copy of the chat (same CSS as the site) for the live preview. */
	private static function preview_markup( $s ) {
		$s['_preview'] = 1;
		$title         = (string) $s['title'];
		ob_start();
		?>
		<div class="sitefaq-widget sitefaq-preview <?php echo esc_attr( SITEFAQ_Chat::icon_classes( $s ) . ' ' . SITEFAQ_Chat::q_classes( $s ) ); ?>" id="sitefaq-preview" style="<?php echo esc_attr( SITEFAQ_Settings::css_vars( $s ) ); ?>">
			<div class="sitefaq-teaser-msg sitefaq-preview-teaser"><span class="sitefaq-teaser-close" aria-hidden="true">&times;</span><span class="sitefaq-teaser-text"><?php echo esc_html( SITEFAQ_Settings::text( 'welcome', 'en' ) ); ?></span></div>
			<div class="sitefaq-preview-qs"><span class="sitefaq-starter"><?php esc_html_e( 'How do I apply?', 'answerloom-faq-chat' ); ?></span><span class="sitefaq-starter"><?php esc_html_e( 'What are the tuition fees?', 'answerloom-faq-chat' ); ?></span><span class="sitefaq-starter sitefaq-diff"><?php echo esc_html( $s['different_en'] ); ?></span></div>
			<div class="sitefaq-panel">
				<div class="sitefaq-head"><?php echo SITEFAQ_Chat::head_main( $title, 'en' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span class="sitefaq-head-btns"><span class="sitefaq-preview-x">&times;</span></span></div>
				<div class="sitefaq-msgs">
					<div class="sitefaq-msg sitefaq-visitor"><div class="sitefaq-bubble"><?php esc_html_e( 'How do I apply?', 'answerloom-faq-chat' ); ?></div></div>
					<div class="sitefaq-msg sitefaq-bot"><div class="sitefaq-bubble"><p><?php esc_html_e( 'Fill in the online application form and upload your documents:', 'answerloom-faq-chat' ); ?></p><ul><li><?php esc_html_e( 'High school certificate', 'answerloom-faq-chat' ); ?></li><li><?php esc_html_e( 'Passport copy', 'answerloom-faq-chat' ); ?></li></ul><p class="sitefaq-source"><?php esc_html_e( 'Read more:', 'answerloom-faq-chat' ); ?> <span class="sitefaq-preview-link"><?php esc_html_e( 'Admissions', 'answerloom-faq-chat' ); ?></span></p></div>
						<div class="sitefaq-feedback"><span><?php esc_html_e( 'Did this answer your question?', 'answerloom-faq-chat' ); ?></span><span class="sitefaq-fb"><?php esc_html_e( 'Yes', 'answerloom-faq-chat' ); ?></span><span class="sitefaq-fb"><?php esc_html_e( 'No', 'answerloom-faq-chat' ); ?></span></div>
					</div>
				</div>
				<div class="sitefaq-form"><textarea rows="1" disabled placeholder="<?php esc_attr_e( 'Type your question…', 'answerloom-faq-chat' ); ?>"></textarea><span class="sitefaq-send"><?php esc_html_e( 'Send', 'answerloom-faq-chat' ); ?></span></div>
			</div>
			<div class="sitefaq-preview-launcher"><?php echo SITEFAQ_Chat::launcher( $title, 'en', 'span' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
		</div>
		<?php
		return ob_get_clean();
	}

	private static function tab_content( $s ) {
		self::row( __( 'Answer from', 'answerloom-faq-chat' ), esc_html__( 'Your published FAQs (FAQ Assistant → FAQs).', 'answerloom-faq-chat' ) );
		self::row( __( 'Minimum match to answer', 'answerloom-faq-chat' ), '<input id="sitefaq_min_match" type="number" min="10" max="100" name="min_match" value="' . (int) $s['min_match'] . '" class="small-text"> %', __( 'Share of the question\'s important words that must be found. Higher = fewer but surer answers; below it the visitor gets the "no answer" message. Default 60.', 'answerloom-faq-chat' ), 'sitefaq_min_match' );
		self::row(
			__( 'Words that mean the same (synonyms)', 'answerloom-faq-chat' ),
			self::textarea( 'synonyms', $s['synonyms'], 10 ) . '<p><button type="button" class="button-link" id="sitefaq_syn_reset">' . esc_html__( 'Put back the starter list', 'answerloom-faq-chat' ) . '</button></p>',
			__( 'One group per line, words separated by commas, English and Arabic mixed. A visitor\'s word then also finds the other words of its group – e.g. "price" finds pages about "tuition" and "مصروفات". One word per entry (two-word entries are ignored). Plurals and "ال" are handled automatically. Takes effect at once, no index rebuild needed.', 'answerloom-faq-chat' ),
			'sitefaq_synonyms'
		);
	}

	private static function tab_privacy( $s ) {
		echo '<tr><td colspan="2"><div class="notice notice-info inline"><p>' . esc_html__( 'The assistant has no access to user accounts, grades, payments or any other records – it only reads published website content. These rules stop personal questions early and give the visitor the "personal-data question" message instead.', 'answerloom-faq-chat' ) . '</p></div></td></tr>';
		self::row( __( 'Always refuse questions containing', 'answerloom-faq-chat' ), self::textarea( 'guard_phrases', $s['guard_phrases'], 8 ), __( 'One phrase per line (English or Arabic), matched as whole words.', 'answerloom-faq-chat' ), 'sitefaq_guard_phrases' );
		self::row( __( 'Personal topics', 'answerloom-faq-chat' ), self::textarea( 'guard_topics', $s['guard_topics'], 6 ), __( 'Refused only together with a word from the next box: "What are the tuition fees?" is answered, "What are my fees?" is not.', 'answerloom-faq-chat' ), 'sitefaq_guard_topics' );
		self::row( __( 'Words that make it personal', 'answerloom-faq-chat' ), self::textarea( 'guard_markers', $s['guard_markers'], 4 ), '', 'sitefaq_guard_markers' );
		self::row( __( 'Identifiers', 'answerloom-faq-chat' ), '<label><input type="checkbox" name="block_ids" value="1" ' . checked( $s['block_ids'], 1, false ) . '> ' . esc_html__( 'Refuse questions containing an email address or an ID / phone number (5+ digits, or like abc-10001)', 'answerloom-faq-chat' ) . '</label>' );
		self::row( __( 'Questions per visitor per hour', 'answerloom-faq-chat' ), '<input id="sitefaq_rate" type="number" min="0" max="1000" name="rate_per_hour" value="' . (int) $s['rate_per_hour'] . '" class="small-text">', __( '0 = no limit.', 'answerloom-faq-chat' ), 'sitefaq_rate' );
		self::row( __( 'Longest question', 'answerloom-faq-chat' ), '<input id="sitefaq_max" type="number" min="50" max="2000" name="max_length" value="' . (int) $s['max_length'] . '" class="small-text"> ' . esc_html__( 'characters', 'answerloom-faq-chat' ), '', 'sitefaq_max' );
		self::row( __( 'Keep conversations for', 'answerloom-faq-chat' ), '<input id="sitefaq_days" type="number" min="0" max="3650" name="log_days" value="' . (int) $s['log_days'] . '" class="small-text"> ' . esc_html__( 'days', 'answerloom-faq-chat' ), __( 'Older conversations are deleted automatically once a day. 0 = keep until deleted by hand.', 'answerloom-faq-chat' ), 'sitefaq_days' );
		self::row( __( 'Hide details in the log', 'answerloom-faq-chat' ), '<label><input type="checkbox" name="mask_log" value="1" ' . checked( $s['mask_log'], 1, false ) . '> ' . esc_html__( 'Replace email addresses and long numbers typed by visitors with [email] / [number]', 'answerloom-faq-chat' ) . '</label>' );
	}


	public static function save_settings() {
		self::guard();
		check_admin_referer( 'sitefaq_settings' );
		$tab = isset( $_POST['tab'] ) ? sanitize_key( $_POST['tab'] ) : '';
		$p   = wp_unslash( $_POST );
		$v   = array();
		$ids = function ( $key ) use ( $p ) {
			return isset( $p[ $key ] ) ? array_values( array_filter( array_map( 'absint', (array) $p[ $key ] ) ) ) : array();
		};
		$int = function ( $key, $min, $max ) use ( $p ) {
			return max( $min, min( $max, isset( $p[ $key ] ) ? (int) $p[ $key ] : 0 ) );
		};
		switch ( $tab ) {
			case 'general':
				$v['enabled']    = empty( $p['enabled'] ) ? 0 : 1;
				$v['title']      = sanitize_text_field( isset( $p['title'] ) ? $p['title'] : '' );
				$show_on         = array( 'all', 'pages' );
				$v['show_on']    = isset( $p['show_on'] ) && in_array( $p['show_on'], $show_on, true ) ? $p['show_on'] : 'all';
				$v['show_pages'] = $ids( 'show_pages' );
				$v['position']   = isset( $p['position'] ) && 'left' === $p['position'] ? 'left' : 'right';
				$v['suggested']  = $int( 'suggested', 0, 8 );
				foreach ( array( 'en', 'ar' ) as $l ) {
					$lines                  = preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( isset( $p[ 'starters_' . $l ] ) ? $p[ 'starters_' . $l ] : '' ) );
					$v[ 'starters_' . $l ]  = implode( "\n", array_slice( array_filter( array_map( 'trim', $lines ), 'strlen' ), 0, 8 ) );
					$v[ 'different_' . $l ] = sanitize_text_field( isset( $p[ 'different_' . $l ] ) ? $p[ 'different_' . $l ] : '' );
				}
				$v['different_btn'] = empty( $p['different_btn'] ) ? 0 : 1;
				$v['teaser_delay']  = $int( 'teaser_delay', 0, 120 );
				foreach ( array( 'welcome', 'noanswer', 'blocked', 'thanks' ) as $k ) {
					foreach ( array( 'en', 'ar' ) as $l ) {
						$v[ $k . '_' . $l ] = sanitize_textarea_field( isset( $p[ $k . '_' . $l ] ) ? $p[ $k . '_' . $l ] : '' );
					}
				}
				if ( '' === $v['title'] ) {
					$v['title'] = SITEFAQ_Settings::defaults()['title'];
				}
				break;
			case 'appearance':
				$themes     = SITEFAQ_Settings::themes();
				$defaults   = SITEFAQ_Settings::defaults();
				$v['theme'] = isset( $p['theme'] ) && isset( $themes[ $p['theme'] ] ) ? $p['theme'] : 'light';
				foreach ( array_keys( SITEFAQ_Settings::color_fields() ) as $k ) {
					$v[ $k ] = $themes[ $v['theme'] ][ $k ];
				}
				$icon             = isset( $p['icon'] ) ? sanitize_key( $p['icon'] ) : 'chat';
				$v['icon']          = isset( SITEFAQ_Settings::icons()[ $icon ] ) ? $icon : 'chat';
				$v['icon_size']     = isset( $p['icon_size'] ) && in_array( $p['icon_size'], array( 's', 'm', 'l' ), true ) ? $p['icon_size'] : 'm';
				$v['icon_effect']   = isset( $p['icon_effect'] ) && in_array( $p['icon_effect'], array( 'none', 'pulse', 'bounce' ), true ) ? $p['icon_effect'] : 'none';
				$v['icon_label_en'] = mb_substr( sanitize_text_field( isset( $p['icon_label_en'] ) ? $p['icon_label_en'] : '' ), 0, 40 );
				$v['icon_label_ar'] = mb_substr( sanitize_text_field( isset( $p['icon_label_ar'] ) ? $p['icon_label_ar'] : '' ), 0, 40 );
				$v['font']          = isset( $p['font'] ) && isset( SITEFAQ_Settings::fonts()[ $p['font'] ] ) ? $p['font'] : 'site';
				$v['text_size']     = isset( $p['text_size'] ) && isset( SITEFAQ_Settings::text_sizes()[ $p['text_size'] ] ) ? $p['text_size'] : 'normal';
				break;
			case 'content':
				$v['min_match']       = $int( 'min_match', 10, 100 );
				$syn                 = preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( isset( $p['synonyms'] ) ? $p['synonyms'] : '' ) );
				$v['synonyms']        = implode( "\n", array_slice( array_filter( array_map( 'trim', $syn ), 'strlen' ), 0, 300 ) );
				break;
			case 'privacy':
				foreach ( array( 'guard_phrases', 'guard_topics', 'guard_markers' ) as $k ) {
					$v[ $k ] = implode( "\n", array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', sanitize_textarea_field( isset( $p[ $k ] ) ? $p[ $k ] : '' ) ) ), 'strlen' ) );
				}
				$v['block_ids']     = empty( $p['block_ids'] ) ? 0 : 1;
				$v['rate_per_hour'] = $int( 'rate_per_hour', 0, 1000 );
				$v['max_length']    = $int( 'max_length', 50, 2000 );
				$v['log_days']      = $int( 'log_days', 0, 3650 );
				$v['mask_log']      = empty( $p['mask_log'] ) ? 0 : 1;
				break;
			default:
				wp_die( esc_html__( 'Unknown settings tab.', 'answerloom-faq-chat' ), 400 );
		}
		$before = SITEFAQ_Settings::all();
		SITEFAQ_Settings::update( $v );
		self::back( 'sitefaq-settings', 'saved', array( 'tab' => $tab ) );
	}
}
