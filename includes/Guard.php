<?php
/**
 * Stops bots that fill in the site's forms, before any email goes out.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Spam guard for form plugins and WooCommerce checkout.
 *
 * A small script adds hidden fields to supported forms: a trap field that
 * people never see, a signed token fetched after the page loads (so it works
 * with page caching), and a small proof-of-work the browser solves while the
 * visitor types. On submit, those signals are scored together with the
 * content (links, foreign scripts, gibberish names, throwaway addresses,
 * Gmail addresses with random dots, the site's own comment blocklist,
 * Akismet when set up), whether the visitor came through Tor, and how often
 * the same visitor, mailbox or message came in. Submissions that score 100
 * or more are refused before the form plugin sends any email, and kept in a
 * local log so the site owner can put back anything blocked by mistake.
 *
 * WordPress's own registration, lost password and comment forms are
 * covered too: bots use them to make the site email addresses they type.
 * The trap field's name differs on every site, and logged-in admins see a
 * small note under each form saying whether it is protected.
 */
final class Guard {

	const LOG       = 'digimail_smtp_guard_log';
	const STATS     = 'digimail_smtp_guard_stats';
	const SEEN      = 'digimail_smtp_guard_seen';
	const SECRET    = 'digimail_smtp_guard_secret';
	const ALLOW     = 'digimail_smtp_guard_allow';
	const TOR       = 'digimail_smtp_guard_tor';
	const TOR_CRON  = 'digimail_smtp_guard_tor';
	const THRESHOLD = 100;
	const MAX_LOG   = 300;
	const POW_MAX   = 20000;
	const TOKEN_TTL = 43200;

	/**
	 * Reasons that alone prove a bot. Only these block WooCommerce orders.
	 */
	const HARD = array( 'honeypot', 'forged', 'bad_pow', 'reused', 'no_js' );

	/**
	 * WordPress and WooCommerce account forms: a person blocked there is not
	 * a form contact, so "not spam" does not add them to the contact list.
	 */
	const CORE = array( 'wp-register', 'wp-lostpassword', 'wp-comments', 'woo-register' );

