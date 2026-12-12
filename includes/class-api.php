<?php
/**
 * WordPress.org Plugins API client.
 *
 * Only plugin slugs, names and tags are sent. The site URL is kept out of the user agent.
 *
 * @package StackPulse
 */

namespace StackPulse;

defined( 'ABSPATH' ) || exit;

/**
 * Fetches plugin data from api.wordpress.org with caching.
 */
class Api {

	const ENDPOINT  = 'https://api.wordpress.org/plugins/info/1.2/';
	const CACHE_TTL = 12 * HOUR_IN_SECONDS;
	const TIMEOUT   = 8;

	/**
	 * Fields we need from the API (everything else is switched off to keep responses small).
	 *
	 * @var array
	 */
	private static $fields = array(
		'sections'          => 0,
		'description'       => 0,
		'short_description' => 0,
		'reviews'           => 0,
		'banners'           => 0,
		'icons'             => 0,
		'versions'          => 0,
		'screenshots'       => 0,
		'contributors'      => 0,
		'donate_link'       => 0,
		'compatibility'     => 0,
		'downloadlink'      => 0,
		'tags'              => 1,
		'active_installs'   => 1,
		'last_updated'      => 1,
		'tested'            => 1,
		'rating'            => 1,
		'num_ratings'       => 1,
	);

	/**
	 * Info for one plugin.
	 *
	 * @param string $slug  WordPress.org slug.
	 * @param bool   $fresh Skip the cache.
	 * @return array{status:string,data?:array,closed_date?:string,reason?:string}|\WP_Error
	 *   status is one of: ok, closed, not_found.
	 */
	public static function plugin_info( $slug, $fresh = false ) {
		$key = 'stackpulse_info_' . md5( $slug );
		if ( ! $fresh ) {
			$cached = get_transient( $key );
			if ( false !== $cached ) {
				return $cached;
			}
		}

		$url = add_query_arg(
			array(
				'action'  => 'plugin_information',
				'request' => array(
					'slug'   => $slug,
					'fields' => self::$fields,
				),
			),
			self::ENDPOINT
		);

		$response = wp_remote_get( $url, self::request_args() );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			return new \WP_Error( 'stackpulse_bad_response', __( 'Unexpected response from WordPress.org.', 'stackpulse' ) );
		}

		if ( ! empty( $body['closed'] ) || ( isset( $body['error'] ) && 'closed' === $body['error'] ) ) {
			$result = array(
				'status'      => 'closed',
				'name'        => isset( $body['name'] ) ? sanitize_text_field( $body['name'] ) : '',
				'closed_date' => isset( $body['closed_date'] ) ? sanitize_text_field( $body['closed_date'] ) : '',
				'reason'      => isset( $body['reason_text'] ) ? sanitize_text_field( $body['reason_text'] ) : '',
			);
		} elseif ( isset( $body['error'] ) || 404 === $code ) {
			$result = array( 'status' => 'not_found' );
		} elseif ( 200 === $code ) {
			$result = array(
				'status' => 'ok',
				'data'   => array(
					'name'            => isset( $body['name'] ) ? sanitize_text_field( $body['name'] ) : $slug,
					'version'         => isset( $body['version'] ) ? sanitize_text_field( $body['version'] ) : '',
					'last_updated'    => isset( $body['last_updated'] ) ? sanitize_text_field( $body['last_updated'] ) : '',
					'tested'          => isset( $body['tested'] ) ? sanitize_text_field( $body['tested'] ) : '',
					'rating'          => isset( $body['rating'] ) ? (int) $body['rating'] : 0,
					'num_ratings'     => isset( $body['num_ratings'] ) ? (int) $body['num_ratings'] : 0,
					'active_installs' => isset( $body['active_installs'] ) ? (int) $body['active_installs'] : 0,
					'tags'            => isset( $body['tags'] ) && is_array( $body['tags'] ) ? array_map( 'sanitize_key', array_keys( $body['tags'] ) ) : array(),
				),
			);
		} else {
			return new \WP_Error( 'stackpulse_http_' . $code, __( 'WordPress.org could not be reached.', 'stackpulse' ) );
		}

