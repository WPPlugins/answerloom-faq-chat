<?php
/**
 * Admin lists: conversations and unanswered questions.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class SITEFAQ_Conversations_Table extends WP_List_Table {

	public function __construct() {
		parent::__construct( array( 'singular' => 'sitefaq_conversation', 'plural' => 'sitefaq_conversations', 'ajax' => false ) );
	}

	private function view() {
		$v = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification
		return in_array( $v, array( 'all', 'answered', 'unanswered', 'blocked', 'contact' ), true ) ? $v : 'all';
	}

	protected function get_views() {
		global $wpdb;
		// One query for all the counts. Fixed SQL, no outside values.
		$counts = (array) $wpdb->get_row( "SELECT COUNT(*) AS `all`, COALESCE(SUM(answered > 0 AND unanswered = 0 AND blocked = 0),0) AS answered, COALESCE(SUM(unanswered > 0 OR not_helpful > 0),0) AS unanswered, COALESCE(SUM(blocked > 0),0) AS blocked, COALESCE(SUM(contact_sent = 1),0) AS contact FROM {$wpdb->prefix}sitefaq_conversations", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cur    = $this->view();
		$names = array(
			'all'        => __( 'All', 'answerloom-faq-chat' ),
			'answered'   => __( 'All answered', 'answerloom-faq-chat' ),
			'unanswered' => __( 'With unanswered questions', 'answerloom-faq-chat' ),
			'blocked'    => __( 'Personal-data questions', 'answerloom-faq-chat' ),
		);
		$out = array();
		foreach ( $names as $k => $label ) {
			$n = isset( $counts[ $k ] ) ? (int) $counts[ $k ] : 0;
			if ( ! $n && 'all' !== $k ) {
				continue;
			}
			$url       = add_query_arg( array( 'page' => 'sitefaq', 'status' => $k ), admin_url( 'admin.php' ) );
			$out[ $k ] = '<a href="' . esc_url( $url ) . '"' . ( $cur === $k ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . $n . ')</span></a>';
		}
		return $out;
	}

	public function get_columns() {
		return array(
			'cb'       => '<input type="checkbox">',
			'question' => __( 'First question', 'answerloom-faq-chat' ),
			'last_at'  => __( 'Date', 'answerloom-faq-chat' ),
			'counts'   => __( 'Questions', 'answerloom-faq-chat' ),
			'result'   => __( 'Result', 'answerloom-faq-chat' ),
			'feedback' => __( 'Feedback', 'answerloom-faq-chat' ),
			'page'     => __( 'Page', 'answerloom-faq-chat' ),
			'visitor'  => __( 'Visitor', 'answerloom-faq-chat' ),
		);
	}

	protected function get_sortable_columns() {
		return array( 'last_at' => array( 'last_at', true ), 'counts' => array( 'questions', false ) );
	}

	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete', 'answerloom-faq-chat' ) );
	}

	public function prepare_items() {
		global $wpdb;
		$per    = 20;
		$paged  = $this->get_pagenum();
		$view   = $this->view();
		$search = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$like   = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';
		$by     = ( isset( $_GET['orderby'] ) && 'questions' === $_GET['orderby'] ) ? 'questions' : 'last_at'; // phpcs:ignore WordPress.Security.NonceVerification
		$dir    = ( isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( $_GET['order'] ) ) ) ? 'asc' : 'desc'; // phpcs:ignore WordPress.Security.NonceVerification
		$sort   = $by . '_' . $dir;
		// Fixed SQL: the chosen list, the search words and the sort order are all passed as values.
		$total = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}sitefaq_conversations c
				WHERE ( %s = 'all'
					OR ( %s = 'answered' AND c.answered > 0 AND c.unanswered = 0 AND c.blocked = 0 )
					OR ( %s = 'unanswered' AND ( c.unanswered > 0 OR c.not_helpful > 0 ) )
					OR ( %s = 'blocked' AND c.blocked > 0 )
					OR ( %s = 'contact' AND c.contact_sent = 1 ) )
				AND ( %s = '' OR EXISTS ( SELECT 1 FROM {$wpdb->prefix}sitefaq_messages m WHERE m.conversation_id = c.id AND m.body LIKE %s ) )",
				$view,
				$view,
				$view,
				$view,
				$view,
				$like,
				$like
			)
		);
		$this->items = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT c.*, ( SELECT q.body FROM {$wpdb->prefix}sitefaq_messages q WHERE q.conversation_id = c.id AND q.role = 'visitor' ORDER BY q.id LIMIT 1 ) AS first_q
				FROM {$wpdb->prefix}sitefaq_conversations c
				WHERE ( %s = 'all'
					OR ( %s = 'answered' AND c.answered > 0 AND c.unanswered = 0 AND c.blocked = 0 )
					OR ( %s = 'unanswered' AND ( c.unanswered > 0 OR c.not_helpful > 0 ) )
					OR ( %s = 'blocked' AND c.blocked > 0 )
					OR ( %s = 'contact' AND c.contact_sent = 1 ) )
				AND ( %s = '' OR EXISTS ( SELECT 1 FROM {$wpdb->prefix}sitefaq_messages m WHERE m.conversation_id = c.id AND m.body LIKE %s ) )
				ORDER BY
					CASE WHEN %s = 'questions_asc' THEN c.questions END ASC,
					CASE WHEN %s = 'questions_desc' THEN c.questions END DESC,
					CASE WHEN %s = 'last_at_asc' THEN c.last_at END ASC,
					c.last_at DESC, c.id DESC
				LIMIT %d OFFSET %d",
				$view,
				$view,
				$view,
				$view,
				$view,
				$like,
				$like,
				$sort,
				$sort,
				$sort,
				$per,
				( $paged - 1 ) * $per
			)
		);
		$this->set_pagination_args( array( 'total_items' => $total, 'per_page' => $per ) );
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'question' );
	}

	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . (int) $item->id . '">';
	}

	protected function column_question( $item ) {
		$url  = add_query_arg( array( 'page' => 'sitefaq', 'view' => (int) $item->id ), admin_url( 'admin.php' ) );
		$text = '' !== (string) $item->first_q ? wp_trim_words( $item->first_q, 14, '…' ) : __( '(no question)', 'answerloom-faq-chat' );
		$del  = wp_nonce_url( admin_url( 'admin-post.php?action=sitefaq_conv_delete&id=' . (int) $item->id ), 'sitefaq_conv_delete_' . (int) $item->id );
		$out  = '<strong><a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a></strong>';
		return $out . $this->row_actions(
			array(
				'view'   => '<a href="' . esc_url( $url ) . '">' . esc_html__( 'View conversation', 'answerloom-faq-chat' ) . '</a>',
				'delete' => '<a class="submitdelete" href="' . esc_url( $del ) . '" data-sitefaq-confirm="' . esc_attr__( 'Delete this conversation?', 'answerloom-faq-chat' ) . '">' . esc_html__( 'Delete', 'answerloom-faq-chat' ) . '</a>',
			)
		);
	}

	protected function column_last_at( $item ) {
		return esc_html( SITEFAQ_Admin::date( $item->started_at ) );
	}

	protected function column_counts( $item ) {
		return (int) $item->questions;
	}

	protected function column_result( $item ) {
		$b = array();
		if ( $item->answered ) {
			/* translators: %d: number */
			$b[] = '<span class="sitefaq-badge sitefaq-ok">' . esc_html( sprintf( _n( '%d answered', '%d answered', $item->answered, 'answerloom-faq-chat' ), $item->answered ) ) . '</span>';
		}
		if ( $item->unanswered ) {
			/* translators: %d: number */
			$b[] = '<span class="sitefaq-badge sitefaq-warn">' . esc_html( sprintf( _n( '%d not answered', '%d not answered', $item->unanswered, 'answerloom-faq-chat' ), $item->unanswered ) ) . '</span>';
		}
		if ( $item->blocked ) {
			/* translators: %d: number */
			$b[] = '<span class="sitefaq-badge sitefaq-block">' . esc_html( sprintf( _n( '%d personal-data', '%d personal-data', $item->blocked, 'answerloom-faq-chat' ), $item->blocked ) ) . '</span>';
		}
		return $b ? implode( ' ', $b ) : '—';
	}

	protected function column_feedback( $item ) {
		if ( ! $item->helpful && ! $item->not_helpful ) {
			return '—';
		}
		/* translators: 1: helpful count, 2: not helpful count */
		return esc_html( sprintf( __( 'Helpful %1$d · Not helpful %2$d', 'answerloom-faq-chat' ), $item->helpful, $item->not_helpful ) );
	}

	protected function column_page( $item ) {
		if ( ! $item->page_url ) {
			return '—';
		}
		$path = wp_parse_url( $item->page_url, PHP_URL_PATH );
		return '<a href="' . esc_url( $item->page_url ) . '" target="_blank" rel="noopener">' . esc_html( $path ? $path : $item->page_url ) . '</a>';
	}

	protected function column_visitor( $item ) {
		if ( $item->user_id ) {
			$u = get_userdata( $item->user_id );
			if ( $u ) {
				return esc_html( $u->display_name );
			}
		}
		return esc_html__( 'Guest', 'answerloom-faq-chat' ) . ' <code title="' . esc_attr__( 'Anonymous visitor code (no IP address is stored)', 'answerloom-faq-chat' ) . '">' . esc_html( substr( $item->visitor, 0, 6 ) ) . '</code>';
	}

	public function no_items() {
		esc_html_e( 'No conversations yet.', 'answerloom-faq-chat' );
	}
}

