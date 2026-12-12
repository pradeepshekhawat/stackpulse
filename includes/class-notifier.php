<?php
/**
 * Email alerts and the weekly summary.
 *
 * @package StackPulse
 */

namespace StackPulse;

defined( 'ABSPATH' ) || exit;

/**
 * Emails the admin when a plugin newly becomes closed or abandoned, and (opt-in) once a week.
 */
class Notifier {

	/**
	 * Compare two scans and send one email listing what got worse.
	 *
	 * @param array $previous Previous results.
	 * @param array $current  Current results.
	 * @return bool Whether an email was sent.
	 */
	public static function maybe_alert( array $previous, array $current ) {
		if ( ! Settings::get( 'email_alerts' ) || empty( $previous['checked_at'] ) ) {
			return false; // No alerts on the very first scan: the dashboard shows everything already.
		}

		$changed = array();
		foreach ( $current['items'] as $file => $item ) {
			if ( ! in_array( $item['status'], array( 'closed', 'abandoned' ), true ) || Scanner::snoozed_until( $file ) ) {
				continue;
			}
			$before = isset( $previous['items'][ $file ]['status'] ) ? $previous['items'][ $file ]['status'] : '';
			if ( $before !== $item['status'] ) {
				$changed[ $file ] = $item;
			}
		}

		if ( ! $changed ) {
			return false;
		}

		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] StackPulse: plugins need attention', 'stackpulse' ), self::site_name() );
		$message = __( 'StackPulse found plugins on your site that were closed or abandoned on WordPress.org:', 'stackpulse' ) . "\n\n"
			. self::item_lines( $changed ) . "\n\n"
			. __( 'Full report:', 'stackpulse' ) . ' ' . Admin::report_url();

		return wp_mail( Settings::email_to(), $subject, $message );
	}

	/**
	 * Weekly summary (opt-in), sent even when nothing changed.
	 *
	 * @return bool Whether an email was sent.
	 */
	public static function weekly_digest() {
		if ( ! Settings::get( 'weekly' ) ) {
			return false;
		}
		$s = Scanner::summary();
		if ( ! $s['checked_at'] ) {
			return false;
		}

		$labels = Scorer::labels();
		$lines  = array();

		/* translators: 1: score, 2: letter grade. */
		$lines[] = sprintf( __( 'Stack health: %1$s out of 100 (grade %2$s)', 'stackpulse' ), null === $s['score'] ? '–' : $s['score'], $s['grade'] );

		$trend = self::trend_line();
		if ( $trend ) {
			$lines[] = $trend;
		}
		$lines[] = '';

		foreach ( $labels as $status => $label ) {
			$lines[] = sprintf( '%s: %d', $label, $s['counts'][ $status ] );
		}
		/* translators: %d: number of plugins. */
		$lines[] = sprintf( __( 'Updates waiting: %d', 'stackpulse' ), $s['updates'] );
		/* translators: %d: number of plugins. */
		$lines[] = sprintf( __( 'Inactive plugins: %d', 'stackpulse' ), $s['inactive'] );
		$lines[] = '';

		$risky = Scanner::risky_items();
		if ( $risky ) {
			$lines[] = __( 'Needs attention:', 'stackpulse' );
			$lines[] = self::item_lines( $risky );
		} else {
			$lines[] = __( 'Nothing needs attention this week.', 'stackpulse' );
		}

		$lines[] = '';
		$lines[] = __( 'Full report:', 'stackpulse' ) . ' ' . Admin::report_url();

		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] StackPulse weekly summary', 'stackpulse' ), self::site_name() );

		return wp_mail( Settings::email_to(), $subject, implode( "\n", $lines ) );
	}

	/**
	 * "Up 6 points in the last 7 days", or '' without enough history.
	 *
	 * @return string
	 */
	private static function trend_line() {
		$history = Scanner::history( 7 );
		if ( count( $history ) < 2 ) {
			return '';
		}
		$change = end( $history ) - reset( $history );
		if ( 0 === $change ) {
			return __( 'No change in the last 7 days.', 'stackpulse' );
		}
		if ( $change > 0 ) {
			/* translators: %d: points. */
			return sprintf( _n( 'Up %d point in the last 7 days.', 'Up %d points in the last 7 days.', $change, 'stackpulse' ), $change );
		}
		$change = abs( $change );
		/* translators: %d: points. */
		return sprintf( _n( 'Down %d point in the last 7 days.', 'Down %d points in the last 7 days.', $change, 'stackpulse' ), $change );
	}

	/**
	 * One line per plugin: name, status, reasons, alternative.
	 *
	 * @param array $items Items.
	 * @return string
	 */
	private static function item_lines( array $items ) {
		$labels = Scorer::labels();
		$lines  = array();
		foreach ( $items as $item ) {
			$line = sprintf( '- %s: %s. %s', $item['name'], $labels[ $item['status'] ], implode( ' ', $item['reasons'] ) );
			if ( ! empty( $item['alternative'] ) ) {
				/* translators: %s: alternative plugin name. */
				$line .= ' ' . sprintf( __( 'Maintained alternative: %s.', 'stackpulse' ), $item['alternative']['name'] );
			}
			$lines[] = $line;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Site name for subjects.
	 *
	 * @return string
	 */
	private static function site_name() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}
}