	/**
	 * Verdict of the current request, once a form was checked.
	 *
	 * @var array|null
	 */
	private static $verdict = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		if ( ! self::enabled() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( self::TOR_CRON, array( __CLASS__, 'refresh_tor' ) );
		add_filter( 'wpcf7_spam', array( __CLASS__, 'cf7' ), 20, 2 );
		add_filter( 'wpforms_process_initial_errors', array( __CLASS__, 'wpforms' ), 20, 2 );
		add_action( 'elementor_pro/forms/validation', array( __CLASS__, 'elementor' ), 20, 2 );
		add_filter( 'fluentform/validation_errors', array( __CLASS__, 'fluent' ), 20, 4 );
		add_filter( 'gform_entry_is_spam', array( __CLASS__, 'gravity' ), 20, 3 );
		add_filter( 'ninja_forms_submit_data', array( __CLASS__, 'ninja' ), 20 );
		add_filter( 'frm_validate_entry', array( __CLASS__, 'formidable' ), 20, 2 );
		add_filter( 'bricks/form/validate', array( __CLASS__, 'bricks' ), 20, 2 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'woo' ), 20, 2 );
		$g = Options::get( 'guard' );
		if ( ! empty( $g['core'] ) ) {
			add_action( 'login_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
			add_filter( 'registration_errors', array( __CLASS__, 'register' ), 20, 3 );
			add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'woo_register' ), 20, 3 );
			add_action( 'lostpassword_post', array( __CLASS__, 'lostpassword' ), 20, 2 );
			add_filter( 'pre_comment_approved', array( __CLASS__, 'comment' ), 20, 2 );
		}
	}

	/**
	 * Whether the guard is on.
	 *
	 * @return bool
	 */
	public static function enabled() {
		$g = Options::get( 'guard' );
		return ! empty( $g['enabled'] );
	}

	/**
	 * Public route: a fresh token for the form script.
	 */
	public static function routes() {
		register_rest_route(
			Rest::NS,
			'/guard',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'token_route' ),
				// Public on purpose: visitors' browsers fetch a short-lived signed
				// form token here before submitting. It reads no data and saves nothing.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Hands out a token. POST so that no cache keeps one for everybody.
	 *
	 * @return WP_REST_Response
	 */
	public static function token_route() {
		nocache_headers();
		$r = new WP_REST_Response( self::issue() );
		$r->header( 'Cache-Control', 'no-store, max-age=0' );
		return $r;
	}

	/**
	 * Loads the form script on the front end.
	 */
	public static function enqueue() {
		$g   = Options::get( 'guard' );
		$cfg = array(
			'url'  => rest_url( Rest::NS . '/guard' ),
			'trap' => self::trap_name(),
			'core' => ! empty( $g['core'] ),
		);
		if ( ! empty( $g['badge'] ) && current_user_can( 'manage_options' ) ) {
			// Only for admins (their pages are not cached for visitors).
			$cfg['badge'] = array(
				'checking' => __( 'DigiMail spam guard: checking this form…', 'digimail-smtp' ),
				'ok'       => __( 'Protected by the DigiMail spam guard. Only admins see this note.', 'digimail-smtp' ),
				/* translators: %s: address of the token route. */
				'failed'   => sprintf( __( 'DigiMail spam guard could not get its token, so real visitors may be refused. Check that no cache or security plugin blocks %s.', 'digimail-smtp' ), rest_url( Rest::NS . '/guard' ) ),
				'none'     => __( 'This form is not protected by the DigiMail spam guard (its form plugin is not supported yet). Only admins see this note.', 'digimail-smtp' ),
			);
		}
		wp_enqueue_script( 'digimail-smtp-guard', plugins_url( 'assets/guard.js', DIGIMAIL_SMTP_FILE ), array(), DIGIMAIL_SMTP_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script( 'digimail-smtp-guard', 'window.digimailSmtpGuard=' . wp_json_encode( $cfg ) . ';', 'before' );
	}

	/**
	 * This site's own name for the trap field, so a bot written against the
	 * plugin cannot simply leave a known field empty. It looks like a field a
	 * bot wants to fill, and starts with "_" so form plugins do not store it.
	 *
	 * @return string
	 */
	public static function trap_name() {
		$h     = hash_hmac( 'sha256', 'trap-field', self::secret() );
		$words = array( 'website', 'url', 'homepage', 'web_address', 'site_link', 'company_url' );
		return '_' . $words[ hexdec( substr( $h, 0, 2 ) ) % count( $words ) ] . '_' . substr( $h, 2, 4 );
	}

	// ---------- token ----------

	/**
	 * Secret used to sign tokens.
	 *
	 * @return string
	 */
	private static function secret() {
		$s = get_option( self::SECRET );
		if ( ! is_string( $s ) || strlen( $s ) < 32 ) {
			$s = wp_generate_password( 64, true, true );
			update_option( self::SECRET, $s, false );
		}
		return $s;
	}

	/**
	 * A new token: the browser must find the number behind the challenge.
	 *
	 * @return array
	 */
	public static function issue() {
		$ts        = time();
		$salt      = wp_generate_password( 16, false ) . '.' . $ts . '.';
		$challenge = hash( 'sha256', $salt . wp_rand( 0, self::POW_MAX ) );
		return array(
			'salt'      => $salt,
			'challenge' => $challenge,
			'max'       => self::POW_MAX,
			'sig'       => hash_hmac( 'sha256', $salt . $challenge, self::secret() ),
		);
	}

	/**
	 * Checks a token sent back with a form.
	 *
	 * @param string $raw JSON from the hidden field.
	 * @return array{state:string,age:int} state: ok | pending | missing | expired | forged | bad_pow | no_pow | reused.
	 */
	public static function verify( $raw ) {
		if ( preg_match( '/^([pe])(\d{1,9})$/', (string) $raw, $m ) ) {
			// Sent before the token arrived (p), or the token request failed (e):
			// how long the page had been open.
			return array(
				'state' => 'p' === $m[1] ? 'pending' : 'unreachable',
				'age'   => (int) floor( (int) $m[2] / 1000 ),
			);
		}
		$c = json_decode( (string) $raw, true );
		if ( ! is_array( $c ) || empty( $c['salt'] ) || empty( $c['challenge'] ) || empty( $c['sig'] ) ) {
			return array(
				'state' => 'missing',
				'age'   => 0,
			);
		}
		$salt  = (string) $c['salt'];
		$parts = explode( '.', $salt );
		$ok    = 3 === count( $parts ) && ctype_digit( $parts[1] )
			&& hash_equals( hash_hmac( 'sha256', $salt . (string) $c['challenge'], self::secret() ), (string) $c['sig'] );
		if ( ! $ok ) {
			return array(
				'state' => 'forged',
				'age'   => 0,
			);
		}
		$age = time() - (int) $parts[1];
		if ( $age < 0 || $age > self::TOKEN_TTL ) {
			return array(
				'state' => 'expired',
				'age'   => $age,
			);
		}
		$num = isset( $c['num'] ) ? (int) $c['num'] : -1;
		if ( $num < 0 ) {
			// The browser could not solve it (no Web Crypto, only over plain HTTP).
			$state = is_ssl() ? 'no_pow' : 'ok';
		} else {
			$state = hash_equals( (string) $c['challenge'], hash( 'sha256', $salt . $num ) ) ? 'ok' : 'bad_pow';
		}
		if ( 'ok' === $state ) {
			// A token may come back a few times (the visitor fixes a field and
			// sends again), never many.
			$key  = 'digimail_smtp_gt_' . md5( $salt );
			$used = (int) get_transient( $key );
			set_transient( $key, $used + 1, self::TOKEN_TTL );
			if ( $used >= 3 ) {
				$state = 'reused';
			}
		}
		return array(
			'state' => $state,
			'age'   => $age,
		);
	}

	/**
	 * Sanitizes a posted value or a nested array of them. Link targets are
	 * kept as plain text first, so the link checks still see them.
	 *
	 * @param mixed $v Raw value (already unslashed).
	 * @return string|array
	 */
	private static function clean( $v ) {
		if ( is_array( $v ) ) {
			return array_map( array( __CLASS__, 'clean' ), $v );
		}
		if ( ! is_scalar( $v ) ) {
			return '';
		}
		$s = preg_replace( '/<a\s[^>]*href\s*=\s*["\']?([^"\'\s>]+)[^>]*>/i', ' $1 ', (string) $v );
		return sanitize_textarea_field( (string) $s );
	}

	/**
	 * One of the fields guard.js adds to a form, sanitized. Reads the current
	 * name and the one used before 2.4.1, so cached pages keep working.
	 *
	 * @param array  $post Posted data.
	 * @param string $name url, js, t or i.
	 * @return string
	 */
	private static function field( array $post, $name ) {
		foreach ( array( '_digimail_smtp_' . $name, '_dms_' . $name ) as $key ) {
			if ( isset( $post[ $key ] ) && is_scalar( $post[ $key ] ) ) {
				return sanitize_text_field( wp_unslash( (string) $post[ $key ] ) );
			}
		}
		return '';
	}

	/**
	 * The trap field: this site's name, or the fixed names used before 2.9.0
	 * (pages cached with the old script).
	 *
	 * @param array $post Posted data.
	 * @return string
	 */
	private static function trap( array $post ) {
		$name = self::trap_name();
		if ( isset( $post[ $name ] ) && is_scalar( $post[ $name ] ) ) {
			return sanitize_text_field( wp_unslash( (string) $post[ $name ] ) );
		}
		return self::field( $post, 'url' );
	}

	// ---------- scoring ----------

	/**
	 * Scores a submission.
	 *
	 * @param string $source  Plugin slug.
	 * @param string $form    Form title.
	 * @param array  $fields  List of key, type, value.
	 * @param array  $opts    js: the script's fields reach this plugin; content: check the text;
	 *                        post: where the script's fields are, when not in $_POST.
	 * @return array{spam:bool,score:int,reasons:string[],person:array}
	 */
	public static function check( $source, $form, array $fields, array $opts = array() ) {
		$opts    = array_merge(
			array(
				'js'      => true,
				'content' => true,
			),
			$opts
		);
		foreach ( $fields as $i => $f ) {
			$fields[ $i ]['value'] = isset( $f['value'] ) ? self::clean( $f['value'] ) : '';
		}
		$p       = Contacts::pick( $fields );
		$score   = 0;
		$reasons = array();
		$add     = static function ( $points, $why ) use ( &$score, &$reasons ) {
			$score    += $points;
			$reasons[] = $why;
		};

		// Only the four fields added by guard.js are read here, each sanitized.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- public forms; the form plugin checks its own nonce.
		$post  = isset( $opts['post'] ) && is_array( $opts['post'] ) ? $opts['post'] : $_POST;
		$hp    = trim( self::trap( $post ) );
		$js    = '' !== self::field( $post, 'js' );
		$token = self::field( $post, 't' );
		$moves = absint( self::field( $post, 'i' ) );

		$allowed = '' !== $p['email'] && in_array( strtolower( $p['email'] ), self::allowlist(), true );

		if ( '' !== $hp ) {
			$add( 100, 'honeypot' );
		}
		if ( $opts['js'] ) {
			if ( ! $js ) {
				// Forms that worked with the script before never come without it,
				// unless a bot posts straight to the site.
				$add( self::seen( $source ) ? 100 : 20, 'no_js' );
			} else {
				$t = self::verify( $token );
				switch ( $t['state'] ) {
					case 'ok':
						self::mark_seen( $source );
						if ( $t['age'] < 2 ) {
							$add( 70, 'too_fast' );
						} elseif ( $t['age'] < 4 ) {
							$add( 30, 'fast' );
						}
						break;
					case 'pending':
					case 'unreachable':
						// Sent before a token arrived, or the browser could not fetch
						// one. Where this form gets tokens normally, real visitors do
						// not do that (and can reload and send again); a bot faking
						// the script does.
						if ( 'pending' === $t['state'] && $t['age'] < 3 ) {
							$add( 70, 'too_fast' );
						} else {
							$add( self::seen( $source ) ? 100 : 30, 'no_token' );
						}
						break;
					case 'expired':
						$add( 20, 'no_token' );
						break;
					case 'missing':
						// guard.js always sends a token or says why there is none:
						// the script marker without one was not sent by the script.
						$add( 100, 'forged' );
						break;
					case 'no_pow':
						$add( 40, 'no_pow' );
						break;
					default:
						$add( 100, $t['state'] );
				}
				if ( 0 === $moves ) {
					$add( 40, 'no_interaction' );
				}
			}
		}

		$ip = self::ip();
		$n  = self::count_ip( $ip );
		if ( $n['hour'] >= 15 ) {
			$add( 100, 'flood' );
		} elseif ( $n['ten'] >= 5 ) {
			$add( 60, 'too_many' );
		}
		if ( self::tor( $ip ) ) {
			// Tor gives a bot a new IP for each submission, so the limits above
			// never trip. Real visitors of these sites almost never use it.
			$add( 60, 'tor' );
		}

		if ( $opts['content'] && ! $allowed ) {
			self::content( $p, $add );
			if ( self::repeated( $p['text'], $ip ) ) {
				$add( 50, 'repeated' );
			}
			if ( '' !== $p['email'] && self::disposable( $p['email'] ) ) {
				$add( 60, 'disposable_email' );
			}
			$dots = '' !== $p['email'] ? self::dotted( $p['email'] ) : 0;
			if ( 2 === $dots ) {
				$add( 60, 'dotted_gmail' );
			} elseif ( 1 === $dots ) {
				$add( 30, 'dotted_gmail' );
			}
			$spellings = '' !== $p['email'] ? self::spellings( $p['email'] ) : 0;
			if ( $spellings >= 3 ) {
				$add( 100, 'gmail_variants' );
			} elseif ( 2 === $spellings ) {
				$add( 40, 'gmail_variants' );
			}
			if ( function_exists( 'wp_check_comment_disallowed_list' ) && '' !== trim( (string) get_option( 'disallowed_keys' ) )
				&& wp_check_comment_disallowed_list( $p['name'], $p['email'], '', $p['text'] . ' ' . $p['company'], $ip, self::agent() ) ) {
				$add( 100, 'blocklist' );
			}
			// Akismet (opt-in) only sees submissions that already look doubtful.
			if ( $score > 0 && $score < self::THRESHOLD && self::akismet( $p, $ip ) ) {
				$add( 100, 'akismet' );
			}
		}
		if ( $allowed ) {
			// Put back by the site owner before: only a filled trap still counts.
			$score   = in_array( 'honeypot', $reasons, true ) ? 100 : 0;
			$reasons = in_array( 'honeypot', $reasons, true ) ? array( 'honeypot' ) : array();
		}

		$v = array(
			'spam'    => $score >= self::THRESHOLD,
			'score'   => $score,
			'reasons' => array_values( array_unique( $reasons ) ),
			'person'  => $p,
		);
		/**
		 * Filters the spam verdict for a form submission.
		 *
		 * @param array  $v      spam, score, reasons, person.
		 * @param string $source Plugin slug.
		 * @param string $form   Form title.
		 */
		$v = apply_filters( 'digimail_smtp_guard_verdict', $v, $source, $form );
		self::stat( $v['spam'] ? $v['reasons'] : null );
		if ( $v['spam'] ) {
			self::record( $source, $form, $v );
		}
		self::$verdict = $v;
		return $v;
	}

	/**
	 * Content signals.
	 *
	 * @param array    $p   Picked fields.
	 * @param callable $add Adds points.
	 */
	private static function content( array $p, callable $add ) {
		$url = '~(https?://|www\.)\S+~i';
		foreach ( array( $p['name'], $p['company'], $p['phone'] ) as $short ) {
			if ( '' !== $short && preg_match( '~https?://|www\.|\.(com|net|org|ru|cn|xyz|top|info|biz|io)\b|\[url|<a\s~i', $short ) ) {
				// A link where a name goes: the classic way to spam through auto-replies.
				$add( 100, 'link_in_name' );
				break;
			}
		}
		$text  = $p['text'];
		$links = preg_match_all( $url, $text );
		if ( preg_match( '~\[url[=\]]|<a\s+href~i', $text ) ) {
			$add( 60, 'html_links' );
		} elseif ( $links >= 3 ) {
			$add( 50, 'many_links' );
		}
		if ( self::foreign( $p['name'] . ' ' . $text ) ) {
			$add( 40, 'foreign_script' );
		}
		if ( self::gibberish( $p['name'] ) ) {
			$add( 40, 'gibberish_name' );
		}
		if ( '' !== $p['phone'] && preg_match( '/[a-z]{3,}/i', $p['phone'] ) ) {
			$add( 30, 'bad_phone' );
		}
		$words = preg_match_all( '~\b(backlinks?|seo services?|guest posts?|link building|crypto(currency)?|bitcoin|forex|casino|viagra|cialis|porn|xxx|escort|loan offer|nhà cái|cá cược|cá độ|tài xỉu|lô đề|nổ hũ|bắn cá|xóc đĩa|vay tiền (nhanh|online))\b~iu', $p['name'] . ' ' . $text . ' ' . $p['company'] );
		if ( $words ) {
			$add( min( 60, 30 * $words ), 'spam_words' );
		}
	}

	/**
	 * Mostly written in a script the site does not use (Cyrillic, Chinese…).
	 *
	 * @param string $s Text.
	 * @return bool
	 */
	public static function foreign( $s ) {
		$locale = substr( get_locale(), 0, 2 );
		if ( ! in_array( $locale, array( 'vi', 'en' ), true ) ) {
			return false;
		}
		$letters = preg_match_all( '/\p{L}/u', $s );
		if ( $letters < 10 ) {
			return false;
		}
		$odd = preg_match_all( '/[\p{Cyrillic}\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Arabic}\p{Hebrew}\p{Thai}\p{Devanagari}\p{Greek}]/u', $s );
		return $odd / $letters > 0.3;
	}

	/**
	 * Names like "kJhGfDsa" or "Xrtvbnm".
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	public static function gibberish( $name ) {
		$name = trim( $name );
		if ( '' === $name || ! preg_match( '/^[A-Za-z]+$/', str_replace( ' ', '', $name ) ) ) {
			return false;
		}
		foreach ( preg_split( '/\s+/', $name ) as $w ) {
			if ( strlen( $w ) < 6 ) {
				continue;
			}
			$flips = preg_match_all( '/[a-z][A-Z]/', $w );
			if ( $flips >= 2 || preg_match( '/[bcdfghjklmnpqrstvwxz]{5,}/i', $w ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Throwaway mailbox providers.
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	public static function disposable( $email ) {
		$domain = strtolower( substr( strrchr( $email, '@' ), 1 ) );
		$list   = array( '10minutemail.com', '10minutemail.net', '20minutemail.com', '33mail.com', 'anonaddy.me', 'burnermail.io', 'discard.email', 'dispostable.com', 'dropmail.me', 'emailondeck.com', 'fakeinbox.com', 'getairmail.com', 'getnada.com', 'guerrillamail.com', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamailblock.com', 'grr.la', 'inboxkitten.com', 'mail.tm', 'mailcatch.com', 'maildrop.cc', 'mailinator.com', 'mailinator.net', 'mailnesia.com', 'mailpoof.com', 'mintemail.com', 'moakt.com', 'mohmal.com', 'mytemp.email', 'nada.email', 'sharklasers.com', 'spamgourmet.com', 'temp-mail.io', 'temp-mail.org', 'tempail.com', 'tempmail.com', 'tempmail.dev', 'tempmail.plus', 'tempmailo.com', 'tempr.email', 'throwawaymail.com', 'trashmail.com', 'trashmail.de', 'yopmail.com', 'yopmail.fr', 'yopmail.net', 'emailfake.com', 'fakemail.net', 'tmpmail.org', 'tmail.ws', 'mailto.plus', 'spambox.us', 'dropmail.me', 'mvrht.net', 'byom.de', 'trbvm.com', 'cuvox.de', 'dayrep.com', 'einrot.com', 'fleckens.hu', 'gustr.com', 'jourrapide.com', 'rhyta.com', 'superrito.com', 'teleworm.us', 'armyspy.com' );
		/**
		 * Filters the throwaway mailbox domains.
		 *
		 * @param string[] $list Domains.
		 */
		$list = apply_filters( 'digimail_smtp_disposable_domains', $list );
		return in_array( $domain, $list, true );
	}

	/**
	 * The mailbox a Gmail address really goes to: Gmail ignores dots and
	 * anything after "+". Empty for other providers, where dots matter.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function gmail_base( $email ) {
		$email = strtolower( trim( (string) $email ) );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return '';
		}
		$domain = substr( $email, $at + 1 );
		if ( 'gmail.com' !== $domain && 'googlemail.com' !== $domain ) {
			return '';
		}
		$local = explode( '+', substr( $email, 0, $at ) );
		$local = str_replace( '.', '', $local[0] );
		return '' === $local ? '' : $local . '@gmail.com';
	}

	/**
	 * Gmail address with dots sprinkled in, such as bi.f.ewoy.oxu.s00.8@gmail.com:
	 * bots do this so one mailbox looks like a new person on every form.
	 *
	 * @param string $email Email.
	 * @return int 2: bot pattern (3+ dots with a one-letter piece, or 5+ dots);
	 *             1: 3 or 4 dots (also real names like nguyen.thi.thu.ha); 0: no.
	 */
	public static function dotted( $email ) {
		if ( '' === self::gmail_base( $email ) ) {
			return 0;
		}
		$email = strtolower( trim( (string) $email ) );
		$local = explode( '+', substr( $email, 0, (int) strrpos( $email, '@' ) ) );
		$parts = explode( '.', $local[0] );
		$dots  = count( $parts ) - 1;
		if ( $dots < 3 ) {
			return 0;
		}
		$single = (bool) array_filter(
			$parts,
			static function ( $x ) {
				return 1 === strlen( $x );
			}
		);
		return ( $dots >= 5 || $single ) ? 2 : 1;
	}

	/**
	 * How many different spellings of one Gmail mailbox were sent in the last
	 * day, this one included. People type their address the same way each
	 * time; bots change the dots on every try.
	 *
	 * @param string $email Email.
	 * @return int 0 for addresses that are not Gmail.
	 */
	private static function spellings( $email ) {
		$base = self::gmail_base( $email );
		if ( '' === $base ) {
			return 0;
		}
		$key   = 'digimail_smtp_gv_' . md5( $base . self::secret() );
		$seen  = get_transient( $key );
		$seen  = is_array( $seen ) ? $seen : array();
		$spell = md5( strtolower( trim( $email ) ) );
		$seen[ $spell ] = 1;
		set_transient( $key, array_slice( $seen, -10, null, true ), DAY_IN_SECONDS );
		return count( $seen );
	}

	/**
	 * Whether the visitor came through a Tor exit node. The list comes from
	 * DigiMail (which takes it from the Tor Project) twice a day, only while
	 * the site is connected.
	 *
	 * @param string $ip IP.
	 * @return bool
	 */
	public static function tor( $ip ) {
		if ( '' === $ip ) {
			return false;
		}
		$t = get_option( self::TOR, array() );
		$t = is_array( $t ) ? $t : array();
		if ( ( empty( $t['at'] ) || (int) $t['at'] < time() - 36 * HOUR_IN_SECONDS ) && Options::connected() && ! wp_next_scheduled( self::TOR_CRON ) ) {
			wp_schedule_single_event( time() + 30, self::TOR_CRON );
		}
		return ! empty( $t['ips'] ) && is_array( $t['ips'] ) && isset( $t['ips'][ $ip ] );
	}

	/**
	 * Downloads the Tor exit list from DigiMail.
	 *
	 * @return bool Whether a list was saved.
	 */
	public static function refresh_tor() {
		if ( ! Options::connected() ) {
			return false;
		}
		$r = Api::get( '/v1/wp/tor-exits' );
		if ( empty( $r['ok'] ) || empty( $r['data']['ips'] ) || ! is_array( $r['data']['ips'] ) ) {
			return false;
		}
		$ips = array();
		foreach ( $r['data']['ips'] as $ip ) {
			if ( is_string( $ip ) && filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				$ips[ $ip ] = 1;
			}
		}
		if ( count( $ips ) < 100 ) {
			return false;
		}
		update_option(
			self::TOR,
			array(
				'at'  => time(),
				'ips' => $ips,
			),
			false
		);
		return true;
	}

	/**
	 * Asks Akismet, when the site already uses it.
	 *
	 * @param array  $p  Picked fields.
	 * @param string $ip Visitor IP.
	 * @return bool True when Akismet says spam.
	 */
	private static function akismet( array $p, $ip ) {
		$g = Options::get( 'guard' );
		if ( empty( $g['akismet'] ) || ! self::akismet_ready() ) {
			return false;
		}
		$q = array(
			'blog'                 => home_url(),
			'user_ip'              => $ip,
			'user_agent'           => self::agent(),
			'referrer'             => wp_get_referer() ? wp_get_referer() : '',
			'permalink'            => wp_get_referer() ? wp_get_referer() : '',
			'comment_type'         => 'contact-form',
			'comment_author'       => $p['name'],
			'comment_author_email' => $p['email'],
			'comment_content'      => trim( $p['company'] . "\n" . $p['text'] ),
			'blog_lang'            => get_locale(),
			'blog_charset'         => get_option( 'blog_charset' ),
		);
		$r = \Akismet::http_post( http_build_query( $q ), 'comment-check' );
		return is_array( $r ) && isset( $r[1] ) && 'true' === trim( (string) $r[1] );
	}

	/**
	 * Akismet is active and has a key.
	 *
	 * @return bool
	 */
	public static function akismet_ready() {
		return class_exists( '\Akismet' ) && is_callable( array( '\Akismet', 'get_api_key' ) ) && is_callable( array( '\Akismet', 'http_post' ) ) && (bool) \Akismet::get_api_key();
	}

	// ---------- visitor history ----------

	/**
	 * Visitor IP (Cloudflare's header only when the request came through Cloudflare).
	 *
	 * @return string
	 */
	public static function ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && self::cloudflare( $ip ) ) {
			$cf = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			if ( filter_var( $cf, FILTER_VALIDATE_IP ) ) {
				$ip = $cf;
			}
		}
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Whether an address belongs to Cloudflare's proxies.
	 *
	 * @param string $ip IP.
	 * @return bool
	 */
	private static function cloudflare( $ip ) {
		$ranges = array( '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32' );
		$bin    = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input returns false.
		if ( false === $bin ) {
			return false;
		}
		foreach ( $ranges as $range ) {
			list( $net, $bits ) = explode( '/', $range );
			$nbin               = inet_pton( $net );
			if ( strlen( $nbin ) !== strlen( $bin ) ) {
				continue;
			}
			$bytes = intdiv( (int) $bits, 8 );
			$rest  = (int) $bits % 8;
			if ( substr( $bin, 0, $bytes ) !== substr( $nbin, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest ) {
				return true;
			}
			$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
			if ( ( $bin[ $bytes ] & $mask ) === ( $nbin[ $bytes ] & $mask ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Browser user agent.
	 *
	 * @return string
	 */
	private static function agent() {
		return isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 300 ) : '';
	}

	/**
	 * Counts this submission and returns how many came from the IP lately.
	 *
	 * @param string $ip IP.
	 * @return array{ten:int,hour:int} Earlier submissions in 10 minutes and in an hour.
	 */
	private static function count_ip( $ip ) {
		if ( '' === $ip ) {
			return array(
				'ten'  => 0,
				'hour' => 0,
			);
		}
		$key  = 'digimail_smtp_gi_' . md5( $ip . self::secret() );
		$now  = time();
		$list = array_filter(
			(array) get_transient( $key ),
			static function ( $t ) use ( $now ) {
				return is_int( $t ) && $t > $now - HOUR_IN_SECONDS;
			}
		);
		$ten  = count(
			array_filter(
				$list,
				static function ( $t ) use ( $now ) {
					return $t > $now - 600;
				}
			)
		);
		$hour   = count( $list );
		$list[] = $now;
		set_transient( $key, array_slice( array_values( $list ), -50 ), HOUR_IN_SECONDS );
		return array(
			'ten'  => $ten,
			'hour' => $hour,
		);
	}

	/**
	 * The same message from several visitors within an hour.
	 *
	 * @param string $text Message.
	 * @param string $ip   IP.
	 * @return bool
	 */
	private static function repeated( $text, $ip ) {
		$norm = strtolower( preg_replace( '/\s+/u', ' ', trim( $text ) ) );
		if ( strlen( $norm ) < 40 ) {
			return false;
		}
		$key  = 'digimail_smtp_gm_' . md5( $norm );
		$ips  = get_transient( $key );
		$ips  = is_array( $ips ) ? $ips : array();
		$hash = md5( $ip );
		$ips[ $hash ] = 1;
		set_transient( $key, array_slice( $ips, -20, null, true ), HOUR_IN_SECONDS );
		return count( $ips ) >= 3;
	}

	/**
	 * A form plugin whose submissions came with the script lately.
	 *
	 * @param string $source Plugin slug.
	 * @return bool
	 */
	private static function seen( $source ) {
		$seen = get_option( self::SEEN, array() );
		return is_array( $seen ) && isset( $seen[ $source ] ) && (int) $seen[ $source ] > time() - 14 * DAY_IN_SECONDS;
	}

	/**
	 * Remembers that the script works on this form plugin.
	 *
	 * @param string $source Plugin slug.
	 */
	private static function mark_seen( $source ) {
		$seen = get_option( self::SEEN, array() );
		$seen = is_array( $seen ) ? $seen : array();
		if ( ! isset( $seen[ $source ] ) || (int) $seen[ $source ] < time() - HOUR_IN_SECONDS ) {
			$seen[ $source ] = time();
			update_option( self::SEEN, $seen, false );
		}
	}

	/**
	 * Addresses the site owner marked as not spam.
	 *
	 * @return string[]
	 */
	private static function allowlist() {
		$a = get_option( self::ALLOW, array() );
		return is_array( $a ) ? $a : array();
	}

	// ---------- records ----------

	/**
	 * Counts checks and blocks per day.
	 *
	 * @param string[]|null $reasons Reasons when blocked.
	 */
	private static function stat( $reasons ) {
		$stats = get_option( self::STATS, array() );
		$stats = is_array( $stats ) ? $stats : array();
		$day   = gmdate( 'Y-m-d' );
		if ( ! isset( $stats[ $day ] ) ) {
			$stats[ $day ] = array(
				'checked' => 0,
				'blocked' => 0,
				'reasons' => array(),
			);
		}
		++$stats[ $day ]['checked'];
		if ( null !== $reasons ) {
			++$stats[ $day ]['blocked'];
			foreach ( $reasons as $r ) {
				$stats[ $day ]['reasons'][ $r ] = ( isset( $stats[ $day ]['reasons'][ $r ] ) ? $stats[ $day ]['reasons'][ $r ] : 0 ) + 1;
			}
		}
		ksort( $stats );
		update_option( self::STATS, array_slice( $stats, -31, null, true ), false );
	}

	/**
	 * Totals over the last days.
	 *
	 * @param int $days Days.
	 * @return array{checked:int,blocked:int,reasons:array}
	 */
	public static function totals( $days = 30 ) {
		$stats = get_option( self::STATS, array() );
		$from  = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$out   = array(
			'checked' => 0,
			'blocked' => 0,
			'reasons' => array(),
		);
		foreach ( is_array( $stats ) ? $stats : array() as $day => $s ) {
			if ( $day < $from ) {
				continue;
			}
			$out['checked'] += (int) $s['checked'];
			$out['blocked'] += (int) $s['blocked'];
			foreach ( (array) $s['reasons'] as $r => $n ) {
				$out['reasons'][ $r ] = ( isset( $out['reasons'][ $r ] ) ? $out['reasons'][ $r ] : 0 ) + (int) $n;
			}
		}
		arsort( $out['reasons'] );
		return $out;
	}

	/**
	 * Keeps a blocked submission so the owner can review it.
	 *
	 * @param string $source Plugin slug.
	 * @param string $form   Form title.
	 * @param array  $v      Verdict.
	 */
	private static function record( $source, $form, array $v ) {
		$p    = $v['person'];
		$ip   = self::ip();
		$page = wp_get_referer();
		$log  = self::log();
		array_unshift(
			$log,
			array(
				'id'      => wp_generate_password( 12, false ),
				'at'      => time(),
				'source'  => sanitize_key( $source ),
				'form'    => sanitize_text_field( $form ),
				'page'    => $page ? esc_url_raw( $page ) : '',
				'email'   => sanitize_email( $p['email'] ),
				'name'    => sanitize_text_field( $p['name'] ),
				'phone'   => sanitize_text_field( $p['phone'] ),
				'company' => sanitize_text_field( $p['company'] ),
				'text'    => sanitize_textarea_field( function_exists( 'mb_substr' ) ? mb_substr( $p['text'], 0, 500 ) : substr( $p['text'], 0, 500 ) ),
				'reasons' => $v['reasons'],
				'score'   => $v['score'],
				'ip'      => self::mask( $ip ),
			)
		);
		update_option( self::LOG, array_slice( $log, 0, self::MAX_LOG ), false );
	}

	/**
	 * Shortened IP, enough to spot a pattern.
	 *
	 * @param string $ip IP.
	 * @return string
	 */
	private static function mask( $ip ) {
		if ( false !== strpos( $ip, ':' ) ) {
			return implode( ':', array_slice( explode( ':', $ip ), 0, 3 ) ) . '::';
		}
		$p = explode( '.', $ip );
		return 4 === count( $p ) ? $p[0] . '.' . $p[1] . '.' . $p[2] . '.x' : '';
	}

	/**
	 * Blocked submissions, newest first.
	 *
	 * @return array
	 */
	public static function log() {
		$l = get_option( self::LOG, array() );
		return is_array( $l ) ? $l : array();
	}

	/**
	 * Not spam: takes it out of the log, trusts the address from now on and
	 * saves the person like any form contact.
	 *
	 * @param string $id Log id.
	 * @return array|null The entry.
	 */
	public static function restore( $id ) {
		$log   = self::log();
		$found = null;
		foreach ( $log as $i => $e ) {
			if ( isset( $e['id'] ) && $e['id'] === $id ) {
				$found = $e;
				unset( $log[ $i ] );
				break;
			}
		}
		if ( ! $found ) {
			return null;
		}
		update_option( self::LOG, array_values( $log ), false );
		if ( '' !== $found['email'] ) {
			$allow   = self::allowlist();
			$allow[] = strtolower( $found['email'] );
			update_option( self::ALLOW, array_slice( array_values( array_unique( $allow ) ), -500 ), false );
			$c = Options::get( 'capture' );
			// Signups from DigiMail forms always go to DigiMail; account and
			// comment forms never do.
			if ( ( ! empty( $c['enabled'] ) || 'digimail' === $found['source'] ) && ! in_array( $found['source'], self::CORE, true ) && Options::connected() ) {
				Contacts::add(
					$found['email'],
					array(
						'name'    => $found['name'],
						'phone'   => $found['phone'],
						'company' => $found['company'],
						'source'  => $found['source'],
						'form'    => $found['form'],
					)
				);
			}
		}
		return $found;
	}

	/**
	 * What the screen and DigiMail see.
	 *
	 * @return array
	 */
	public static function summary() {
		$t = self::totals( 30 );
		$w = self::totals( 7 );
		return array(
			'enabled'    => self::enabled(),
			'akismet'    => self::akismet_ready(),
			'checked'    => $t['checked'],
			'blocked'    => $t['blocked'],
			'reasons'    => $t['reasons'],
			'blocked_7d' => $w['blocked'],
			'checked_7d' => $w['checked'],
		);
	}

	/**
	 * Message shown to a submission that was refused.
	 *
	 * @return string
	 */
	private static function message() {
		return __( 'Your message could not be sent. Please reload the page and try again, or contact us another way.', 'digimail-smtp' );
	}

	/**
	 * Verdict for the current request, if a form was checked.
	 *
	 * @return array|null
	 */
	public static function verdict() {
		return self::$verdict;
	}

	// ---------- form plugins ----------

	/**
	 * Contact Form 7: a spam verdict stops its emails.
	 *
	 * @param bool   $spam       Already spam.
	 * @param object $submission WPCF7_Submission.
	 * @return bool
	 */
	public static function cf7( $spam, $submission = null ) {
		if ( $spam || ! is_object( $submission ) || ! method_exists( $submission, 'get_posted_data' ) ) {
			return $spam;
		}
		$form   = method_exists( $submission, 'get_contact_form' ) ? $submission->get_contact_form() : null;
		$types  = array();
		$fields = array();
		if ( $form && method_exists( $form, 'scan_form_tags' ) ) {
			foreach ( $form->scan_form_tags() as $tag ) {
				$types[ $tag->name ] = $tag->basetype;
			}
		}
		foreach ( (array) $submission->get_posted_data() as $key => $value ) {
			$fields[] = array(
				'key'   => $key,
				'type'  => isset( $types[ $key ] ) ? $types[ $key ] : '',
				'value' => $value,
			);
		}
		$v = self::check( 'contact-form-7', $form && method_exists( $form, 'title' ) ? $form->title() : 'Contact Form 7', $fields );
		if ( ! $v['spam'] ) {
			return false;
		}
		if ( method_exists( $submission, 'add_spam_log' ) ) {
			$submission->add_spam_log(
				array(
					'agent'  => 'digimail-smtp',
					'reason' => implode( ', ', $v['reasons'] ),
				)
			);
		}
		return true;
	}

	/**
	 * WPForms: an error in the header stops the entry and its emails.
	 *
	 * @param array $errors    Errors by form.
	 * @param array $form_data Form.
	 * @return array
	 */
	public static function wpforms( $errors, $form_data ) {
		$id = isset( $form_data['id'] ) ? (int) $form_data['id'] : 0;
		if ( ! $id || ! empty( $errors[ $id ] ) ) {
			return $errors;
		}
		// WPForms checks its own nonce before this filter runs; values are sanitized by self::clean().
		$posted = isset( $_POST['wpforms']['fields'] ) && is_array( $_POST['wpforms']['fields'] ) ? self::clean( wp_unslash( $_POST['wpforms']['fields'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$fields = array();
		foreach ( isset( $form_data['fields'] ) ? (array) $form_data['fields'] : array() as $fid => $f ) {
			$value = isset( $posted[ $fid ] ) ? $posted[ $fid ] : '';
			if ( is_array( $value ) && isset( $value['first'] ) ) {
				$value = trim( ( isset( $value['first'] ) ? $value['first'] : '' ) . ' ' . ( isset( $value['last'] ) ? $value['last'] : '' ) );
			}
			$fields[] = array(
				'key'   => isset( $f['label'] ) ? $f['label'] : (string) $fid,
				'type'  => isset( $f['type'] ) ? $f['type'] : '',
				'value' => $value,
			);
		}
		$v = self::check( 'wpforms', isset( $form_data['settings']['form_title'] ) ? $form_data['settings']['form_title'] : 'WPForms', $fields );
		if ( $v['spam'] ) {
			$errors[ $id ]['header'] = esc_html( self::message() );
		}
		return $errors;
	}

	/**
	 * Elementor Pro form.
	 *
	 * @param object $record       Form record.
	 * @param object $ajax_handler Ajax handler.
	 */
	public static function elementor( $record, $ajax_handler ) {
		if ( ! is_object( $record ) || ! is_object( $ajax_handler ) || ! empty( $ajax_handler->errors ) ) {
			return;
		}
		$fields = array();
		$first  = '';
		foreach ( (array) $record->get( 'fields' ) as $id => $f ) {
			$first    = '' === $first ? (string) $id : $first;
			$fields[] = array(
				'key'   => ! empty( $f['title'] ) ? $f['title'] : $id,
				'type'  => isset( $f['type'] ) ? $f['type'] : '',
				'value' => isset( $f['value'] ) ? $f['value'] : '',
			);
		}
		$name = method_exists( $record, 'get_form_settings' ) ? $record->get_form_settings( 'form_name' ) : '';
		$v    = self::check( 'elementor-pro', $name ? $name : 'Elementor', $fields );
		if ( $v['spam'] ) {
			if ( method_exists( $ajax_handler, 'add_error_message' ) ) {
				$ajax_handler->add_error_message( self::message() );
			}
			$ajax_handler->add_error( $first, self::message() );
		}
	}

	/**
	 * Fluent Forms.
	 *
	 * @param array  $errors    Errors by field.
	 * @param array  $form_data Submitted data.
	 * @param object $form      Form.
	 * @param array  $inputs    Form inputs.
	 * @return array
	 */
	public static function fluent( $errors, $form_data = array(), $form = null, $inputs = array() ) {
		if ( ! empty( $errors ) ) {
			return $errors;
		}
		$fields = array();
		$first  = '';
		foreach ( (array) $form_data as $key => $value ) {
			if ( 0 === strpos( (string) $key, '_' ) ) {
				continue;
			}
			$first = '' === $first ? (string) $key : $first;
			if ( 'names' === $key && is_array( $value ) ) {
				$value = trim( implode( ' ', array_filter( array_map( 'strval', $value ) ) ) );
				$key   = 'name';
			}
			$fields[] = array(
				'key'   => $key,
				'type'  => '',
				'value' => $value,
			);
		}
		// Fluent Forms posts the whole form as one url-encoded "data" field and
		// keeps only its own fields in $form_data: read the script's fields there.
		$raw = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Fluent Forms checks its own nonce.
		if ( isset( $_POST['data'] ) && is_string( $_POST['data'] ) ) {
			wp_parse_str( wp_unslash( $_POST['data'] ), $raw ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Missing -- sanitized just below.
			$raw = self::clean( $raw );
		}
		$v = self::check( 'fluentform', is_object( $form ) && isset( $form->title ) ? $form->title : 'Fluent Forms', $fields, array( 'post' => $raw ) );
		if ( $v['spam'] ) {
			$errors[ '' !== $first ? $first : 'digimail' ] = array( 'spam' => self::message() );
		}
		return $errors;
	}

	/**
	 * Gravity Forms: the entry is kept as spam, its notifications are not sent.
	 *
	 * @param bool  $is_spam Already spam.
	 * @param array $form    Form.
	 * @param array $entry   Entry.
	 * @return bool
	 */
	public static function gravity( $is_spam, $form = array(), $entry = array() ) {
		if ( $is_spam ) {
			return $is_spam;
		}
		$fields = array();
		foreach ( isset( $form['fields'] ) ? (array) $form['fields'] : array() as $field ) {
			$type     = isset( $field->type ) ? $field->type : '';
			$value    = 'name' === $type && is_callable( array( $field, 'get_value_export' ) ) ? $field->get_value_export( $entry ) : ( isset( $entry[ $field->id ] ) ? $entry[ $field->id ] : '' );
			$fields[] = array(
				'key'   => isset( $field->label ) ? $field->label : (string) $field->id,
				'type'  => $type,
				'value' => $value,
			);
		}
		$v = self::check( 'gravityforms', isset( $form['title'] ) ? $form['title'] : 'Gravity Forms', $fields );
		if ( $v['spam'] && is_callable( array( '\GFCommon', 'set_spam_filter' ) ) ) {
			\GFCommon::set_spam_filter( isset( $form['id'] ) ? $form['id'] : 0, 'DigiMail SMTP', implode( ', ', $v['reasons'] ) );
		}
		return $v['spam'];
	}

	/**
	 * Ninja Forms (its script does not send our fields: content checks only).
	 *
	 * @param array $data Submission.
	 * @return array
	 */
	public static function ninja( $data ) {
		if ( ! is_array( $data ) || ! empty( $data['errors'] ) ) {
			return $data;
		}
		$fields = array();
		$first  = null;
		foreach ( isset( $data['fields'] ) ? (array) $data['fields'] : array() as $id => $f ) {
			$first    = null === $first ? $id : $first;
			$fields[] = array(
				'key'   => isset( $f['key'] ) ? $f['key'] : ( isset( $f['label'] ) ? $f['label'] : '' ),
				'type'  => isset( $f['type'] ) ? $f['type'] : '',
				'value' => isset( $f['value'] ) ? $f['value'] : '',
			);
		}
		$title = isset( $data['settings']['title'] ) ? $data['settings']['title'] : 'Ninja Forms';
		$v     = self::check( 'ninja-forms', $title, $fields, array( 'js' => false ) );
		if ( $v['spam'] && null !== $first ) {
			$data['errors']['fields'][ $first ] = self::message();
		}
		return $data;
	}

	/**
	 * Formidable Forms.
	 *
	 * @param array $errors Errors.
	 * @param array $values Submitted values.
	 * @return array
	 */
	public static function formidable( $errors, $values = array() ) {
		if ( ! empty( $errors ) || empty( $values['form_id'] ) || ! class_exists( '\FrmField' ) ) {
			return $errors;
		}
		$meta   = isset( $values['item_meta'] ) ? (array) $values['item_meta'] : array();
		$fields = array();
		foreach ( (array) \FrmField::get_all_for_form( $values['form_id'] ) as $field ) {
			$fields[] = array(
				'key'   => $field->name,
				'type'  => $field->type,
				'value' => isset( $meta[ $field->id ] ) ? $meta[ $field->id ] : '',
			);
		}
		$form = class_exists( '\FrmForm' ) ? \FrmForm::getOne( $values['form_id'] ) : null;
		$v    = self::check( 'formidable', $form && isset( $form->name ) ? $form->name : 'Formidable', $fields );
		if ( $v['spam'] ) {
			$errors['spam'] = self::message();
		}
		return $errors;
	}

	/**
	 * Bricks form.
	 *
	 * @param array  $errors Error messages.
	 * @param object $form   Bricks form.
	 * @return array
	 */
	public static function bricks( $errors, $form = null ) {
		if ( ! empty( $errors ) || ! is_object( $form ) || ! method_exists( $form, 'get_fields' ) ) {
			return $errors;
		}
		$posted   = (array) $form->get_fields();
		$settings = method_exists( $form, 'get_settings' ) ? (array) $form->get_settings() : array();
		$fields   = array();
		foreach ( isset( $settings['fields'] ) ? (array) $settings['fields'] : array() as $f ) {
			if ( empty( $f['id'] ) ) {
				continue;
			}
			$key      = 'form-field-' . $f['id'];
			$fields[] = array(
				'key'   => ! empty( $f['label'] ) ? $f['label'] : ( ! empty( $f['name'] ) ? $f['name'] : $f['id'] ),
				'type'  => isset( $f['type'] ) ? $f['type'] : '',
				'value' => isset( $posted[ $key ] ) ? $posted[ $key ] : '',
			);
		}
		$v = self::check( 'bricks', 'Bricks', $fields );
		if ( $v['spam'] ) {
			$errors   = (array) $errors;
			$errors[] = self::message();
		}
		return $errors;
	}

	/**
	 * WooCommerce classic checkout: only clear bot signs stop an order,
	 * never the content.
	 *
	 * @param array  $data   Posted checkout data.
	 * @param object $errors WP_Error.
	 */
	public static function woo( $data, $errors ) {
		if ( ! is_object( $errors ) || ! method_exists( $errors, 'add' ) || ( method_exists( $errors, 'has_errors' ) && $errors->has_errors() ) ) {
			return;
		}
		$data   = is_array( $data ) ? $data : array();
		$fields = array(
			array(
				'key'   => 'email',
				'type'  => 'email',
				'value' => isset( $data['billing_email'] ) ? $data['billing_email'] : '',
			),
			array(
				'key'   => 'name',
				'type'  => 'name',
				'value' => trim( ( isset( $data['billing_last_name'] ) ? $data['billing_last_name'] : '' ) . ' ' . ( isset( $data['billing_first_name'] ) ? $data['billing_first_name'] : '' ) ),
			),
		);
		add_filter( 'digimail_smtp_guard_verdict', array( __CLASS__, 'hard_only' ), 1 );
		$v = self::check( 'woocommerce', __( 'Checkout', 'digimail-smtp' ), $fields, array( 'content' => false ) );
		remove_filter( 'digimail_smtp_guard_verdict', array( __CLASS__, 'hard_only' ), 1 );
		if ( $v['spam'] ) {
			$errors->add( 'digimail_spam', self::message() );
		}
	}

	/**
	 * Keeps a verdict only for signs that alone prove a bot.
	 *
	 * @param array $v Verdict.
	 * @return array
	 */
	public static function hard_only( $v ) {
		$v['spam'] = (bool) array_intersect( $v['reasons'], self::HARD ) && $v['score'] >= self::THRESHOLD;
		return $v;
	}

	// ---------- WordPress account and comment forms ----------

	/**
	 * Whether this request was already checked (a WooCommerce checkout that
	 * also creates an account runs both hooks).
	 *
	 * @return bool
	 */
	private static function checked() {
		return null !== self::$verdict;
	}

	/**
	 * WordPress registration (wp-login.php?action=register).
	 *
	 * @param \WP_Error $errors Errors.
	 * @param string    $login  Username.
	 * @param string    $email  Email.
	 * @return \WP_Error
	 */
	public static function register( $errors, $login = '', $email = '' ) {
		return self::account( 'wp-register', $errors, $login, $email );
	}

	/**
	 * WooCommerce "My account" registration.
	 *
	 * @param \WP_Error $errors Errors.
	 * @param string    $login  Username.
	 * @param string    $email  Email.
	 * @return \WP_Error
	 */
	public static function woo_register( $errors, $login = '', $email = '' ) {
		return self::account( 'woo-register', $errors, $login, $email );
	}

	/**
	 * Checks a new account.
	 *
	 * @param string    $source Source slug.
	 * @param \WP_Error $errors Errors.
	 * @param string    $login  Username.
	 * @param string    $email  Email.
	 * @return \WP_Error
	 */
	private static function account( $source, $errors, $login, $email ) {
		if ( ! is_object( $errors ) || ! method_exists( $errors, 'add' ) || ( method_exists( $errors, 'has_errors' ) && $errors->has_errors() ) || self::checked() || is_user_logged_in() ) {
			return $errors;
		}
		$v = self::check(
			$source,
			__( 'Registration', 'digimail-smtp' ),
			array(
				array(
					'key'   => 'email',
					'type'  => 'email',
					'value' => (string) $email,
				),
				array(
					'key'   => 'name',
					'type'  => 'text',
					'value' => (string) $login,
				),
			)
		);
		if ( $v['spam'] ) {
			$errors->add( 'digimail_spam', self::message() );
		}
		return $errors;
	}

	/**
	 * Lost password form: bots use it to make the site email real users.
	 *
	 * @param \WP_Error      $errors    Errors.
	 * @param \WP_User|false $user_data The account, if found.
	 */
	public static function lostpassword( $errors, $user_data = false ) {
		// Admins sending a reset link from the Users screen are logged in.
		if ( ! is_object( $errors ) || ! method_exists( $errors, 'add' ) || ( method_exists( $errors, 'has_errors' ) && $errors->has_errors() ) || self::checked() || is_user_logged_in() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- core form without a nonce; the value is only scored.
		$typed = isset( $_POST['user_login'] ) && is_string( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) : '';
		if ( '' === $typed && is_object( $user_data ) && isset( $user_data->user_email ) ) {
			$typed = (string) $user_data->user_email;
		}
		$is_email = false !== strpos( $typed, '@' );
		$v        = self::check(
			'wp-lostpassword',
			__( 'Lost password', 'digimail-smtp' ),
			array(
				array(
					'key'   => $is_email ? 'email' : 'name',
					'type'  => $is_email ? 'email' : 'text',
					'value' => $typed,
				),
			)
		);
		if ( $v['spam'] ) {
			$errors->add( 'digimail_spam', self::message() );
		}
	}

	/**
	 * Comments sent with the theme's comment form: spam goes to the Spam
	 * folder, so no moderation email goes out.
	 *
	 * @param int|string|\WP_Error $approved    Approval status.
	 * @param array                $commentdata Comment.
	 * @return int|string|\WP_Error
	 */
	public static function comment( $approved, $commentdata = array() ) {
		global $pagenow;
		if ( 'wp-comments-post.php' !== $pagenow || is_user_logged_in() || is_wp_error( $approved ) || in_array( $approved, array( 'spam', 'trash' ), true ) || self::checked() ) {
			return $approved;
		}
		$c    = is_array( $commentdata ) ? $commentdata : array();
		$type = isset( $c['comment_type'] ) ? (string) $c['comment_type'] : '';
		if ( '' !== $type && 'comment' !== $type ) {
			return $approved;
		}
		$v = self::check(
			'wp-comments',
			__( 'Comments', 'digimail-smtp' ),
			array(
				array(
					'key'   => 'name',
					'type'  => 'text',
					'value' => isset( $c['comment_author'] ) ? $c['comment_author'] : '',
				),
				array(
					'key'   => 'email',
					'type'  => 'email',
					'value' => isset( $c['comment_author_email'] ) ? $c['comment_author_email'] : '',
				),
				array(
					'key'   => 'comment',
					'type'  => 'textarea',
					'value' => isset( $c['comment_content'] ) ? $c['comment_content'] : '',
				),
			)
		);
		return $v['spam'] ? 'spam' : $approved;
	}
}
