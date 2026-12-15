<?php
/**
 * Plugin settings (one option, `sitefaq_settings`).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SITEFAQ_Settings {

	const OPTION = 'sitefaq_settings';

	private static $cache = null;

	public static function defaults() {
		return array(
			// General.
			'enabled'         => 1,
			'title'           => __( 'Ask us', 'answerloom-faq-chat' ),
			'show_on'         => 'all', // all | pages | none (shortcode only).
			'show_pages'      => array(),
			'position'        => 'right',
			'color'           => '#1d4ed8',
			// Appearance → Colors (defaults = the "Light" theme).
			'theme'              => 'light',
			'color_on'           => '#ffffff',
			'color_window'       => '#ffffff',
			'color_chat'         => '#fafafa',
			'color_bot_bg'       => '#ffffff',
			'color_bot_text'     => '#1f2937',
			'color_visitor_bg'   => '#1d4ed8',
			'color_visitor_text' => '#ffffff',
			'color_line'         => '#e5e7eb',
			// Appearance → Chat icon.
			'icon'               => 'chat',  // chat | headset | question | robot | sparkle | image.
			'icon_image'         => 0,       // Media Library attachment id when icon = image.
			'icon_fit'           => 'cover', // cover (fill the circle) | contain (whole image, on the main color).
			'icon_size'          => 'm',     // s | m | l.
			'icon_label_en'      => '',
			'icon_label_ar'      => '',
			'icon_effect'        => 'none',  // none | pulse | bounce (when the pop-up appears).
			// Appearance → Header.
			'header_avatar'      => 'none',  // none | icon (same as the chat icon) | image.
			'header_image'       => 0,
			'subtitle_en'        => '',
			'subtitle_ar'        => '',
			'online_dot'         => 0,
			// Appearance → Shape & size.
			'shape'              => 'rounded', // square | rounded | round.
			'win_size'           => 'normal',  // compact | normal | large.
			'offset_x'           => 20,        // px from the side of the screen.
			'offset_y'           => 20,        // px from the bottom of the screen.
			// Appearance → Text.
			'font'               => 'site',    // site | system | a key added with the sitefaq_fonts filter.
			'text_size'          => 'normal',  // small | normal | large.
			// Appearance → Question buttons.
			'q_style'            => 'outline', // outline | filled | soft.
			'q_layout'           => 'stack',   // stack (one under the other) | inline (side by side).
			'suggested'       => 4,
			'starters_en'     => '',
			'starters_ar'     => '',
			'different_btn'   => 1,
			'different_en'    => 'I have a different question',
			'different_ar'    => 'لدي سؤال آخر',
			'teaser'          => 1,
			'starters_place'  => 'above', // Questions: above (over the chat icon) | inside (in the conversation) | both.
			'greeting_place'  => 'both',  // Greeting text: above | inside | both.
			'teaser_delay'    => 3,
			'welcome_en'      => "👋 Hi! I'm your assistant. Ask me anything about our website, services or common questions.",
			'welcome_ar'      => '👋 مرحبًا! أنا مساعدك. اسألني أي شيء عن موقعنا أو خدماتنا أو الأسئلة الشائعة.',
			'noanswer_en'     => "Sorry, I couldn't find an answer to that on our website. Please try asking in another way, or contact us directly.",
			'noanswer_ar'     => 'عذرًا، لم أجد إجابة لهذا السؤال على موقعنا. جرّب صياغة السؤال بطريقة أخرى، أو تواصل معنا مباشرة.',
			'blocked_en'      => "I can't see or share personal records such as grades, GPA, payments or account details. Please sign in to your account, or contact us directly.",
			'blocked_ar'      => 'لا أستطيع الاطلاع على البيانات الشخصية أو مشاركتها مثل الدرجات أو المعدل أو المدفوعات أو بيانات الحساب. يرجى الدخول إلى حسابك، أو التواصل معنا مباشرة.',
			'thanks_en'       => "You're welcome! Is there anything else I can help with?",
			'thanks_ar'       => 'على الرحب والسعة! هل يمكنني مساعدتك في شيء آخر؟',
			// Content.
			'post_types'      => array( 'sitefaq_faq', 'page', 'post' ), // The free edition always uses FAQs only (see fixed()).
			'exclude_ids'     => array(),
			'exclude_terms'   => array(),
			'skip_shortcodes' => "woocommerce_my_account\nwoocommerce_checkout\nwoocommerce_cart",
			'min_match'       => 60,
			'synonyms'        => implode( "\n", self::default_synonyms() ),
			'faq_page'        => 0,
			// Privacy & safety.
			'guard_phrases'   => implode( "\n", SITEFAQ_Guard::default_phrases() ),
			'guard_topics'    => implode( "\n", SITEFAQ_Guard::default_topics() ),
			'guard_markers'   => implode( "\n", SITEFAQ_Guard::default_markers() ),
			'block_ids'       => 1,
			'rate_per_hour'   => 30,
			'max_length'      => 500,
			'log_days'        => 180,
			'mask_log'        => 1,
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
			// Settings saved before 1.15.0 name the FAQ type with the old prefix.
			self::$cache['post_types'] = array_values( array_unique( array_map(
				function ( $t ) {
					return 'sfa_faq' === $t ? 'sitefaq_faq' : $t;
				},
				(array) self::$cache['post_types']
			) ) );
			self::$cache = array_merge( self::$cache, self::fixed( self::$cache ) );
		}
		return self::$cache;
	}

	/**
	 * Settings this edition does not let you change keep their standard values here,
	 * even if another edition saved something else before.
	 */
	private static function fixed( array $s ) {
		$themes = self::themes();
		$theme  = isset( $themes[ $s['theme'] ] ) ? $s['theme'] : 'light';
		$fixed  = array(
			'post_types'      => array( 'sitefaq_faq' ),
			'exclude_ids'     => array(),
			'exclude_terms'   => array(),
			'skip_shortcodes' => '',
			'faq_page'        => 0,
			'show_on'         => 'pages' === $s['show_on'] ? 'pages' : 'all',
			'starters_place'  => 'above',
			'greeting_place'  => 'both',
			'teaser'          => 1,
			'theme'           => $theme,
			'icon'            => isset( self::icons()[ $s['icon'] ] ) ? $s['icon'] : 'chat',
			'icon_image'      => 0,
			'icon_fit'        => 'cover',
			'header_avatar'   => 'none',
			'header_image'    => 0,
			'subtitle_en'     => '',
			'subtitle_ar'     => '',
			'online_dot'      => 0,
			'shape'           => 'rounded',
			'win_size'        => 'normal',
			'offset_x'        => 20,
			'offset_y'        => 20,
			'q_style'         => 'outline',
			'q_layout'        => 'stack',
		);
		foreach ( array_keys( self::color_fields() ) as $k ) {
			$fixed[ $k ] = $themes[ $theme ][ $k ];
		}
		return $fixed;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function update( array $values ) {
		$saved = get_option( self::OPTION, array() );
		$saved = array_merge( is_array( $saved ) ? $saved : array(), $values );
		update_option( self::OPTION, $saved, false );
		self::$cache = null;
	}

	/** Starter synonym groups for a university site (one group per line, words separated by commas). */
	public static function default_synonyms() {
		return array(
			'fee, fees, tuition, cost, price, expenses, مصروفات, مصاريف, رسوم, تكلفة, تكاليف, سعر',
			'apply, application, admission, admissions, enroll, enrollment, تقديم, قبول, التحاق',
			'register, registration, تسجيل',
			'semester, term, فصل, ترم',
			'schedule, timetable, calendar, جدول, مواعيد',
			'dorm, dorms, dormitory, housing, accommodation, residence, سكن, إسكان',
			'scholarship, scholarships, grant, discount, منحة, منح, خصم',
			'document, documents, papers, certificates, أوراق, مستندات, وثائق',
			'major, program, programme, specialization, تخصص, برنامج',
			'contact, phone, call, تواصل, اتصال, هاتف',
			'library, مكتبة',
			'location, address, where, campus, عنوان, مكان, موقع',
		);
	}

	/** Use these values for the rest of this request only (nothing is saved). */
	public static function runtime( array $values ) {
		self::all();
		self::$cache = array_merge( self::$cache, $values );
	}

	/** Text setting in the visitor's language (`en` or `ar`). */
	public static function text( $base, $lang ) {
		$value = self::get( $base . '_' . ( 'ar' === $lang ? 'ar' : 'en' ) );
		if ( '' === trim( (string) $value ) ) {
			$value = self::get( $base . '_en' );
		}
		return (string) $value;
	}

	/**
	 * Where the greeting + starter questions appear: above (over the chat icon), inside, or both.
	 * Sites from 1.1.0 that turned the pop-up off keep "inside".
	 */
	public static function starters_place() {
		return 'above';
	}

	/** Color fields of the Appearance tab: key => label. */
	public static function color_fields() {
		return array(
			'color'              => __( 'Main color (header, chat icon, buttons)', 'answerloom-faq-chat' ),
			'color_on'           => __( 'Text on the main color', 'answerloom-faq-chat' ),
			'color_window'       => __( 'Window background (pop-up, question box)', 'answerloom-faq-chat' ),
			'color_chat'         => __( 'Conversation background', 'answerloom-faq-chat' ),
			'color_bot_bg'       => __( "Assistant's bubbles", 'answerloom-faq-chat' ),
			'color_bot_text'     => __( "Assistant's text (and general text)", 'answerloom-faq-chat' ),
			'color_visitor_bg'   => __( "Visitor's bubbles", 'answerloom-faq-chat' ),
			'color_visitor_text' => __( "Visitor's text", 'answerloom-faq-chat' ),
			'color_line'         => __( 'Borders and lines', 'answerloom-faq-chat' ),
		);
	}

	/** Built-in chat icons: key => array( label, SVG path on a 24×24 grid ). */
	public static function icons() {
		return array(
			'chat'     => array( __( 'Chat bubble', 'answerloom-faq-chat' ), 'M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-5 4v-4H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm3 6.5a1.5 1.5 0 1 0 0 .01zm5 0a1.5 1.5 0 1 0 0 .01zm5 0a1.5 1.5 0 1 0 0 .01z' ),
			'headset'  => array( __( 'Headset', 'answerloom-faq-chat' ), 'M12 1a9 9 0 0 0-9 9v7c0 1.66 1.34 3 3 3h3v-8H5v-2a7 7 0 0 1 14 0v2h-4v8h4v1h-7v2h6c1.66 0 3-1.34 3-3V10a9 9 0 0 0-9-9z' ),
			'question' => array( __( 'Question mark', 'answerloom-faq-chat' ), 'M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 17h-2v-2h2v2zm2.07-7.75l-.9.92C13.45 12.9 13 13.5 13 15h-2v-.5c0-1.1.45-2.1 1.17-2.83l1.24-1.26c.37-.36.59-.86.59-1.41 0-1.1-.9-2-2-2s-2 .9-2 2H8c0-2.21 1.79-4 4-4s4 1.79 4 4c0 .88-.36 1.68-.93 2.25z' ),
			'robot'    => array( __( 'Robot', 'answerloom-faq-chat' ), 'M20 9V7c0-1.1-.9-2-2-2h-3c0-1.66-1.34-3-3-3S9 3.34 9 5H6c-1.1 0-2 .9-2 2v2c-1.66 0-3 1.34-3 3s1.34 3 3 3v4c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2v-4c1.66 0 3-1.34 3-3s-1.34-3-3-3zM7.5 11.5c0-.83.67-1.5 1.5-1.5s1.5.67 1.5 1.5S9.83 13 9 13s-1.5-.67-1.5-1.5zM16 17H8v-2h8v2zm-1-4c-.83 0-1.5-.67-1.5-1.5S14.17 10 15 10s1.5.67 1.5 1.5S15.83 13 15 13z' ),
			'sparkle'  => array( __( 'Sparkle (AI)', 'answerloom-faq-chat' ), 'M11 2l2.1 5.9L19 10l-5.9 2.1L11 18l-2.1-5.9L3 10l5.9-2.1L11 2zm7.5 11l1.05 2.95L22.5 17l-2.95 1.05L18.5 21l-1.05-2.95L14.5 17l2.95-1.05L18.5 13z' ),
		);
	}

	/** Launcher label in the site language ('' = icon only). */
	public static function icon_label( $lang ) {
		$v = trim( (string) self::get( 'icon_label_' . ( 'ar' === $lang ? 'ar' : 'en' ) ) );
		if ( '' === $v && 'ar' === $lang ) {
			$v = trim( (string) self::get( 'icon_label_en' ) );
		}
		return $v;
	}

	/** URL of the own icon image, or '' when not set / not an image. */
	public static function icon_image_url() {
		$id = (int) self::get( 'icon_image' );
		if ( 'image' !== self::get( 'icon' ) || ! $id || ! wp_attachment_is_image( $id ) ) {
			return '';
		}
		$src = wp_get_attachment_image_src( $id, 'thumbnail' );
		return $src ? $src[0] : '';
	}

	/** Header subtitle in the site language ('' = none). */
	public static function subtitle( $lang ) {
		$v = trim( (string) self::get( 'subtitle_' . ( 'ar' === $lang ? 'ar' : 'en' ) ) );
		if ( '' === $v && 'ar' === $lang ) {
			$v = trim( (string) self::get( 'subtitle_en' ) );
		}
		return $v;
	}

	/** Image URL of an attachment id (thumbnail) or ''. */
	public static function image_url( $id ) {
		$id = (int) $id;
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			return '';
		}
		$src = wp_get_attachment_image_src( $id, 'thumbnail' );
		return $src ? $src[0] : '';
	}

	/** Ready-made color themes. */
	public static function themes() {
		return array(
			'light'      => array(
				'label' => __( 'Light', 'answerloom-faq-chat' ),
				'color' => '#1d4ed8', 'color_on' => '#ffffff', 'color_window' => '#ffffff', 'color_chat' => '#fafafa', 'color_bot_bg' => '#ffffff',
				'color_bot_text' => '#1f2937', 'color_visitor_bg' => '#1d4ed8', 'color_visitor_text' => '#ffffff', 'color_line' => '#e5e7eb',
			),
			'dark'       => array(
				'label' => __( 'Dark', 'answerloom-faq-chat' ),
				'color' => '#3b82f6', 'color_on' => '#ffffff', 'color_window' => '#111827', 'color_chat' => '#0b1220', 'color_bot_bg' => '#1f2937',
				'color_bot_text' => '#f3f4f6', 'color_visitor_bg' => '#3b82f6', 'color_visitor_text' => '#ffffff', 'color_line' => '#374151',
			),
		);
	}

	/** Corner styles: key => label + radii (window, bubbles, buttons/inputs, chat icon). */
	public static function shapes() {
		return array(
			'square'  => array( 'label' => __( 'Square', 'answerloom-faq-chat' ), 'radius' => '4px', 'bubble' => '6px', 'ctrl' => '4px', 'launch' => '14px' ),
			'rounded' => array( 'label' => __( 'Rounded', 'answerloom-faq-chat' ), 'radius' => '14px', 'bubble' => '12px', 'ctrl' => '10px', 'launch' => '999px' ),
			'round'   => array( 'label' => __( 'Very round', 'answerloom-faq-chat' ), 'radius' => '24px', 'bubble' => '20px', 'ctrl' => '999px', 'launch' => '999px' ),
		);
	}

	/** Window sizes: key => label + width/height. */
	public static function win_sizes() {
		return array(
			'compact' => array( 'label' => __( 'Compact', 'answerloom-faq-chat' ), 'w' => 330, 'h' => 480 ),
			'normal'  => array( 'label' => __( 'Normal', 'answerloom-faq-chat' ), 'w' => 370, 'h' => 540 ),
			'large'   => array( 'label' => __( 'Large', 'answerloom-faq-chat' ), 'w' => 420, 'h' => 640 ),
		);
	}

	/**
	 * Fonts: key => label, CSS family, note. Nothing is downloaded from other websites.
	 * Add-ons can add fonts they bundle with the 'sitefaq_fonts' filter.
	 */
	public static function fonts() {
		$fallback = 'system-ui, -apple-system, "Segoe UI", Roboto, "Noto Sans", "Noto Sans Arabic", Tahoma, Arial, sans-serif';
		return (array) apply_filters(
			'sitefaq_fonts',
			array(
				'site'   => array( 'label' => __( "The website's font", 'answerloom-faq-chat' ), 'css' => 'inherit', 'note' => __( 'Same as your theme (default).', 'answerloom-faq-chat' ) ),
				'system' => array( 'label' => __( 'System font', 'answerloom-faq-chat' ), 'css' => $fallback, 'note' => __( "The visitor's device font. Fast, nothing to download.", 'answerloom-faq-chat' ) ),
			)
		);
	}

	/** Base text sizes in px. */
	public static function text_sizes() {
		return array(
			'small'  => array( 'label' => __( 'Small', 'answerloom-faq-chat' ), 'px' => 14 ),
			'normal' => array( 'label' => __( 'Normal', 'answerloom-faq-chat' ), 'px' => 15 ),
			'large'  => array( 'label' => __( 'Large', 'answerloom-faq-chat' ), 'px' => 16.5 ),
		);
	}

	/** Blend two hex colors ($t = share of $b). */
	public static function mix( $a, $b, $t ) {
		$a = ltrim( (string) $a, '#' );
		$b = ltrim( (string) $b, '#' );
		if ( 6 !== strlen( $a ) || 6 !== strlen( $b ) ) {
			return '#' . ( 6 === strlen( $a ) ? $a : '6b7280' );
		}
		$out = '#';
		for ( $i = 0; $i < 6; $i += 2 ) {
			$x    = hexdec( substr( $a, $i, 2 ) );
			$y    = hexdec( substr( $b, $i, 2 ) );
			$out .= str_pad( dechex( (int) round( $x + ( $y - $x ) * $t ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/** CSS custom properties for the chat widget (inline style attribute). */
	public static function css_vars( array $s = null ) {
		$s    = $s ? $s : self::all();
		$d    = self::defaults();
		$c    = array();
		foreach ( array_keys( self::color_fields() ) as $k ) {
			$v       = sanitize_hex_color( isset( $s[ $k ] ) ? $s[ $k ] : '' );
			$c[ $k ] = $v ? $v : $d[ $k ];
		}
		$vars = array(
			'--sitefaq-color'      => $c['color'],
			'--sitefaq-on'         => $c['color_on'],
			'--sitefaq-bg'         => $c['color_window'],
			'--sitefaq-chat-bg'    => $c['color_chat'],
			'--sitefaq-bot-bg'     => $c['color_bot_bg'],
			'--sitefaq-bot-text'   => $c['color_bot_text'],
			'--sitefaq-text'       => $c['color_bot_text'],
			'--sitefaq-vis-bg'     => $c['color_visitor_bg'],
			'--sitefaq-vis-text'   => $c['color_visitor_text'],
			'--sitefaq-line'       => $c['color_line'],
			'--sitefaq-muted'      => self::mix( $c['color_bot_text'], $c['color_window'], 0.42 ),
			'--sitefaq-soft'       => self::mix( $c['color_bot_text'], $c['color_window'], 0.92 ),
			'--sitefaq-input-line' => self::mix( $c['color_bot_text'], $c['color_window'], 0.75 ),
			'--sitefaq-tint'       => self::mix( $c['color'], $c['color_window'], 0.88 ),
		);
		$shapes = self::shapes();
		$shape  = isset( $s['shape'], $shapes[ $s['shape'] ] ) ? $shapes[ $s['shape'] ] : $shapes['rounded'];
		$sizes  = self::win_sizes();
		$size   = isset( $s['win_size'], $sizes[ $s['win_size'] ] ) ? $sizes[ $s['win_size'] ] : $sizes['normal'];
		$vars  += array(
			'--sitefaq-radius'   => $shape['radius'],
			'--sitefaq-r-bubble' => $shape['bubble'],
			'--sitefaq-r-ctrl'   => $shape['ctrl'],
			'--sitefaq-r-launch' => $shape['launch'],
			'--sitefaq-w'        => $size['w'] . 'px',
			'--sitefaq-h'        => $size['h'] . 'px',
			'--sitefaq-x'        => max( 0, min( 200, (int) ( isset( $s['offset_x'] ) ? $s['offset_x'] : 20 ) ) ) . 'px',
			'--sitefaq-y'        => max( 0, min( 200, (int) ( isset( $s['offset_y'] ) ? $s['offset_y'] : 20 ) ) ) . 'px',
		);
		$fonts            = self::fonts();
		$tsz              = self::text_sizes();
		$vars['--sitefaq-font'] = isset( $s['font'], $fonts[ $s['font'] ] ) ? $fonts[ $s['font'] ]['css'] : 'inherit';
		$vars['--sitefaq-fs']   = ( isset( $s['text_size'], $tsz[ $s['text_size'] ] ) ? $tsz[ $s['text_size'] ]['px'] : 15 ) . 'px';
		$css = '';
		foreach ( $vars as $k => $v ) {
			$css .= $k . ':' . $v . ';';
		}
		return $css;
	}

	/** Where the greeting text appears: above | inside | both (follows the old pop-up switch on 1.1.0 sites). */
	public static function greeting_place() {
		return 'both';
	}

	/** Lines of a textarea setting, trimmed, empty lines removed. */
	public static function lines( $key ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) self::get( $key ) );
		return array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
	}
}
