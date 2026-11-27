<?php
/**
 * WooCommerce email footer, replaced by DigiMail SMTP's design.
 *
 * @package DigiMailSMTP
 */

defined( 'ABSPATH' ) || exit;

echo \DigiMailSMTP\Design::close(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Design::close().
