<?php
/**
 * Site Health tests and debug information.
 *
 * @package DigiMailSMTP
 */

namespace DigiMailSMTP;

defined( 'ABSPATH' ) || exit;

/**
 * Tools → Site Health.
 */
final class Health {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'tests' ) );
		add_filter( 'debug_information', array( __CLASS__, 'info' ) );
	}

	/**
	 * Registers the test.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function tests( $tests ) {
		$tests['direct']['digimail_smtp'] = array(
			'label' => __( 'Email through DigiMail', 'digimail-smtp' ),
			'test'  => array( __CLASS__, 'test' ),
		);
		return $tests;
	}

	/**
	 * Is email working?
	 *
	 * @return array
	 */
	public static function test() {
		$base = array(
			'label'       => __( 'This website sends email through DigiMail', 'digimail-smtp' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Email', 'digimail-smtp' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'The website’s email goes through DigiMail, with a log and real delivery status.', 'digimail-smtp' ) . '</p>',
			'actions'     => '<a href="' . esc_url( admin_url( 'admin.php?page=' . Admin::PAGE ) ) . '">' . esc_html__( 'Open DigiMail SMTP', 'digimail-smtp' ) . '</a>',
			'test'        => 'digimail_smtp',
		);
		if ( ! Options::connected() || get_option( 'digimail_smtp_revoked' ) ) {
			$base['status']      = 'critical';
			$base['label']       = __( 'This website does not send email through DigiMail', 'digimail-smtp' );
			$base['description'] = '<p>' . esc_html__( 'Email goes out through the server’s mail() function, which often lands in spam or never arrives. Connect DigiMail for reliable sending.', 'digimail-smtp' ) . '</p>';
			return $base;
		}
		$failed = Queue::count( 'failed' );
		$queued = Queue::count( 'queued' );
		if ( $failed > 0 || $queued > 10 ) {
			$base['status'] = 'recommended';
			$base['label']  = __( 'Some emails were not sent', 'digimail-smtp' );
			/* translators: 1: failed, 2: waiting. */
			$base['description'] = '<p>' . esc_html( sprintf( __( '%1$d emails failed, %2$d waiting to be resent.', 'digimail-smtp' ), $failed, $queued ) ) . '</p>';
		}
		if ( Admin::conflicts() ) {
			$base['status']      = 'recommended';
			$base['label']       = __( 'Another SMTP plugin is active', 'digimail-smtp' );
			$base['description'] = '<p>' . esc_html( implode( ', ', wp_list_pluck( Admin::conflicts(), 'name' ) ) ) . '</p>';
		}
		$blockers = Mail::interceptors();
		if ( $blockers ) {
			$base['status']      = 'critical';
			/* translators: %s: plugin names. */
			$base['label']       = sprintf( __( '%s is taking over wp_mail()', 'digimail-smtp' ), implode( ', ', $blockers ) );
			$base['description'] = '<p>' . esc_html__( 'Your website’s emails stop at that plugin and never reach DigiMail. Deactivate it on the Plugins page.', 'digimail-smtp' ) . '</p>';
		}
		return $base;
	}

	/**
	 * Section in Site Health → Info.
	 *
	 * @param array $info Info.
	 * @return array
	 */
	public static function info( $info ) {
		$sender = Options::sender();
		$s      = Options::all();
		$info['digimail-smtp'] = array(
			'label'  => 'DigiMail SMTP',
			'fields' => array(
				'version'   => array( 'label' => __( 'Version', 'digimail-smtp' ), 'value' => DIGIMAIL_SMTP_VERSION ),
				'connected' => array( 'label' => __( 'Connected', 'digimail-smtp' ), 'value' => Options::connected() ? __( 'Yes', 'digimail-smtp' ) : __( 'No', 'digimail-smtp' ) ),
				'sender'    => array( 'label' => __( 'From', 'digimail-smtp' ), 'value' => isset( $sender['email'] ) ? $sender['email'] : '' ),
				'mode'      => array( 'label' => __( 'Sender type', 'digimail-smtp' ), 'value' => isset( $sender['mode'] ) ? $sender['mode'] : '' ),
				'queue'     => array( 'label' => __( 'Background sending', 'digimail-smtp' ), 'value' => $s['queue'] ? __( 'On', 'digimail-smtp' ) : __( 'Off', 'digimail-smtp' ) ),
				'backup'    => array( 'label' => __( 'Backup connection', 'digimail-smtp' ), 'value' => $s['backup']['enabled'] ? $s['backup']['host'] : __( 'Off', 'digimail-smtp' ) ),
				'waiting'   => array( 'label' => __( 'Waiting to send', 'digimail-smtp' ), 'value' => Queue::count( 'queued' ) ),
				'failed'    => array( 'label' => __( 'Failed', 'digimail-smtp' ), 'value' => Queue::count( 'failed' ) ),
			),
		);
		return $info;
	}
}
