<?php
/**
 * WP-CLI commands.
 *
 * @package StackPulse
 */

namespace StackPulse;

defined( 'ABSPATH' ) || exit;

/**
 * Check plugin health from the command line.
 */
class CLI {

	/**
	 * Scan installed plugins and print their health.
	 *
	 * Sends the slugs of installed plugins to api.wordpress.org, so checks must be allowed first,
	 * either in the StackPulse report or with --allow.
	 *
	 * ## OPTIONS
	 *
	 * [--allow]
	 * : Allow WordPress.org checks on this site, including the scheduled ones.
	 *
	 * [--fresh]
	 * : Skip the cache and ask WordPress.org again.
	 *
	 * [--format=<format>]
	 * : table, csv, json or yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp stackpulse check --allow
	 *     wp stackpulse check
	 *     wp stackpulse check --fresh --format=json
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function check( $args, $assoc_args ) {
		if ( ! empty( $assoc_args['allow'] ) ) {
			Settings::connect( true );
		}
		if ( ! Settings::connected() ) {
			\WP_CLI::error( __( 'WordPress.org checks are turned off. Add --allow to let StackPulse send the slugs of installed plugins, and the names and tags of closed or abandoned ones, to api.wordpress.org.', 'stackpulse' ) );
		}

		$results = Scanner::run( ! empty( $assoc_args['fresh'] ) );
		if ( is_wp_error( $results ) ) {
			\WP_CLI::error( $results );
		}
		$labels  = Scorer::labels();
		$rows    = array();

		foreach ( $results['items'] as $file => $item ) {
			$rows[] = array(
				'plugin'      => $file,
				'score'       => null === $item['score'] ? '-' : $item['score'],
				'status'      => $labels[ $item['status'] ],
				'why'         => implode( ' ', $item['reasons'] ),
				'update'      => empty( $item['update'] ) ? '' : $item['update'],
				'alternative' => empty( $item['alternative'] ) ? '' : $item['alternative']['slug'],
			);
		}

		\WP_CLI\Utils\format_items(
			isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table',
			$rows,
			array( 'plugin', 'score', 'status', 'why', 'update', 'alternative' )
		);

		$summary = Scanner::summary();
		if ( 'table' === ( isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table' ) ) {
			/* translators: 1: score, 2: grade. */
			\WP_CLI::log( sprintf( __( 'Stack health: %1$s (grade %2$s)', 'stackpulse' ), null === $summary['score'] ? '-' : $summary['score'], $summary['grade'] ) );
		}
	}
}