		set_transient( $key, $result, self::CACHE_TTL );
		return $result;
	}

	/**
	 * The best maintained alternative for a plugin.
	 *
	 * Candidates come from WordPress.org tag queries (up to 3 tags) plus a search by the plugin's name.
	 * A candidate must share at least 2 tags (or 1 when the plugin has only one), have been updated
	 * in the last year and have 1,000+ installs. Ranked by shared tags, then installs.
	 * Returns null rather than a weak match.
	 *
	 * @param string $slug Plugin to replace.
	 * @param array  $tags Its tags.
	 * @param string $name Its name (used for the search query).
	 * @return array|null { slug, name, active_installs, last_updated }
	 */
	public static function alternative( $slug, array $tags, $name = '' ) {
		$tags = array_slice( array_values( array_filter( $tags ) ), 0, 5 );
		// Without tags a name search alone returns popular but unrelated plugins, so suggest nothing.
		// (A plugin that closes after an earlier scan keeps the tags saved from that scan.)
		if ( ! $tags ) {
			return null;
		}

		$key    = 'stackpulse_alt_' . md5( $slug . '|' . implode( ',', $tags ) . '|' . $name );
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return $cached ? $cached : null;
		}

		$queries = array();
		foreach ( array_slice( $tags, 0, 3 ) as $tag ) {
			$queries[] = array( 'tag' => $tag );
		}
		if ( '' !== $name ) {
			$queries[] = array( 'search' => $name );
		}

		$candidates = array();
		foreach ( $queries as $query ) {
			$plugins = self::query_plugins( $query );
			if ( null === $plugins ) {
				return null; // WordPress.org could not be reached: do not wait for more requests or cache the result.
			}
			foreach ( $plugins as $plugin ) {
				if ( ! empty( $plugin['slug'] ) && $plugin['slug'] !== $slug ) {
					$candidates[ $plugin['slug'] ] = $plugin;
				}
			}
		}

		$min_overlap = count( $tags ) >= 2 ? 2 : 1;
		$best        = null;
		$best_rank   = null;

		foreach ( $candidates as $plugin ) {
			$updated  = isset( $plugin['last_updated'] ) ? strtotime( $plugin['last_updated'] ) : 0;
			$installs = isset( $plugin['active_installs'] ) ? (int) $plugin['active_installs'] : 0;
			if ( ! $updated || ( time() - $updated ) > YEAR_IN_SECONDS || $installs < 1000 ) {
				continue;
			}

			$their_tags = isset( $plugin['tags'] ) && is_array( $plugin['tags'] ) ? array_keys( $plugin['tags'] ) : array();
			$overlap    = count( array_intersect( $tags, $their_tags ) );
			if ( $tags && $overlap < $min_overlap ) {
				continue;
			}

			$rank = array( $overlap, $installs );
			if ( null === $best_rank || $rank > $best_rank ) {
				$best_rank = $rank;
				$best      = array(
					'slug'            => sanitize_key( $plugin['slug'] ),
					'name'            => sanitize_text_field( wp_strip_all_tags( html_entity_decode( $plugin['name'] ) ) ),
					'active_installs' => $installs,
					'last_updated'    => sanitize_text_field( $plugin['last_updated'] ),
				);
			}
		}

		// Cache "no alternative" too (as an empty string) so we do not keep asking.
		set_transient( $key, $best ? $best : '', WEEK_IN_SECONDS );
		return $best;
	}

	/**
	 * HTTP arguments. WordPress's default user agent contains the site URL, so we send our own.
	 *
	 * @return array
	 */
	private static function request_args() {
		return array(
			'timeout'    => self::TIMEOUT,
			'user-agent' => 'StackPulse/' . STACKPULSE_VERSION,
		);
	}

	/**
	 * One query_plugins call.
	 *
	 * @param array $request tag or search.
	 * @return array|null Plugins, or null when the request failed.
	 */
	private static function query_plugins( array $request ) {
		$url = add_query_arg(
			array(
				'action'  => 'query_plugins',
				'request' => array_merge(
					$request,
					array(
						'per_page' => 15,
						'fields'   => self::$fields,
					)
				),
			),
			self::ENDPOINT
		);

		$response = wp_remote_get( $url, self::request_args() );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		return isset( $body['plugins'] ) && is_array( $body['plugins'] ) ? $body['plugins'] : array();
	}
}
