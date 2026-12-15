<?php
/**
 * Personal-data guard: questions about one person's records are never answered.
 * The plugin has no access to user records anyway; this stops the question early
 * and gives the visitor the "personal-data question" message.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SITEFAQ_Guard {

	/** Always blocked (matched on whole words, after normalising). */
	public static function default_phrases() {
		return array(
			'my gpa', 'my grade', 'my grades', 'my mark', 'my marks', 'my result', 'my results', 'my score', 'my transcript',
			'my payment', 'my payments', 'my balance', 'my fees', 'my invoice', 'my tuition', 'my installment', 'my scholarship',
			'my account', 'my password', 'my username', 'my student id', 'my student number', 'my id number', 'my attendance',
			'my absences', 'my registration', 'my courses', 'my record', 'my records', 'my certificate', 'my documents',
			'did i pass', 'did i fail', 'how much do i owe', 'do i owe', 'what do i owe',
			'معدلي', 'درجاتي', 'درجتي', 'نتيجتي', 'نتايجي', 'نتائجي', 'علاماتي', 'تقديري', 'مصروفاتي', 'مصاريفي', 'رسومي', 'فاتورتي',
			'حسابي', 'كلمة السر', 'كلمة المرور', 'رقمي الجامعي', 'كودي', 'حضوري', 'غيابي', 'كشف درجاتي', 'سجلي', 'مدفوعاتي',
			'قسطي', 'اقساطي', 'منحتي', 'شهادتي', 'هل نجحت', 'هل رسبت', 'عليا كام', 'علي كام',
		);
	}

	/** Blocked when the question is also about a person (see markers). */
	public static function default_topics() {
		return array(
			'gpa', 'grade', 'grades', 'mark', 'marks', 'result', 'results', 'score', 'transcript', 'payment', 'payments', 'paid',
			'balance', 'fee', 'fees', 'invoice', 'tuition', 'installment', 'attendance', 'absence', 'absences', 'scholarship',
			'password', 'account', 'record', 'records',
			'معدل', 'درجات', 'درجه', 'نتيجه', 'علامات', 'مصروفات', 'مصاريف', 'رسوم', 'فاتوره', 'حضور', 'غياب', 'منحه', 'حساب', 'اقساط', 'سجل',
		);
	}

	/** Words that make a topic personal ("my", "his"…). */
	public static function default_markers() {
		return array(
			'my', 'mine', 'myself', 'his', 'her', 'their', 'student number', 'student id',
			'عندي', 'بتاعي', 'بتاعتي', 'خاصتي', 'لدي', 'ليا', 'بتاعه', 'بتاعته', 'بتاعها', 'الطالب رقم',
		);
	}

	/**
	 * Check a question. Returns '' when allowed, else the reason:
	 * 'phrase' | 'topic' | 'identifier'.
	 */
	public static function check( $question ) {
		$norm = ' ' . SITEFAQ_Text::normalize( $question ) . ' ';
		foreach ( SITEFAQ_Settings::lines( 'guard_phrases' ) as $p ) {
			$p = SITEFAQ_Text::normalize( $p );
			if ( '' !== $p && false !== strpos( $norm, ' ' . $p . ' ' ) ) {
				return 'phrase';
			}
		}
		$topic = false;
		foreach ( SITEFAQ_Settings::lines( 'guard_topics' ) as $t ) {
			$t = SITEFAQ_Text::normalize( $t );
			if ( '' !== $t && false !== strpos( $norm, ' ' . $t . ' ' ) ) {
				$topic = true;
				break;
			}
		}
		if ( $topic ) {
			foreach ( SITEFAQ_Settings::lines( 'guard_markers' ) as $m ) {
				$m = SITEFAQ_Text::normalize( $m );
				if ( '' !== $m && false !== strpos( $norm, ' ' . $m . ' ' ) ) {
					return 'topic';
				}
			}
		}
		if ( SITEFAQ_Settings::get( 'block_ids' ) && self::has_identifier( $question ) ) {
			return 'identifier';
		}
		return '';
	}

	/** Email address, an ID like "abc-10001", or a long number (ID, phone, card). */
	public static function has_identifier( $s ) {
		$s = (string) $s;
		return (bool) (
			preg_match( '/[^\s@]+@[^\s@]+\.[a-z]{2,}/i', $s )
			|| preg_match( '/\b[a-z]{2,10}-\d{3,}\b/i', $s )
			|| preg_match( '/\d[\d\s-]{4,}\d/', strtr( $s, array( '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) ) )
		);
	}

	/** Hide emails and long numbers before a message is written to the log. */
	public static function mask( $s ) {
		$s = preg_replace( '/[^\s@]+@[^\s@]+\.[a-z]{2,}/i', '[email]', (string) $s );
		$s = preg_replace( '/\b([a-z]{2,10})-\d{3,}\b/i', '$1-[number]', $s );
		return preg_replace( '/\d[\d\s-]{4,}\d/', '[number]', $s );
	}
}
