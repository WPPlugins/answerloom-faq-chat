<?php
/**
 * Chat widget and its REST endpoints.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SITEFAQ_Chat {

	private static $rendered = false;
	private static $assets   = false;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
		add_action( 'wp_footer', array( __CLASS__, 'footer' ), 5 );
	}

	/* ---------- Front end ---------- */

	public static function should_float() {
		if ( is_admin() || ! SITEFAQ_Settings::get( 'enabled' ) ) {
			return false;
		}
		$on   = SITEFAQ_Settings::get( 'show_on' );
		$show = 'all' === $on || ( 'pages' === $on && is_singular() && in_array( (int) get_queried_object_id(), array_map( 'intval', (array) SITEFAQ_Settings::get( 'show_pages' ) ), true ) );
		return (bool) apply_filters( 'sitefaq_show_widget', $show );
	}


	public static function maybe_enqueue() {
		if ( self::should_float() ) {
			self::enqueue();
		}
	}

	public static function enqueue() {
		if ( self::$assets ) {
			return;
		}
		self::$assets = true;
		wp_enqueue_style( 'sitefaq-chat', SITEFAQ_URL . 'assets/chat.css', array(), SITEFAQ_VERSION );
		wp_enqueue_script( 'sitefaq-chat', SITEFAQ_URL . 'assets/chat.js', array(), SITEFAQ_VERSION, true );
		$lang = 0 === strpos( get_locale(), 'ar' ) ? 'ar' : 'en';
		wp_localize_script(
			'sitefaq-chat',
			'SITEFAQ_CHAT',
			array(
				'rest'     => esc_url_raw( rest_url( 'sitefaq/v1/' ) ),
				'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'welcome'  => SITEFAQ_Settings::text( 'welcome', $lang ),
				'suggest'  => self::suggestions( $lang ),
				'diff'     => SITEFAQ_Settings::get( 'different_btn' ) ? SITEFAQ_Settings::text( 'different', $lang ) : '',
				'teaser'   => ( 'inside' !== SITEFAQ_Settings::starters_place() || 'inside' !== SITEFAQ_Settings::greeting_place() ) ? max( 0, (int) SITEFAQ_Settings::get( 'teaser_delay' ) ) : -1,
				'inside'   => 'above' !== SITEFAQ_Settings::starters_place() ? 1 : 0,
				'qAbove'   => 'inside' !== SITEFAQ_Settings::starters_place() ? 1 : 0,
				'gInside'  => 'above' !== SITEFAQ_Settings::greeting_place() ? 1 : 0,
				'gAbove'   => 'inside' !== SITEFAQ_Settings::greeting_place() ? 1 : 0,
				'maxLen'   => (int) SITEFAQ_Settings::get( 'max_length' ),
				'i18n'     => array(
					'error'     => __( 'Sorry, something went wrong. Please try again.', 'answerloom-faq-chat' ),
					'helpful'   => __( 'Did this answer your question?', 'answerloom-faq-chat' ),
					'yes'       => __( 'Yes', 'answerloom-faq-chat' ),
					'no'        => __( 'No', 'answerloom-faq-chat' ),
					'thanks'    => __( 'Thanks for your feedback!', 'answerloom-faq-chat' ),
					'typing'    => __( 'Searching…', 'answerloom-faq-chat' ),
					'newChat'   => __( 'New conversation started.', 'answerloom-faq-chat' ),
					'tooLong'   => __( 'Please keep your question shorter.', 'answerloom-faq-chat' ),
					'typeIt'    => 'ar' === $lang ? 'بالتأكيد! اكتب سؤالك في المربع بالأسفل.' : __( 'Sure! Type your question in the box below.', 'answerloom-faq-chat' ),
					'closeTip'  => __( 'Close', 'answerloom-faq-chat' ),
				),
			)
		);
	}

	/** Starter questions from the settings, else the first FAQs by order. */
	public static function suggestions( $lang = 'en' ) {
		$own = SITEFAQ_Settings::lines( 'starters_' . ( 'ar' === $lang ? 'ar' : 'en' ) );
		if ( ! $own && 'ar' === $lang ) {
			$own = SITEFAQ_Settings::lines( 'starters_en' );
		}
		if ( $own ) {
			return array_slice( $own, 0, 8 );
		}
		$n = (int) SITEFAQ_Settings::get( 'suggested' );
		if ( $n <= 0 || ! in_array( SITEFAQ_FAQ::TYPE, (array) SITEFAQ_Settings::get( 'post_types' ), true ) ) {
			return array();
		}
		$args = array(
			'post_type'      => SITEFAQ_FAQ::TYPE,
			'post_status'    => 'publish',
			'posts_per_page' => min( 8, $n ),
			'orderby'        => array( 'menu_order' => 'ASC', 'date' => 'DESC' ),
			'no_found_rows'  => true,
		);
		$faqs = get_posts( $args );
		return array_values( array_map( 'get_the_title', $faqs ) );
	}

	public static function markup( $embedded ) {
		$title = (string) SITEFAQ_Settings::get( 'title' );
		$pos   = 'left' === SITEFAQ_Settings::get( 'position' ) ? 'left' : 'right';
		$cls   = ( $embedded ? 'sitefaq-widget sitefaq-embedded' : 'sitefaq-widget sitefaq-float sitefaq-pos-' . $pos . ' ' . self::icon_classes() ) . ' ' . self::q_classes();
		$lang  = 0 === strpos( get_locale(), 'ar' ) ? 'ar' : 'en';
		ob_start();
		?>
		<div class="<?php echo esc_attr( $cls ); ?>" id="sitefaq-widget" style="<?php echo esc_attr( SITEFAQ_Settings::css_vars() ); ?>">
			<?php if ( ! $embedded ) : ?>
				<?php echo self::launcher( $title, $lang ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php endif; ?>
			<section class="sitefaq-panel" id="sitefaq-panel" aria-label="<?php echo esc_attr( $title ); ?>"<?php echo $embedded ? '' : ' hidden'; ?>>
				<header class="sitefaq-head">
					<?php echo self::head_main( $title, $lang ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<span class="sitefaq-head-btns">
						<button type="button" class="sitefaq-new" title="<?php esc_attr_e( 'New conversation', 'answerloom-faq-chat' ); ?>" aria-label="<?php esc_attr_e( 'New conversation', 'answerloom-faq-chat' ); ?>">&#8635;</button>
						<?php if ( ! $embedded ) : ?>
							<button type="button" class="sitefaq-close" aria-label="<?php esc_attr_e( 'Close', 'answerloom-faq-chat' ); ?>">&times;</button>
						<?php endif; ?>
					</span>
				</header>
				<div class="sitefaq-msgs" aria-live="polite"></div>
				<form class="sitefaq-form">
					<label class="sitefaq-sr" for="sitefaq-input"><?php esc_html_e( 'Your question', 'answerloom-faq-chat' ); ?></label>
					<textarea id="sitefaq-input" rows="1" maxlength="<?php echo (int) SITEFAQ_Settings::get( 'max_length' ); ?>" placeholder="<?php esc_attr_e( 'Type your question…', 'answerloom-faq-chat' ); ?>"></textarea>
					<button type="submit" class="sitefaq-send"><?php esc_html_e( 'Send', 'answerloom-faq-chat' ); ?></button>
				</form>
				<p class="sitefaq-note"><?php esc_html_e( "Answers come from this website. Please don't share personal details here.", 'answerloom-faq-chat' ); ?></p>
			</section>
		</div>
		<?php
		return ob_get_clean();
	}

	/** Header left part: optional avatar/logo, title, optional subtitle and online dot. */
	public static function head_main( $title, $lang ) {
		$sub    = '';
		$dot    = false;
		$avatar = '';
		$html = '<span class="sitefaq-head-main">';
		if ( '' !== $avatar ) {
			$html .= '<span class="sitefaq-avatar">' . $avatar . ( $dot ? '<span class="sitefaq-dot" aria-hidden="true"></span>' : '' ) . '</span>';
		}
		$html .= '<span class="sitefaq-head-text"><strong>' . esc_html( $title ) . '</strong>';
		if ( '' !== $sub || ( $dot && '' === $avatar ) ) {
			$html .= '<span class="sitefaq-sub">' . ( $dot && '' === $avatar ? '<span class="sitefaq-dot sitefaq-dot-inline" aria-hidden="true"></span>' : '' ) . esc_html( $sub ) . '</span>';
		}
		return $html . '</span></span>';
	}

	/** Question-button style and layout classes. */
	public static function q_classes( array $s = null ) {
		$s      = $s ? $s : SITEFAQ_Settings::all();
		$style  = in_array( $s['q_style'], array( 'outline', 'filled', 'soft' ), true ) ? $s['q_style'] : 'outline';
		$layout = 'inline' === $s['q_layout'] ? 'inline' : 'stack';
		return 'sitefaq-q-' . $style . ' sitefaq-q-' . $layout;
	}

	/** Size, effect and image-fit classes for the floating widget. */
	public static function icon_classes( array $s = null ) {
		$s      = $s ? $s : SITEFAQ_Settings::all();
		$size   = in_array( $s['icon_size'], array( 's', 'm', 'l' ), true ) ? $s['icon_size'] : 'm';
		$effect = in_array( $s['icon_effect'], array( 'none', 'pulse', 'bounce' ), true ) ? $s['icon_effect'] : 'none';
		$fit    = 'contain' === $s['icon_fit'] ? 'contain' : 'cover';
		return 'sitefaq-size-' . $size . ' sitefaq-fx-' . $effect . ' sitefaq-fit-' . $fit;
	}

	/** The chat button: built-in icon or own image, optional text label. */
	public static function launcher( $title, $lang, $tag = 'button' ) {
		$label = SITEFAQ_Settings::icon_label( $lang );
		$img   = '';
		$icons = SITEFAQ_Settings::icons();
		$key   = isset( $icons[ SITEFAQ_Settings::get( 'icon' ) ] ) ? SITEFAQ_Settings::get( 'icon' ) : 'chat';
		$cls   = 'sitefaq-launcher' . ( '' !== $label ? ' sitefaq-has-label' : '' ) . ( $img ? ' sitefaq-has-img' : '' );
		$open  = 'button' === $tag ? '<button type="button" class="' . $cls . '" aria-expanded="false" aria-controls="sitefaq-panel">' : '<span class="' . $cls . '">';
		$html  = $open . '<span class="sitefaq-icon">';
		$html .= $img
			? '<img src="' . esc_url( $img ) . '" alt="" width="64" height="64">'
			: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="' . esc_attr( $icons[ $key ][1] ) . '"/></svg>';
		$html .= '</span>';
		$html .= '' !== $label ? '<span class="sitefaq-launcher-label">' . esc_html( $label ) . '</span>' : '<span class="sitefaq-sr">' . esc_html( $title ) . '</span>';
		return $html . ( 'button' === $tag ? '</button>' : '</span>' );
	}


	public static function footer() {
		if ( ! self::$rendered && self::should_float() ) {
			self::$rendered = true;
			self::enqueue();
			echo self::markup( false ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/* ---------- REST ---------- */

	public static function routes() {
		$common = array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
		);
		register_rest_route( 'sitefaq/v1', '/ask', $common + array( 'callback' => array( __CLASS__, 'rest_ask' ) ) );
		register_rest_route( 'sitefaq/v1', '/feedback', $common + array( 'callback' => array( __CLASS__, 'rest_feedback' ) ) );
		register_rest_route( 'sitefaq/v1', '/history', $common + array( 'callback' => array( __CLASS__, 'rest_history' ) ) );
	}

	private static function bot( $id, $html, $kind, $contact = false ) {
		return array(
			'id'       => (int) $id,
			'role'     => 'bot',
			'html'     => $html,
			'feedback' => 'answer' === $kind,
			'contact'  => (bool) $contact,
		);
	}

	private static function text_html( $text, $with_contact_link = false ) {
		$html = '<p>' . esc_html( $text ) . '</p>';
		return $html;
	}

	/** Whole message is a greeting / thanks? Returns 'greeting', 'thanks' or ''. */
	public static function small_talk( $message ) {
		$words = array_filter( explode( ' ', SITEFAQ_Text::normalize( $message ) ), 'strlen' );
		if ( ! $words ) {
			return 'greeting';
		}
		$sets = array(
			'greeting' => 'hi hello hey hiya good morning afternoon evening day salam salaam السلام عليكم سلام مرحبا مرحبتين اهلا اهلين هاي صباح مساء الخير النور there',
			'thanks'   => 'thanks thank you thx ty very much so lot a many شكرا شكرًا متشكر متشكرين تسلم تسلمي مرسي ميرسي جزاك الله خيرا خير كتير جزيلا',
		);
		foreach ( $sets as $kind => $list ) {
			$set = array_flip( explode( ' ', SITEFAQ_Text::normalize( $list ) ) );
			$all = true;
			foreach ( $words as $w ) {
				if ( ! isset( $set[ $w ] ) ) {
					$all = false;
					break;
				}
			}
			if ( $all ) {
				return $kind;
			}
		}
		return '';
	}

	private static function rate_ok() {
		$limit = (int) SITEFAQ_Settings::get( 'rate_per_hour' );
		if ( $limit <= 0 ) {
			return true;
		}
		$key = 'sitefaq_rl_' . SITEFAQ_Log::visitor() . '_' . gmdate( 'YmdH' );
		$n   = (int) get_transient( $key );
		if ( $n >= $limit ) {
			return false;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return true;
	}

	public static function rest_ask( WP_REST_Request $req ) {
		if ( ! SITEFAQ_Settings::get( 'enabled' ) ) {
			return new WP_Error( 'sitefaq_off', __( 'The assistant is turned off.', 'answerloom-faq-chat' ), array( 'status' => 403 ) );
		}
		$message = trim( sanitize_textarea_field( (string) $req->get_param( 'message' ) ) );
		$token   = (string) $req->get_param( 'token' );
		$page    = (string) $req->get_param( 'page' );
		$max     = max( 50, (int) SITEFAQ_Settings::get( 'max_length' ) );
		if ( '' === $message ) {
			return new WP_Error( 'sitefaq_empty', __( 'Empty message.', 'answerloom-faq-chat' ), array( 'status' => 400 ) );
		}
		$lang = SITEFAQ_Text::is_arabic( $message ) ? 'ar' : 'en';
		if ( mb_strlen( $message, 'UTF-8' ) > $max ) {
			$message = mb_substr( $message, 0, $max, 'UTF-8' );
		}
		if ( ! self::rate_ok() ) {
			$text = 'ar' === $lang ? 'لقد أرسلت أسئلة كثيرة خلال وقت قصير. يرجى الانتظار قليلًا ثم المحاولة مرة أخرى.' : __( 'You have asked a lot of questions in a short time. Please wait a little and try again.', 'answerloom-faq-chat' );
			return rest_ensure_response( array( 'token' => $token, 'messages' => array( self::bot( 0, self::text_html( $text, true ), 'limit', true ) ) ) );
		}

		$conv = SITEFAQ_Log::open( $token, $page, $lang );
		if ( ! $conv ) {
			return new WP_Error( 'sitefaq_db', __( 'Could not save the conversation.', 'answerloom-faq-chat' ), array( 'status' => 500 ) );
		}
		$qid = SITEFAQ_Log::add( $conv, 'visitor', 'question', $message );
		SITEFAQ_Log::bump( $conv, 'questions' );

		// 1. Personal records are never answered.
		$reason = SITEFAQ_Guard::check( $message );
		if ( '' !== $reason ) {
			SITEFAQ_Log::set_outcome( $qid, 'blocked' );
			SITEFAQ_Log::bump( $conv, 'blocked' );
			$html = self::text_html( SITEFAQ_Settings::text( 'blocked', $lang ), true );
			$bid  = SITEFAQ_Log::add( $conv, 'bot', 'blocked', $html, array( 'reply_to' => $qid, 'outcome' => $reason ) );
			return rest_ensure_response( array( 'token' => $conv->token, 'messages' => array( self::bot( $bid, $html, 'blocked', true ) ) ) );
		}

		// 2. Greetings and thanks.
		$talk = self::small_talk( $message );
		if ( '' !== $talk ) {
			SITEFAQ_Log::set_outcome( $qid, $talk );
			$html = self::text_html( 'thanks' === $talk ? SITEFAQ_Settings::text( 'thanks', $lang ) : SITEFAQ_Settings::text( 'welcome', $lang ) );
			$bid  = SITEFAQ_Log::add( $conv, 'bot', $talk, $html, array( 'reply_to' => $qid ) );
			return rest_ensure_response( array( 'token' => $conv->token, 'messages' => array( self::bot( $bid, $html, $talk ) ) ) );
		}

		// 3. Answer from the website content.
		$res = SITEFAQ_Search::answer( $message );
		$ai  = null;
		if ( 'answer' === $res['type'] ) {
			SITEFAQ_Log::set_outcome( $qid, 'answered', $res['score'] );
			SITEFAQ_Log::bump( $conv, 'answered' );
			$bid = SITEFAQ_Log::add( $conv, 'bot', 'answer', $res['html'], array( 'reply_to' => $qid, 'sources' => $res['sources'], 'score' => $res['score'], 'outcome' => $ai ? 'ai' : 'search' ) );
			return rest_ensure_response( array( 'token' => $conv->token, 'messages' => array( self::bot( $bid, $res['html'], 'answer' ) ) ) );
		}

		SITEFAQ_Log::set_outcome( $qid, 'no_answer', $res['score'] );
		SITEFAQ_Log::bump( $conv, 'unanswered' );
		$html = self::text_html( SITEFAQ_Settings::text( 'noanswer', $lang ), true );
		$bid  = SITEFAQ_Log::add( $conv, 'bot', 'no_answer', $html, array( 'reply_to' => $qid ) );
		return rest_ensure_response( array( 'token' => $conv->token, 'messages' => array( self::bot( $bid, $html, 'no_answer', true ) ) ) );
	}

	public static function rest_feedback( WP_REST_Request $req ) {
		$conv = SITEFAQ_Log::get( (string) $req->get_param( 'token' ) );
		$msg  = $conv ? SITEFAQ_Log::message( $conv, absint( $req->get_param( 'id' ) ) ) : null;
		if ( ! $msg || 'bot' !== $msg->role || 'answer' !== $msg->kind ) {
			return new WP_Error( 'sitefaq_not_found', __( 'Not found.', 'answerloom-faq-chat' ), array( 'status' => 404 ) );
		}
		$helpful = (int) $req->get_param( 'helpful' ) ? 1 : 0;
		if ( ! SITEFAQ_Log::feedback( $conv, $msg, $helpful ) ) {
			return rest_ensure_response( array( 'messages' => array() ) );
		}
		if ( $helpful ) {
			return rest_ensure_response( array( 'messages' => array() ) );
		}
		$lang = 'ar' === $conv->lang ? 'ar' : 'en';
		$text = 'ar' === $lang ? 'آسف أن الإجابة لم تكن مفيدة. جرّب صياغة السؤال بطريقة أخرى.' : __( "Sorry that didn't help. Try asking your question in another way.", 'answerloom-faq-chat' );
		$html = self::text_html( $text, true );
		$bid  = SITEFAQ_Log::add( $conv, 'bot', 'not_helpful', $html, array( 'reply_to' => $msg->reply_to ) );
		return rest_ensure_response( array( 'messages' => array( self::bot( $bid, $html, 'not_helpful', true ) ) ) );
	}


	public static function rest_history( WP_REST_Request $req ) {
		$conv = SITEFAQ_Log::get( (string) $req->get_param( 'token' ) );
		if ( ! $conv || strtotime( $conv->last_at . ' UTC' ) <= time() - SITEFAQ_Log::IDLE ) {
			return rest_ensure_response( array( 'token' => '', 'messages' => array() ) );
		}
		$out = array();
		foreach ( SITEFAQ_Log::messages( $conv->id, 60 ) as $m ) {
			if ( 'visitor' === $m->role ) {
				$out[] = array( 'role' => 'visitor', 'text' => $m->body );
			} elseif ( 'bot' === $m->role ) {
				$out[] = array(
					'id'       => (int) $m->id,
					'role'     => 'bot',
					'html'     => wp_kses_post( $m->body ),
					'feedback' => 'answer' === $m->kind && null === $m->helpful,
					'contact'  => false,
				);
			}
		}
		return rest_ensure_response( array( 'token' => $conv->token, 'messages' => $out ) );
	}
}