class SITEFAQ_Unanswered_Table extends WP_List_Table {

	public function __construct() {
		parent::__construct( array( 'singular' => 'sitefaq_question', 'plural' => 'sitefaq_questions', 'ajax' => false ) );
	}

	public function view() {
		$v = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : 'todo'; // phpcs:ignore WordPress.Security.NonceVerification
		return in_array( $v, array( 'todo', 'done', 'blocked' ), true ) ? $v : 'todo';
	}

	protected function get_views() {
		global $wpdb;
		// One query for all the counts. Fixed SQL, no outside values.
		$counts = (array) $wpdb->get_row( "SELECT COALESCE(SUM((outcome = 'no_answer' OR helpful = 0) AND resolved = 0),0) AS todo, COALESCE(SUM((outcome = 'no_answer' OR helpful = 0) AND resolved = 1),0) AS done, COALESCE(SUM(outcome = 'blocked'),0) AS blocked FROM {$wpdb->prefix}sitefaq_messages WHERE role = 'visitor'", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$cur    = $this->view();
		$names = array(
			'todo'    => __( 'To do', 'answerloom-faq-chat' ),
			'done'    => __( 'Done', 'answerloom-faq-chat' ),
			'blocked' => __( 'Personal-data questions (not answered on purpose)', 'answerloom-faq-chat' ),
		);
		$out = array();
		foreach ( $names as $k => $label ) {
			$n         = isset( $counts[ $k ] ) ? (int) $counts[ $k ] : 0;
			$url       = add_query_arg( array( 'page' => 'sitefaq-unanswered', 'status' => $k ), admin_url( 'admin.php' ) );
			$out[ $k ] = '<a href="' . esc_url( $url ) . '"' . ( $cur === $k ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count">(' . $n . ')</span></a>';
		}
		return $out;
	}

	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox">',
			'body'       => __( 'Question', 'answerloom-faq-chat' ),
			'reason'     => __( 'Why', 'answerloom-faq-chat' ),
			'score'      => __( 'Best match', 'answerloom-faq-chat' ),
			'created_at' => __( 'Date', 'answerloom-faq-chat' ),
		);
	}

