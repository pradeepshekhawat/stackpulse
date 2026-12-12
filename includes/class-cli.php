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
	 * ## OPTIONS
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
	 *     wp stackpulse check
	 *     wp stackpulse check --fresh --format=json
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function check( $args, $assoc_args ) {
		$results = Scanner::run( ! empty( $assoc_args['fresh'] ) );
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
