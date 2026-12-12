<?php
/**
 * Settings storage.
 *
 * @package StackPulse
 */

namespace StackPulse;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes plugin settings.
 */
class Settings {

	const OPTION = 'stackpulse_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'connect'      => '', // '' = not asked yet, 1 = WordPress.org checks allowed, 0 = declined.
			'frequency'    => 'daily',
			'email_alerts' => 1,
			'email_to'     => '',
			'weekly'       => 0,
			'ignored'      => array(),
		);
	}

	/**
	 * Whether an admin has allowed StackPulse to contact WordPress.org.
	 *
	 * @return bool
	 */
	public static function connected() {
		return 1 === (int) self::get( 'connect' );
	}

	/**
	 * Save the admin's answer to the WordPress.org question.
	 *
	 * @param bool $allow True to allow checks, false to decline.
	 */
	public static function connect( $allow ) {
		$settings            = self::all();
		$settings['connect'] = $allow ? 1 : 0;
		self::write( self::OPTION, $settings );
	}

	/**
	 * Where alert and summary emails go.
	 *
	 * @return string
	 */
	public static function email_to() {
		$to = self::get( 'email_to' );
		return $to ? $to : get_option( 'admin_email' );
	}

	/**
	 * Read a StackPulse option. On multisite all data lives on the main site.
	 *
	 * @param string $name    Option name.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	public static function read( $name, $default = array() ) {
		if ( is_multisite() && ! is_main_site() ) {
			return get_blog_option( get_main_site_id(), $name, $default );
		}
		return get_option( $name, $default );
	}

	/**
	 * Write a StackPulse option (not autoloaded). On multisite all data lives on the main site.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Value.
	 */
	public static function write( $name, $value ) {
		if ( is_multisite() && ! is_main_site() ) {
			update_blog_option( get_main_site_id(), $name, $value );
			return;
		}
		update_option( $name, $value, false );
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = self::read( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitize callback for register_setting().
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$out   = self::defaults();

		$out['connect'] = empty( $input['connect'] ) ? 0 : 1;

		$frequency        = isset( $input['frequency'] ) ? sanitize_key( $input['frequency'] ) : 'daily';
		$out['frequency'] = in_array( $frequency, array( 'twicedaily', 'daily', 'weekly' ), true ) ? $frequency : 'daily';

		$out['email_alerts'] = empty( $input['email_alerts'] ) ? 0 : 1;
		$out['email_to']     = isset( $input['email_to'] ) ? sanitize_email( $input['email_to'] ) : '';
		$out['weekly']       = empty( $input['weekly'] ) ? 0 : 1;

		$ignored        = isset( $input['ignored'] ) ? (array) $input['ignored'] : array();
		$out['ignored'] = array_values( array_filter( array_map( 'sanitize_key', $ignored ) ) );

		return $out;
	}
}
