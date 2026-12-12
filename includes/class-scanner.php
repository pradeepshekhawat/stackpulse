<?php
/**
 * Scans installed plugins and stores results.
 *
 * @package StackPulse
 */

namespace StackPulse;

defined( 'ABSPATH' ) || exit;

/**
 * Runs scans on a schedule or on demand, and keeps score history and snoozes.
 */
class Scanner {

	const RESULTS_OPTION = 'stackpulse_results';
	const HISTORY_OPTION = 'stackpulse_history';
	const SNOOZE_OPTION  = 'stackpulse_snoozed';
	const CRON_HOOK      = 'stackpulse_scan';
	const DIGEST_HOOK    = 'stackpulse_weekly_digest';
	const HISTORY_DAYS   = 90;
	const SNOOZE_DAYS    = 30;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run' ) );
		add_action( self::DIGEST_HOOK, array( 'StackPulse\\Notifier', 'weekly_digest' ) );
		add_action( 'admin_init', array( __CLASS__, 'ensure_schedule' ) );
	}

	/**
	 * Re-create missing cron events (e.g. after an update from a version without them, or a cron reset).
	 */
	public static function ensure_schedule() {
		if ( ! is_main_site() ) {
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			self::reschedule( Settings::get( 'frequency' ) );
		}
		if ( ! wp_next_scheduled( self::DIGEST_HOOK ) ) {
			wp_schedule_event( time() + WEEK_IN_SECONDS, 'weekly', self::DIGEST_HOOK );
		}
	}

	/**
	 * Activation: schedule the scan and digest, and run the first scan shortly after.
	 */
	public static function activate() {
		self::reschedule( Settings::get( 'frequency' ) );
		if ( ! wp_next_scheduled( self::DIGEST_HOOK ) ) {
			wp_schedule_event( time() + WEEK_IN_SECONDS, 'weekly', self::DIGEST_HOOK );
		}
		wp_schedule_single_event( time() + 30, self::CRON_HOOK );
	}

	/**
	 * Deactivation: remove scheduled events.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::DIGEST_HOOK );
	}

	/**
	 * Schedule the recurring scan at the chosen frequency.
	 *
	 * @param string $frequency twicedaily|daily|weekly.
	 */
	public static function reschedule( $frequency ) {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_event( time() + HOUR_IN_SECONDS, $frequency, self::CRON_HOOK );
	}

	/**
	 * WordPress.org slug for an installed plugin.
	 *
	 * @param string $file        Plugin basename, e.g. akismet/akismet.php.
	 * @param array  $plugin_data Plugin headers.
	 * @return string|null Null when the plugin says it is updated from elsewhere.
	 */
	public static function slug_for( $file, array $plugin_data ) {
		// Plugins that declare a non-WordPress.org update source are not on WordPress.org.
		if ( ! empty( $plugin_data['UpdateURI'] ) ) {
			$host = wp_parse_url( $plugin_data['UpdateURI'], PHP_URL_HOST );
			if ( ! in_array( $host, array( 'wordpress.org', 'w.org' ), true ) ) {
				return null;
			}
		}
		if ( 'hello.php' === $file ) {
			return 'hello-dolly';
		}
		$dir = dirname( $file );
		return '.' === $dir ? basename( $file, '.php' ) : $dir;
	}

	/**
	 * Newer versions waiting in WordPress's own update data, keyed by plugin basename.
	 *
	 * @return array
	 */
	private static function pending_updates() {
		$transient = get_site_transient( 'update_plugins' );
		$updates   = array();
		if ( is_object( $transient ) && ! empty( $transient->response ) ) {
			foreach ( (array) $transient->response as $file => $data ) {
				if ( is_object( $data ) && ! empty( $data->new_version ) ) {
					$updates[ $file ] = (string) $data->new_version;
				}
			}
		}
		return $updates;
	}

	/**
	 * Scan every installed plugin.
	 *
	 * @param bool $fresh Bypass the API cache.
	 * @return array Results keyed by plugin basename.
	 */
	public static function run( $fresh = false ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$previous = self::results();
		$ignored  = (array) Settings::get( 'ignored' );
		$updates  = self::pending_updates();
		$items    = array();

		foreach ( get_plugins() as $file => $plugin_data ) {
			$slug = self::slug_for( $file, $plugin_data );

			if ( $slug && in_array( $slug, $ignored, true ) ) {
				continue;
			}

			$info = $slug ? Api::plugin_info( $slug, $fresh ) : array( 'status' => 'not_found' );
			if ( is_wp_error( $info ) ) {
				// Keep the last good result rather than flipping to "unknown" on a network blip.
				if ( isset( $previous['items'][ $file ] ) ) {
					$items[ $file ] = $previous['items'][ $file ];
				}
				continue;
			}

			$update = isset( $updates[ $file ] ) ? $updates[ $file ] : '';
			$scored = Scorer::score( $info, $plugin_data['Version'], $update );
			$item   = array(
				'slug'        => $slug,
				'name'        => $plugin_data['Name'],
				'version'     => $plugin_data['Version'],
				'active'      => is_plugin_active( $file ),
				'score'       => $scored['score'],
				'status'      => $scored['status'],
				'reasons'     => $scored['reasons'],
				'update'      => ( $update && version_compare( $update, $plugin_data['Version'], '>' ) ) ? $update : '',
				'alternative' => null,
			);

			if ( 'ok' === $info['status'] ) {
				$item['last_updated'] = $info['data']['last_updated'];
				$item['tested']       = $info['data']['tested'];
				$item['installs']     = $info['data']['active_installs'];
				$item['tags']         = $info['data']['tags'];
			}

			if ( in_array( $scored['status'], array( 'closed', 'abandoned' ), true ) ) {
				$tags                = 'ok' === $info['status'] ? $info['data']['tags'] : self::tags_from_previous( $previous, $file );
				$item['alternative'] = Api::alternative( $slug, $tags, $plugin_data['Name'] );
				// Keep tags of a plugin that has since closed, so later scans can still suggest a replacement.
				if ( empty( $item['tags'] ) && $tags ) {
					$item['tags'] = $tags;
				}
			}

			$items[ $file ] = $item;
		}

		$results = array(
			'checked_at' => time(),
			'items'      => $items,
		);
		Settings::write( self::RESULTS_OPTION, $results );

		self::record_history();
		self::prune_snoozes();
		Notifier::maybe_alert( $previous, $results );

		/**
		 * Fires after a scan finishes.
		 *
		 * @param array $results Scan results.
		 */
		do_action( 'stackpulse_scan_complete', $results );

		return $results;
	}

	/**
	 * Stored results.
	 *
	 * @return array { checked_at:int, items:array }
	 */
	public static function results() {
		$results = Settings::read( self::RESULTS_OPTION, array() );
		return wp_parse_args(
			is_array( $results ) ? $results : array(),
			array(
				'checked_at' => 0,
				'items'      => array(),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Score history
	 * ------------------------------------------------------------------ */

	/**
	 * Save today's stack score (one point per day, the latest scan wins).
	 */
	private static function record_history() {
		$score = self::summary()['score'];
		if ( null === $score ) {
			return;
		}
		$history = self::history();
		$day     = wp_date( 'Y-m-d' );

		$history[ $day ] = (int) $score;
		ksort( $history );
		$history = array_slice( $history, -self::HISTORY_DAYS, null, true );

		Settings::write( self::HISTORY_OPTION, $history );
	}

	/**
	 * Score history, oldest first.
	 *
	 * @param int $days Limit to the last N days (0 = all kept).
	 * @return array Date (Y-m-d) => score.
	 */
	public static function history( $days = 0 ) {
		$history = Settings::read( self::HISTORY_OPTION, array() );
		$history = is_array( $history ) ? $history : array();
		ksort( $history );
		if ( $days ) {
			$cutoff  = wp_date( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
			$history = array_filter(
				$history,
				static function ( $day ) use ( $cutoff ) {
					return $day >= $cutoff;
				},
				ARRAY_FILTER_USE_KEY
			);
		}
		return $history;
	}

	/* ---------------------------------------------------------------------
	 * Snooze
	 * ------------------------------------------------------------------ */

	/**
	 * Snoozed plugins: basename => timestamp the snooze ends.
	 *
	 * @return array
	 */
	public static function snoozes() {
		$snoozes = Settings::read( self::SNOOZE_OPTION, array() );
		return is_array( $snoozes ) ? $snoozes : array();
	}

	/**
	 * When a plugin's snooze ends, or 0 when it is not snoozed.
	 *
	 * @param string $file Plugin basename.
	 * @return int
	 */
	public static function snoozed_until( $file ) {
		$snoozes = self::snoozes();
		return isset( $snoozes[ $file ] ) && $snoozes[ $file ] > time() ? (int) $snoozes[ $file ] : 0;
	}

	/**
	 * Snooze a plugin's warnings for SNOOZE_DAYS days.
	 *
	 * @param string $file Plugin basename.
	 */
	public static function snooze( $file ) {
		$snoozes          = self::snoozes();
		$snoozes[ $file ] = time() + self::SNOOZE_DAYS * DAY_IN_SECONDS;
		Settings::write( self::SNOOZE_OPTION, $snoozes );
	}

	/**
	 * End a plugin's snooze.
	 *
	 * @param string $file Plugin basename.
	 */
	public static function unsnooze( $file ) {
		$snoozes = self::snoozes();
		unset( $snoozes[ $file ] );
		Settings::write( self::SNOOZE_OPTION, $snoozes );
	}

	/**
	 * Drop expired snoozes and snoozes of plugins that are gone.
	 */
	private static function prune_snoozes() {
		$items   = self::results()['items'];
		$snoozes = array_filter(
			self::snoozes(),
			static function ( $until, $file ) use ( $items ) {
				return $until > time() && isset( $items[ $file ] );
			},
			ARRAY_FILTER_USE_BOTH
		);
		Settings::write( self::SNOOZE_OPTION, $snoozes );
	}

	/* ---------------------------------------------------------------------
	 * Report helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Items that need attention (not snoozed), worst first.
	 *
	 * @return array
	 */
	public static function risky_items() {
		$order = array(
			'closed'    => 0,
			'abandoned' => 1,
			'aging'     => 2,
		);
		$risky = array_filter(
			self::results()['items'],
			static function ( $item, $file ) {
				return Scorer::is_risky( $item['status'] ) && ! self::snoozed_until( $file );
			},
			ARRAY_FILTER_USE_BOTH
		);
		uasort(
			$risky,
			static function ( $a, $b ) use ( $order ) {
				return $order[ $a['status'] ] <=> $order[ $b['status'] ];
			}
		);
		return $risky;
	}

	/**
	 * Inactive plugins (never StackPulse itself).
	 *
	 * @return array Basename => item.
	 */
	public static function inactive_items() {
		$own = plugin_basename( STACKPULSE_FILE );
		return array_filter(
			self::results()['items'],
			static function ( $item, $file ) use ( $own ) {
				return empty( $item['active'] ) && $file !== $own;
			},
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Report-level numbers.
	 *
	 * Overall score = average of every plugin that has a score (closed plugins count as 0).
	 *
	 * @return array
	 */
	public static function summary() {
		$results = self::results();
		$items   = $results['items'];
		$counts  = array_fill_keys( array_keys( Scorer::labels() ), 0 );
		$scores  = array();
		$branch  = Scorer::branch( get_bloginfo( 'version' ) );

		$inactive = 0;
		$untested = 0;
		$updates  = 0;
		$snoozed  = 0;
		foreach ( $items as $file => $item ) {
			++$counts[ $item['status'] ];
			if ( null !== $item['score'] ) {
				$scores[] = (int) $item['score'];
			}
			if ( empty( $item['active'] ) ) {
				++$inactive;
			}
			if ( ! empty( $item['tested'] ) && version_compare( Scorer::branch( $item['tested'] ), $branch, '<' ) ) {
				++$untested;
			}
			if ( ! empty( $item['update'] ) ) {
				++$updates;
			}
			if ( self::snoozed_until( $file ) ) {
				++$snoozed;
			}
		}

		$score = $scores ? (int) round( array_sum( $scores ) / count( $scores ) ) : null;

		return array(
			'score'      => $score,
			'grade'      => self::grade( $score ),
			'counts'     => $counts,
			'total'      => count( $items ),
			'attention'  => count( self::risky_items() ),
			'inactive'   => $inactive,
			'untested'   => $untested,
			'updates'    => $updates,
			'snoozed'    => $snoozed,
			'checked_at' => $results['checked_at'],
		);
	}

	/**
	 * Letter grade for a score.
	 *
	 * @param int|null $score Score.
	 * @return string
	 */
	public static function grade( $score ) {
		if ( null === $score ) {
			return '–';
		}
		if ( $score >= 90 ) {
			return 'A';
		}
		if ( $score >= 80 ) {
			return 'B';
		}
		if ( $score >= 70 ) {
			return 'C';
		}
		return $score >= 60 ? 'D' : 'F';
	}

	/**
	 * Tags saved from an earlier scan (a closed plugin's API response has none).
	 *
	 * @param array  $previous Previous results.
	 * @param string $file     Plugin basename.
	 * @return array
	 */
	private static function tags_from_previous( array $previous, $file ) {
		return isset( $previous['items'][ $file ]['tags'] ) ? (array) $previous['items'][ $file ]['tags'] : array();
	}
}
