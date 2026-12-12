<?php
/**
 * Health score rules.
 *
 * @package StackPulse
 */

namespace StackPulse;

defined( 'ABSPATH' ) || exit;

/**
 * Turns WordPress.org data into a 0–100 score and a status label.
 *
 * Statuses: healthy, aging, abandoned, closed, unknown.
 */
class Scorer {

	const AGING_DAYS     = 365;
	const ABANDONED_DAYS = 730;

	/**
	 * Score one plugin.
	 *
	 * @param array  $info      Result of Api::plugin_info(), or the same shape built from search results.
	 * @param string $installed Installed version, when known.
	 * @param string $update    Newer version waiting in WordPress updates, when there is one.
	 * @return array { score:int|null, status:string, reasons:string[], lost:int[] } "lost" is the points each check cost.
	 */
	public static function score( array $info, $installed = '', $update = '' ) {
		if ( 'closed' === $info['status'] ) {
			$reason = __( 'It gets no more updates, including security fixes.', 'stackpulse' );
			if ( ! empty( $info['reason'] ) ) {
				/* translators: %s: closure reason given by WordPress.org. */
				$reason .= ' ' . sprintf( __( 'Reason: %s.', 'stackpulse' ), $info['reason'] );
			}
			return array(
				'score'   => 0,
				'status'  => 'closed',
				'reasons' => array( $reason ),
				'lost'    => array(),
			);
		}

		if ( 'ok' !== $info['status'] || empty( $info['data'] ) ) {
			return array(
				'score'   => null,
				'status'  => 'unknown',
				'reasons' => array( __( 'Not listed on WordPress.org (premium, custom or removed).', 'stackpulse' ) ),
				'lost'    => array(),
			);
		}

		$data    = $info['data'];
		$reasons = array();
		$lost    = array(
			'updated' => 0,
			'tested'  => 0,
			'rating'  => 0,
			'update'  => 0,
		);
		$status  = 'healthy';

		// 1. Time since the last update.
		$updated = $data['last_updated'] ? strtotime( $data['last_updated'] ) : 0;
		$days    = $updated ? (int) floor( ( time() - $updated ) / DAY_IN_SECONDS ) : null;

		if ( null !== $days ) {
			if ( $days > self::ABANDONED_DAYS ) {
				$lost['updated'] = 50;
				$status          = 'abandoned';
				/* translators: %d: number of days. */
				$reasons[] = sprintf( __( 'No update for %d days (over 2 years).', 'stackpulse' ), $days );
			} elseif ( $days > self::AGING_DAYS ) {
				$lost['updated'] = 25;
				$status          = 'aging';
				/* translators: %d: number of days. */
				$reasons[] = sprintf( __( 'No update for %d days (over 1 year).', 'stackpulse' ), $days );
			} elseif ( $days > 180 ) {
				$lost['updated'] = 10;
				/* translators: %d: number of days. */
				$reasons[] = sprintf( __( 'Last updated %d days ago.', 'stackpulse' ), $days );
			}
		}

		// 2. "Tested up to" vs this site's WordPress branch.
		$branch = self::branch( get_bloginfo( 'version' ) );
		$tested = self::branch( $data['tested'] );
		if ( $tested && version_compare( $tested, $branch, '<' ) ) {
			$lost['tested'] = self::branches_behind( $tested, $branch ) >= 3 ? 20 : 10;
			/* translators: 1: tested-up-to version, 2: site WordPress version. */
			$reasons[] = sprintf( __( 'Tested up to WordPress %1$s; this site runs %2$s.', 'stackpulse' ), $data['tested'], $branch );
		}

		// 3. Rating (only when there are enough ratings to mean something).
		if ( $data['num_ratings'] >= 10 && $data['rating'] < 60 ) {
			$lost['rating'] = 10;
			/* translators: %s: star rating out of 5. */
			$reasons[] = sprintf( __( 'Low rating: %s out of 5.', 'stackpulse' ), number_format_i18n( $data['rating'] / 20, 1 ) );
		}

		// 4. An update is waiting: outdated versions are the most common way sites get hacked.
		if ( $update && $installed && version_compare( $update, $installed, '>' ) ) {
			$lost['update'] = 15;
			/* translators: 1: new version, 2: installed version. */
			$reasons[] = sprintf( __( 'Update available: version %1$s (installed %2$s).', 'stackpulse' ), $update, $installed );
		}

		$score = max( 0, 100 - array_sum( $lost ) );

		// A low score alone also marks a plugin as needing attention.
		if ( 'healthy' === $status && $score < 70 ) {
			$status = 'aging';
		}

		return array(
			'score'   => $score,
			'status'  => $status,
			'reasons' => $reasons,
			'lost'    => $lost,
		);
	}

	/**
	 * Whether a status needs the owner's attention.
	 *
	 * @param string $status Status.
	 * @return bool
	 */
	public static function is_risky( $status ) {
		return in_array( $status, array( 'closed', 'abandoned', 'aging' ), true );
	}

	/**
	 * Labels for statuses.
	 *
	 * @return array
	 */
	public static function labels() {
		return array(
			'healthy'   => __( 'Healthy', 'stackpulse' ),
			'aging'     => __( 'Aging', 'stackpulse' ),
			'abandoned' => __( 'Abandoned', 'stackpulse' ),
			'closed'    => __( 'Closed', 'stackpulse' ),
			'unknown'   => __( 'Unknown', 'stackpulse' ),
		);
	}

	/**
	 * "6.4.2" → "6.4".
	 *
	 * @param string $version Version.
	 * @return string
	 */
	public static function branch( $version ) {
		$parts = explode( '.', (string) $version );
		return isset( $parts[1] ) ? $parts[0] . '.' . (int) $parts[1] : (string) $version;
	}

	/**
	 * Number of x.y branches between two versions (WordPress has 10 minor branches per major).
	 *
	 * @param string $old Older branch.
	 * @param string $new Newer branch.
	 * @return int
	 */
	private static function branches_behind( $old, $new ) {
		list( $old_major, $old_minor ) = array_map( 'intval', array_pad( explode( '.', $old ), 2, 0 ) );
		list( $new_major, $new_minor ) = array_map( 'intval', array_pad( explode( '.', $new ), 2, 0 ) );
		return max( 0, ( $new_major * 10 + $new_minor ) - ( $old_major * 10 + $old_minor ) );
	}
}
