<?php
/**
 * Routes wp_mail() through DigiMail.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks around wp_mail().
 */
final class Mail {

	/**
	 * Plugin (or "wordpress", or a theme) that called wp_mail() for the email being sent.
	 *
	 * @var string
	 */
	public static $source = '';

	/**
	 * "visitor" when the email is sent while an anonymous visitor posts to
	 * the site (a form, a checkout): DigiMail then checks recipients it does
	 * not know before sending.
	 *
	 * @var string
	 */
	public static $origin = '';

	/**
	 * Last error from wp_mail_failed.
	 *
	 * @var string
	 */
	public static $last_error = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'wp_mail', array( __CLASS__, 'before' ), PHP_INT_MAX );
		add_action( 'phpmailer_init', array( __CLASS__, 'configure' ), PHP_INT_MAX );
		// Replace WordPress's made-up default sender early: on some hosts
		// (an IP address, "localhost") PHPMailer would reject it outright.
		add_filter( 'wp_mail_from', array( __CLASS__, 'default_from' ), PHP_INT_MAX );
		add_action(
			'wp_mail_failed',
			static function ( $error ) {
				if ( is_wp_error( $error ) ) {
					self::$last_error = $error->get_error_message();
				}
			}
		);
	}

	/**
	 * Whether emails should go through DigiMail now.
	 *
	 * @return bool
	 */
	public static function active() {
		return Options::connected() && ! get_option( 'digimail_smtp_revoked' ) && (bool) apply_filters( 'digimail_smtp_active', true );
	}

	/**
	 * Runs at the start of wp_mail(): notes who is sending and puts our
	 * mailer in place (wp_mail() only builds its own when the global is not
	 * already a PHPMailer).
	 *
	 * @param array $args wp_mail() arguments.
	 * @return array
	 */
	public static function before( $args ) {
		self::$source     = self::detect_source();
		self::$origin     = self::origin();
		self::$last_error = '';
		if ( self::active() || Options::get( 'backup' )['enabled'] ) {
			self::install_mailer();
		}
		return $args;
	}

	/**
	 * Whether the current request is an anonymous visitor posting to the site.
	 *
	 * @return string "visitor" or "".
	 */
	public static function origin() {
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || is_user_logged_in() ) {
			return '';
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : '';
		return 'POST' === $method ? 'visitor' : '';
	}

	/**
	 * Replaces the global PHPMailer with ours.
	 */
	public static function install_mailer() {
		global $phpmailer;
		if ( $phpmailer instanceof Mailer ) {
			return;
		}
		require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
		require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
		require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
		$phpmailer = new Mailer( true ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * wp_mail() resets the mailer to PHP mail() on every call; switch it to
	 * DigiMail and use a From address DigiMail can send for.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
	 */
	public static function configure( $mailer ) {
		if ( ! ( $mailer instanceof Mailer ) ) {
			return;
		}
		if ( ! self::active() ) {
			// Not connected (or key revoked): use the backup server if set.
			if ( Options::get( 'backup' )['enabled'] ) {
				$mailer->Mailer = 'digimail';
			}
			return;
		}
		$mailer->Mailer = 'digimail';
		$sender         = Options::sender();
		if ( empty( $sender['email'] ) ) {
			Api::refresh_status();
			$sender = Options::sender();
		}
		if ( empty( $sender['email'] ) ) {
			return;
		}
		$target     = strtolower( $sender['email'] );
		$domain     = substr( strrchr( $target, '@' ), 1 );
		$current    = strtolower( (string) $mailer->From );
		$cur_domain = (string) substr( (string) strrchr( $current, '@' ), 1 );
		$settings   = Options::all();
		$site_host  = wp_parse_url( network_home_url(), PHP_URL_HOST );
		$default    = 'wordpress@' . preg_replace( '/^www\./', '', (string) $site_host );

		// A From on another domain fails DMARC: send from the assigned
		// address and keep the original sender as Reply-To.
		if ( $cur_domain !== $domain ) {
			if ( $current && $current !== $default && is_email( $current ) && ! $mailer->getReplyToAddresses() ) {
				$mailer->addReplyTo( $mailer->From, $mailer->FromName );
			}
			$mailer->From = $target;
		}
		$name = $mailer->FromName;
		if ( $settings['force_from_name'] || '' === trim( (string) $name ) || 'WordPress' === $name ) {
			$name = '' !== trim( $settings['from_name'] ) ? $settings['from_name'] : ( isset( $sender['name'] ) ? $sender['name'] : get_bloginfo( 'name' ) );
		}
		$mailer->FromName = wp_specialchars_decode( (string) $name, ENT_QUOTES );
		$mailer->Sender   = '';
		if ( 'shared' === ( isset( $sender['mode'] ) ? $sender['mode'] : '' ) && ! empty( $sender['reply_to'] ) && ! $mailer->getReplyToAddresses() ) {
			$mailer->addReplyTo( $sender['reply_to'], $mailer->FromName );
		}
	}

	/**
	 * Our sender instead of "wordpress@<host>".
	 *
	 * @param string $email From address.
	 * @return string
	 */
	public static function default_from( $email ) {
		if ( ! self::active() || 0 !== strpos( (string) $email, 'wordpress@' ) ) {
			return $email;
		}
		$sender = Options::sender();
		return ! empty( $sender['email'] ) ? $sender['email'] : $email;
	}

	/**
	 * Which plugin, theme or WordPress itself called wp_mail().
	 *
	 * @return string Plugin or theme folder name, or "wordpress".
	 */
	public static function detect_source() {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		$trace   = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 40 );
		$plugins = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		$mu      = wp_normalize_path( WPMU_PLUGIN_DIR ) . '/';
		$themes  = wp_normalize_path( get_theme_root() ) . '/';
		$self    = plugin_basename( DIGIMAIL_SMTP_FILE );
		$self    = substr( $self, 0, (int) strpos( $self, '/' ) );
		foreach ( $trace as $frame ) {
			if ( empty( $frame['file'] ) ) {
				continue;
			}
			$file = wp_normalize_path( $frame['file'] );
			foreach ( array( $plugins, $mu ) as $dir ) {
				if ( 0 === strpos( $file, $dir ) ) {
					$rest = substr( $file, strlen( $dir ) );
					$slug = false !== strpos( $rest, '/' ) ? substr( $rest, 0, strpos( $rest, '/' ) ) : basename( $rest, '.php' );
					if ( $slug !== $self ) {
						return sanitize_key( $slug );
					}
				}
			}
			if ( 0 === strpos( $file, $themes ) ) {
				$rest = substr( $file, strlen( $themes ) );
				return 'theme:' . sanitize_key( substr( $rest, 0, (int) strpos( $rest, '/' ) ) );
			}
		}
		return 'wordpress';
	}

	/**
	 * Plugins or themes that take over wp_mail() before DigiMail sees the
	 * email: a replaced wp_mail() function, or a pre_wp_mail filter.
	 *
	 * @return string[] Names of the plugins or themes.
	 */
	public static function interceptors() {
		$files = array();
		try {
			$fn   = new \ReflectionFunction( 'wp_mail' );
			$file = wp_normalize_path( (string) $fn->getFileName() );
			if ( $file && false === strpos( $file, wp_normalize_path( ABSPATH . WPINC ) ) ) {
				$files[] = $file;
			}
		} catch ( \ReflectionException $e ) {
			unset( $e );
		}
		global $wp_filter;
		if ( isset( $wp_filter['pre_wp_mail'] ) ) {
			foreach ( $wp_filter['pre_wp_mail']->callbacks as $callbacks ) {
				foreach ( $callbacks as $cb ) {
					$file = self::callback_file( $cb['function'] );
					if ( $file ) {
						$files[] = $file;
					}
				}
			}
		}
		$names = array_map( array( __CLASS__, 'owner' ), $files );
		return array_values( array_unique( array_filter( $names ) ) );
	}

	/**
	 * File that defines a hook callback.
	 *
	 * @param mixed $callback Callback.
	 * @return string
	 */
	private static function callback_file( $callback ) {
		try {
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}
			if ( is_array( $callback ) && 2 === count( $callback ) ) {
				$ref = new \ReflectionMethod( $callback[0], (string) $callback[1] );
			} elseif ( $callback instanceof \Closure || ( is_string( $callback ) && function_exists( $callback ) ) ) {
				$ref = new \ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$ref = new \ReflectionMethod( $callback, '__invoke' );
			} else {
				return '';
			}
			return wp_normalize_path( (string) $ref->getFileName() );
		} catch ( \ReflectionException $e ) {
			return '';
		}
	}

	/**
	 * Name of the plugin or theme a file belongs to.
	 *
	 * @param string $file File path.
	 * @return string
	 */
	private static function owner( $file ) {
		$plugins = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		if ( 0 === strpos( $file, $plugins ) ) {
			$dir = strtok( substr( $file, strlen( $plugins ) ), '/' );
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			foreach ( get_plugins() as $basename => $data ) {
				if ( 0 === strpos( $basename, $dir . '/' ) || $basename === $dir ) {
					return $data['Name'];
				}
			}
			return $dir;
		}
		$mu = wp_normalize_path( WPMU_PLUGIN_DIR ) . '/';
		if ( 0 === strpos( $file, $mu ) ) {
			return 'mu-plugins/' . strtok( substr( $file, strlen( $mu ) ), '/' );
		}
		$themes = wp_normalize_path( get_theme_root() ) . '/';
		if ( 0 === strpos( $file, $themes ) ) {
			/* translators: %s: theme folder name. */
			return sprintf( __( 'Theme %s', 'digimail-smtp' ), strtok( substr( $file, strlen( $themes ) ), '/' ) );
		}
		return basename( $file );
	}

	/**
	 * Sends one email straight through DigiMail, without wp_mail() and the
	 * hooks other plugins put on it. Used to tell a DigiMail problem from a
	 * plugin that blocks wp_mail().
	 *
	 * @param string $to      Recipient.
	 * @param string $subject Subject.
	 * @param string $body    Body.
	 * @param bool   $html    HTML body.
	 * @return true|string True, or the error.
	 */
	public static function send_direct( $to, $subject, $body, $html ) {
		self::install_mailer();
		$mailer = new Mailer( true );
		try {
			$mailer->CharSet = 'UTF-8';
			$mailer->setFrom( (string) get_option( 'admin_email' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), false );
			$mailer->addAddress( $to );
			$mailer->Subject = $subject;
			$mailer->Body    = $body;
			$mailer->isHTML( $html );
			if ( $html ) {
				$mailer->AltBody = wp_strip_all_tags( $body );
			}
			self::configure( $mailer );
			$mailer->Mailer = 'digimail';
			self::$source   = 'digimail-smtp';
			add_filter( 'digimail_smtp_send_now', '__return_true' );
			$mailer->send();
			return true;
		} catch ( \Exception $e ) {
			return $e->getMessage() ? $e->getMessage() : __( 'The email was not sent.', 'digimail-smtp' );
		} finally {
			remove_filter( 'digimail_smtp_send_now', '__return_true' );
		}
	}
}
