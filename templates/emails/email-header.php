<?php
/**
 * WooCommerce email header, replaced by DigiMail SMTP's design.
 *
 * @package DigiMailSMTP
 * @var string $email_heading Heading.
 */

defined( 'ABSPATH' ) || exit;

echo \DigiMailSMTP\Design::open( isset( $email_heading ) ? (string) $email_heading : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Design::open().
