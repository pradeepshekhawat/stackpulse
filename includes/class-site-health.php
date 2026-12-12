<?php
/**
 * Site Health test.
 *
 * @package StackPulse
 */

namespace StackPulse;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a "closed or abandoned plugins" test to Tools → Site Health.
 */
class Site_Health {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the test.
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function register( $tests ) {
		// Nothing to report before the first check.
		if ( ! Scanner::results()['checked_at'] ) {
			return $tests;
		}
		$tests['direct']['stackpulse'] = array(
			'label' => __( 'Closed or abandoned plugins', 'stackpulse' ),
			'test'  => array( __CLASS__, 'test' ),
		);
		return $tests;
	}

	/**
	 * Run the test from stored scan results.
	 *
	 * @return array
	 */
	public static function test() {
		$bad = array_filter(
			Scanner::risky_items(),
			static function ( $item ) {
				return in_array( $item['status'], array( 'closed', 'abandoned' ), true );
			}
		);

		$result = array(
			'label'       => __( 'No closed or abandoned plugins found', 'stackpulse' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Security', 'stackpulse' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Every installed plugin listed on WordPress.org is still open and has been updated in the last two years.', 'stackpulse' ) . '</p>',
			'actions'     => '',
			'test'        => 'stackpulse',
		);

		if ( $bad ) {
			$names = wp_list_pluck( $bad, 'name' );

			$result['status'] = 'critical';
			/* translators: %d: number of plugins. */
			$result['label']       = sprintf( _n( '%d plugin is closed or abandoned', '%d plugins are closed or abandoned', count( $bad ), 'stackpulse' ), count( $bad ) );
			$result['description'] = '<p>' . esc_html__( 'These plugins get no security fixes. Replace or remove them:', 'stackpulse' ) . ' ' . esc_html( implode( ', ', $names ) ) . '</p>';
			$result['actions']     = sprintf( '<a href="%s">%s</a>', esc_url( Admin::report_url() ), esc_html__( 'Open the StackPulse report', 'stackpulse' ) );
		}

		return $result;
	}
}