	protected function get_bulk_actions() {
		if ( 'blocked' === $this->view() ) {
			return array( 'delete' => __( 'Delete', 'answerloom-faq-chat' ) );
		}
		return 'done' === $this->view()
			? array( 'reopen' => __( 'Move back to To do', 'answerloom-faq-chat' ), 'delete' => __( 'Delete', 'answerloom-faq-chat' ) )
			: array( 'resolve' => __( 'Mark as done', 'answerloom-faq-chat' ), 'delete' => __( 'Delete', 'answerloom-faq-chat' ) );
	}

	public function prepare_items() {
		global $wpdb;
		$per    = 30;
		$paged  = $this->get_pagenum();
		$view   = $this->view();
		$search = isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$like   = '' !== $search ? '%' . $wpdb->esc_like( $search ) . '%' : '';
		// Fixed SQL: the chosen list and the search words are passed as values.
		$total = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}sitefaq_messages m
				WHERE m.role = 'visitor'
				AND ( ( %s = 'todo' AND ( m.outcome = 'no_answer' OR m.helpful = 0 ) AND m.resolved = 0 )
					OR ( %s = 'done' AND ( m.outcome = 'no_answer' OR m.helpful = 0 ) AND m.resolved = 1 )
					OR ( %s = 'blocked' AND m.outcome = 'blocked' ) )
				AND ( %s = '' OR m.body LIKE %s )",
				$view,
				$view,
				$view,
				$like,
				$like
			)
		);
		$this->items = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT m.* FROM {$wpdb->prefix}sitefaq_messages m
				WHERE m.role = 'visitor'
				AND ( ( %s = 'todo' AND ( m.outcome = 'no_answer' OR m.helpful = 0 ) AND m.resolved = 0 )
					OR ( %s = 'done' AND ( m.outcome = 'no_answer' OR m.helpful = 0 ) AND m.resolved = 1 )
					OR ( %s = 'blocked' AND m.outcome = 'blocked' ) )
				AND ( %s = '' OR m.body LIKE %s )
				ORDER BY m.id DESC
				LIMIT %d OFFSET %d",
				$view,
				$view,
				$view,
				$like,
				$like,
				$per,
				( $paged - 1 ) * $per
			)
		);
		$this->set_pagination_args( array( 'total_items' => $total, 'per_page' => $per ) );
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'body' );
	}

	protected function column_cb( $item ) {
		return '<input type="checkbox" name="ids[]" value="' . (int) $item->id . '">';
	}

	protected function column_body( $item ) {
		$view    = add_query_arg( array( 'page' => 'sitefaq', 'view' => (int) $item->conversation_id ), admin_url( 'admin.php' ) ) . '#m' . (int) $item->id;
		$actions = array();
		if ( 'blocked' !== $item->outcome ) {
			$create             = add_query_arg( array( 'post_type' => SITEFAQ_FAQ::TYPE, 'sitefaq_q' => rawurlencode( wp_trim_words( $item->body, 30, '' ) ), 'sitefaq_msg' => (int) $item->id ), admin_url( 'post-new.php' ) );
			$actions['faq']     = '<a href="' . esc_url( $create ) . '">' . esc_html__( 'Create FAQ', 'answerloom-faq-chat' ) . '</a>';
			$op                 = $item->resolved ? 'reopen' : 'resolve';
			$url                = wp_nonce_url( admin_url( 'admin-post.php?action=sitefaq_msg_action&op=' . $op . '&id=' . (int) $item->id ), 'sitefaq_msg_' . (int) $item->id );
			$actions['resolve'] = '<a href="' . esc_url( $url ) . '">' . ( $item->resolved ? esc_html__( 'Move back to To do', 'answerloom-faq-chat' ) : esc_html__( 'Mark as done', 'answerloom-faq-chat' ) ) . '</a>';
		}
		$actions['view'] = '<a href="' . esc_url( $view ) . '">' . esc_html__( 'View conversation', 'answerloom-faq-chat' ) . '</a>';
		return '<strong>' . esc_html( $item->body ) . '</strong>' . $this->row_actions( $actions );
	}

	protected function column_reason( $item ) {
		if ( 'blocked' === $item->outcome ) {
			return esc_html__( 'Asked about personal records', 'answerloom-faq-chat' );
		}
		if ( 'no_answer' === $item->outcome ) {
			return esc_html__( 'No answer found', 'answerloom-faq-chat' );
		}
		return esc_html__( 'Answer was not helpful', 'answerloom-faq-chat' );
	}

	protected function column_score( $item ) {
		return null === $item->score ? '—' : (int) $item->score . '%';
	}

	protected function column_created_at( $item ) {
		return esc_html( SITEFAQ_Admin::date( $item->created_at ) );
	}

	public function no_items() {
		esc_html_e( 'Nothing here. Questions the assistant could not answer will appear here.', 'answerloom-faq-chat' );
	}
}
