<?php
/**
 * FAQ post type, categories and the "other ways to ask" box.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SITEFAQ_FAQ {

	const TYPE = 'sitefaq_faq';
	const TAX  = 'sitefaq_faq_cat';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta' ), 10, 2 );
		add_filter( 'default_title', array( __CLASS__, 'default_title' ), 10, 2 );
	}

	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'FAQs', 'answerloom-faq-chat' ),
					'singular_name' => __( 'FAQ', 'answerloom-faq-chat' ),
					'add_new'       => __( 'Add FAQ', 'answerloom-faq-chat' ),
					'add_new_item'  => __( 'Add FAQ', 'answerloom-faq-chat' ),
					'edit_item'     => __( 'Edit FAQ', 'answerloom-faq-chat' ),
					'search_items'  => __( 'Search FAQs', 'answerloom-faq-chat' ),
					'not_found'     => __( 'No FAQs yet.', 'answerloom-faq-chat' ),
					'all_items'     => __( 'FAQs', 'answerloom-faq-chat' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'sitefaq',
				'show_in_rest'    => true,
				'supports'        => array( 'title', 'editor', 'page-attributes' ),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
		register_taxonomy(
			self::TAX,
			self::TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'FAQ categories', 'answerloom-faq-chat' ),
					'singular_name' => __( 'FAQ category', 'answerloom-faq-chat' ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'hierarchical'      => true,
			)
		);
	}

	public static function meta_boxes() {
		add_meta_box( 'sitefaq_alt', __( 'Other ways to ask this question', 'answerloom-faq-chat' ), array( __CLASS__, 'box_alt' ), self::TYPE, 'normal', 'high' );
	}

	public static function box_alt( $post ) {
		wp_nonce_field( 'sitefaq_meta', 'sitefaq_meta_nonce' );
		$alt = get_post_meta( $post->ID, '_sitefaq_alt', true );
		echo '<p>' . esc_html__( 'One per line. The assistant also matches visitors\' questions against these (for example in Arabic, or with other words).', 'answerloom-faq-chat' ) . '</p>';
		echo '<textarea name="sitefaq_alt" rows="4" class="large-text">' . esc_textarea( $alt ) . '</textarea>';
		$from = isset( $_GET['sitefaq_msg'] ) ? absint( $_GET['sitefaq_msg'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $from ) {
			echo '<input type="hidden" name="sitefaq_from_msg" value="' . esc_attr( $from ) . '">';
			echo '<p class="description">' . esc_html__( 'When you publish this FAQ, the unanswered question it came from is marked as done.', 'answerloom-faq-chat' ) . '</p>';
		}
	}


	public static function save_meta( $post_id, $post ) {
		if ( ! isset( $_POST['sitefaq_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sitefaq_meta_nonce'] ) ), 'sitefaq_meta' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( self::TYPE === $post->post_type ) {
			$alt = isset( $_POST['sitefaq_alt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['sitefaq_alt'] ) ) : '';
			update_post_meta( $post_id, '_sitefaq_alt', $alt );
			if ( ! empty( $_POST['sitefaq_from_msg'] ) && 'publish' === $post->post_status && current_user_can( 'manage_options' ) ) {
				SITEFAQ_Log::resolve( array( absint( $_POST['sitefaq_from_msg'] ) ) );
			}
		}
		// The index runs later on save_post (priority 20), so it sees these values.
	}

	/** "Create FAQ" from an unanswered question pre-fills the title. */
	public static function default_title( $title, $post ) {
		if ( self::TYPE === $post->post_type && isset( $_GET['sitefaq_q'] ) && current_user_can( 'edit_posts' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return sanitize_text_field( wp_unslash( $_GET['sitefaq_q'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		}
		return $title;
	}


	/** FAQ answer as safe HTML. Shortcodes are removed, never run. */
	public static function answer_html( $faq ) {
		$html = strip_shortcodes( $faq->post_content );
		$html = preg_replace( '/\[[^\[\]]{1,200}\]/', '', $html );
		return wpautop( wp_kses_post( $html ) );
	}
}
