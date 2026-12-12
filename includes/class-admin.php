<?php
/**
 * Admin screens: Plugins list, Add Plugins, Site Health tab (report + settings), dashboard.
 *
 * @package StackPulse
 */

namespace StackPulse;

defined( 'ABSPATH' ) || exit;

/**
 * Everything the site owner sees in wp-admin.
 */
class Admin {

	const PAGE = 'stackpulse';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'site_health_navigation_tabs', array( __CLASS__, 'site_health_tab' ) );
		add_action( 'site_health_tab_content', array( __CLASS__, 'render_tab' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );

		// Actions.
		add_action( 'admin_post_stackpulse_connect', array( __CLASS__, 'handle_connect' ) );
		add_action( 'admin_post_stackpulse_scan', array( __CLASS__, 'handle_scan' ) );
		add_action( 'admin_post_stackpulse_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_stackpulse_snooze', array( __CLASS__, 'handle_snooze' ) );
		add_action( 'admin_post_stackpulse_unsnooze', array( __CLASS__, 'handle_snooze' ) );

		// Dashboard.
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_action( 'wp_network_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
		add_action( 'admin_notices', array( __CLASS__, 'dashboard_notice' ) );

		// Plugins screen (site and network).
		add_filter( 'manage_plugins_columns', array( __CLASS__, 'plugins_column' ) );
		add_filter( 'manage_plugins-network_columns', array( __CLASS__, 'plugins_column' ) );
		add_action( 'manage_plugins_custom_column', array( __CLASS__, 'plugins_column_cell' ), 10, 2 );
		add_action( 'after_plugin_row', array( __CLASS__, 'plugin_warning_row' ), 10, 2 );
		add_action( 'pre_current_active_plugins', array( __CLASS__, 'plugins_summary_strip' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( STACKPULSE_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'network_admin_plugin_action_links_' . plugin_basename( STACKPULSE_FILE ), array( __CLASS__, 'action_links' ) );

		// Add Plugins screen.
		add_filter( 'plugin_install_description', array( __CLASS__, 'install_card_score' ), 99, 2 );
	}

	/* ---------------------------------------------------------------------
	 * Setup
	 * ------------------------------------------------------------------ */

	/**
	 * Capability needed to see StackPulse: plugin managers (network admins on multisite).
	 *
	 * @return string
	 */
	public static function cap() {
		return is_multisite() ? 'manage_network_plugins' : 'activate_plugins';
	}

	/**
	 * Whether the current user may see StackPulse screens.
	 *
	 * @return bool
	 */
	private static function allowed() {
		return current_user_can( self::cap() );
	}

	/**
	 * Tools → StackPulse: a shortcut that opens the StackPulse tab in Site Health (main site only).
	 */
	public static function menu() {
		if ( ! is_main_site() ) {
			return;
		}
		add_submenu_page(
			'tools.php',
			__( 'StackPulse', 'stackpulse' ),
			__( 'StackPulse', 'stackpulse' ),
			self::cap(),
			'site-health.php?tab=' . self::PAGE
		);
	}

	/**
	 * Highlight Tools → StackPulse while its tab is open.
	 *
	 * @param string|null $submenu_file Current submenu file.
	 * @return string|null
	 */
	public static function submenu_file( $submenu_file ) {
		return self::is_our_tab() ? 'site-health.php?tab=' . self::PAGE : $submenu_file;
	}

	/**
	 * Add the StackPulse tab to Tools → Site Health (main site only on multisite).
	 *
	 * @param array $tabs Tabs keyed by slug.
	 * @return array
	 */
	public static function site_health_tab( $tabs ) {
		if ( is_main_site() && self::allowed() ) {
			$tabs[ self::PAGE ] = __( 'StackPulse', 'stackpulse' );
		}
		return $tabs;
	}

	/**
	 * Whether the current request is our Site Health tab.
	 *
	 * @return bool
	 */
	private static function is_our_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab check.
		return isset( $_GET['tab'] ) && self::PAGE === sanitize_key( wp_unslash( $_GET['tab'] ) );
	}

	/**
	 * Settings API registration.
	 */
	public static function register_settings() {
		register_setting(
			'stackpulse',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'StackPulse\\Settings', 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * Assets on our screens only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		$report = 'site-health.php' === $hook && self::is_our_tab();
		if ( ! $report && ! in_array( $hook, array( 'plugins.php', 'plugin-install.php', 'index.php' ), true ) ) {
			return;
		}
		wp_enqueue_style( 'stackpulse-admin', STACKPULSE_URL . 'assets/admin.css', array(), self::asset_version( 'assets/admin.css' ) );
		if ( $report ) {
			add_thickbox();
			wp_enqueue_script( 'stackpulse-admin', STACKPULSE_URL . 'assets/admin.js', array(), self::asset_version( 'assets/admin.js' ), true );
		}
	}

	/**
	 * Asset version: the plugin version, or the file time while developing so browsers drop old copies.
	 *
	 * @param string $path Path inside the plugin.
	 * @return string
	 */
	private static function asset_version( $path ) {
		return defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG
			? (string) filemtime( plugin_dir_path( STACKPULSE_FILE ) . $path )
			: STACKPULSE_VERSION;
	}

	/**
	 * "Report" link on our own row of the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::report_url() ), esc_html__( 'Report', 'stackpulse' ) ) );
		return $links;
	}

	/* ---------------------------------------------------------------------
	 * URLs
	 * ------------------------------------------------------------------ */

	/**
	 * URL of the StackPulse tab in Site Health (always the main site's).
	 *
	 * @param string $section Optional section: settings.
	 * @return string
	 */
	public static function report_url( $section = '' ) {
		$url = get_admin_url( get_main_site_id(), 'site-health.php?tab=' . self::PAGE );
		return $section ? add_query_arg( 'section', $section, $url ) : $url;
	}

	/**
	 * Admin URL where plugins are managed (network admin on multisite).
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function plugins_admin_url( $path ) {
		return is_multisite() ? network_admin_url( $path ) : admin_url( $path );
	}

	/**
	 * Core's delete confirmation for one or more plugins.
	 *
	 * @param string[] $files Plugin basenames.
	 * @return string
	 */
	private static function delete_url( array $files ) {
		$url = add_query_arg(
			array(
				'action'        => 'delete-selected',
				'plugin_status' => 'inactive',
				'checked'       => array_values( $files ),
			),
			self::plugins_admin_url( 'plugins.php' )
		);
		return wp_nonce_url( $url, 'bulk-plugins' );
	}

	/**
	 * Snooze or unsnooze link.
	 *
	 * @param string $file   Plugin basename.
	 * @param bool   $snooze True to snooze, false to unsnooze.
	 * @return string
	 */
	private static function snooze_url( $file, $snooze = true ) {
		$url = add_query_arg(
			array(
				'action' => $snooze ? 'stackpulse_snooze' : 'stackpulse_unsnooze',
				'plugin' => $file,
			),
			admin_url( 'admin-post.php' )
		);
		return wp_nonce_url( $url, 'stackpulse_snooze_' . $file );
	}

	/* ---------------------------------------------------------------------
	 * Action handlers
	 * ------------------------------------------------------------------ */

	/**
	 * The admin's answer to "may StackPulse contact WordPress.org?". Allowing runs the first check.
	 */
	public static function handle_connect() {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stackpulse' ) );
		}
		check_admin_referer( 'stackpulse_connect' );

		$allow = isset( $_POST['allow'] ) && '1' === sanitize_key( wp_unslash( $_POST['allow'] ) );
		Settings::connect( $allow );
		if ( ! $allow ) {
			self::redirect_back( 'stackpulse_declined' );
		}

		$flag = is_wp_error( Scanner::run() ) ? 'stackpulse_failed' : 'stackpulse_scanned';
		wp_safe_redirect( add_query_arg( $flag, '1', self::report_url() ) );
		exit;
	}

	/**
	 * "Scan now".
	 */
	public static function handle_scan() {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stackpulse' ) );
		}
		check_admin_referer( 'stackpulse_scan' );

		self::redirect_back( is_wp_error( Scanner::run( true ) ) ? 'stackpulse_failed' : 'stackpulse_scanned' );
	}

	/**
	 * Snooze or unsnooze one plugin.
	 */
	public static function handle_snooze() {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stackpulse' ) );
		}
		$file = isset( $_GET['plugin'] ) ? sanitize_text_field( wp_unslash( $_GET['plugin'] ) ) : '';
		check_admin_referer( 'stackpulse_snooze_' . $file );

		$items = Scanner::results()['items'];
		if ( ! isset( $items[ $file ] ) ) {
			wp_die( esc_html__( 'That plugin is not in the StackPulse report.', 'stackpulse' ) );
		}

		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		if ( 'stackpulse_unsnooze' === $action ) {
			Scanner::unsnooze( $file );
		} else {
			Scanner::snooze( $file );
		}

		self::redirect_back( 'stackpulse_snoozed' );
	}

	/**
	 * Download the report as CSV.
	 */
	public static function handle_export() {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stackpulse' ) );
		}
		check_admin_referer( 'stackpulse_export' );

		$labels   = Scorer::labels();
		$filename = sprintf( 'stackpulse-%s-%s.csv', sanitize_file_name( wp_parse_url( home_url(), PHP_URL_HOST ) ), wp_date( 'Y-m-d' ) );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming a download to the browser, not touching files.
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Plugin', 'File', 'Version', 'Active', 'Score', 'Status', 'Why', 'Last updated', 'Tested up to', 'Active installs', 'Update available', 'Suggested replacement', 'Snoozed until' ) );

		foreach ( Scanner::results()['items'] as $file => $item ) {
			$until = Scanner::snoozed_until( $file );
			fputcsv(
				$out,
				array_map(
					array( __CLASS__, 'csv_cell' ),
					array(
						$item['name'],
						$file,
						$item['version'],
						$item['active'] ? 'yes' : 'no',
						null === $item['score'] ? '' : $item['score'],
						$labels[ $item['status'] ],
						implode( ' ', $item['reasons'] ),
						isset( $item['last_updated'] ) ? $item['last_updated'] : '',
						isset( $item['tested'] ) ? $item['tested'] : '',
						isset( $item['installs'] ) ? $item['installs'] : '',
						isset( $item['update'] ) ? $item['update'] : '',
						empty( $item['alternative'] ) ? '' : $item['alternative']['name'] . ' (' . $item['alternative']['slug'] . ')',
						$until ? wp_date( 'Y-m-d', $until ) : '',
					)
				)
			);
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the output stream opened above.
		fclose( $out );
		exit;
	}

	/**
	 * Neutralise spreadsheet formulas in a CSV cell.
	 *
	 * @param mixed $value Cell.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		return ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) ? "'" . $value : $value;
	}

	/**
	 * Redirect to the referring screen with a flag.
	 *
	 * @param string $flag Query flag.
	 */
	private static function redirect_back( $flag ) {
		$back = wp_get_referer();
		$back = $back ? remove_query_arg( array( 'stackpulse_scanned', 'stackpulse_failed', 'stackpulse_snoozed', 'stackpulse_declined' ), $back ) : self::report_url();
		wp_safe_redirect( add_query_arg( $flag, '1', $back ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Shared pieces
	 * ------------------------------------------------------------------ */

	/**
	 * Ask before contacting WordPress.org: what is sent, and buttons to allow or decline.
	 */
	private static function connect_prompt() {
		?>
		<div class="sp-connect sp-no-print">
			<p class="sp-connect__title"><?php esc_html_e( 'Allow StackPulse to check your plugins with WordPress.org?', 'stackpulse' ); ?></p>
			<p>
				<?php esc_html_e( 'StackPulse sends the slugs (folder names) of your installed plugins to api.wordpress.org, now and on a schedule (daily unless you change it). For closed or abandoned plugins it also sends the name and tags, to find alternatives. Your site URL and personal data are not sent.', 'stackpulse' ); ?>
				<a href="https://wordpress.org/about/privacy/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'WordPress.org privacy policy', 'stackpulse' ); ?></a>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="stackpulse_connect" />
				<?php wp_nonce_field( 'stackpulse_connect' ); ?>
				<button type="submit" name="allow" value="1" class="button button-primary"><?php esc_html_e( 'Allow and check now', 'stackpulse' ); ?></button>
				<?php if ( '' === Settings::get( 'connect' ) ) : ?>
					<button type="submit" name="allow" value="0" class="button"><?php esc_html_e( 'No thanks', 'stackpulse' ); ?></button>
				<?php endif; ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Print a circular score gauge.
	 *
	 * @param int|null $score  Score 0–100, null for unknown.
	 * @param string   $status Status (sets the colour).
	 * @param string   $size   xs|sm|md|lg.
	 * @param string   $inner  Optional text under the number (lg only).
	 */
	public static function print_ring( $score, $status, $size = 'sm', $inner = '' ) {
		$known = null !== $score;
		if ( $known ) {
			/* translators: %d: score. */
			$label = sprintf( __( 'Health score %d out of 100', 'stackpulse' ), $score );
		} else {
			$label = __( 'No health score', 'stackpulse' );
		}

		printf(
			'<span class="sp-ring sp-ring--%1$s sp-ring--%2$s" style="--sp-score:%3$d" role="img" aria-label="%4$s"><span class="sp-ring__value">%5$s',
			esc_attr( $size ),
			esc_attr( $status ),
			$known ? (int) $score : 0,
			esc_attr( $label ),
			$known ? (int) $score : '–'
		);
		if ( $inner ) {
			echo '<small>' . esc_html( $inner ) . '</small>';
		}
		echo '</span></span>';
	}

	/**
	 * Print a status pill.
	 *
	 * @param string $status Status.
	 */
	public static function print_pill( $status ) {
		$labels = Scorer::labels();
		printf( '<span class="sp-pill sp-pill--%1$s">%2$s</span>', esc_attr( $status ), esc_html( $labels[ $status ] ) );
	}

	/**
	 * Link to the plugin details modal for a suggested replacement.
	 *
	 * @param array  $alt   Alternative.
	 * @param string $class Extra class.
	 */
	private static function alternative_link( array $alt, $class = '' ) {
		$url = self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( $alt['slug'] ) . '&TB_iframe=true&width=772&height=600' );
		printf(
			'<a href="%1$s" class="thickbox open-plugin-details-modal %2$s">%3$s</a> <span class="sp-muted">%4$s</span>',
			esc_url( $url ),
			esc_attr( $class ),
			esc_html( $alt['name'] ),
			/* translators: %s: number of active installs. */
			esc_html( sprintf( __( '%s+ active installs', 'stackpulse' ), number_format_i18n( $alt['active_installs'] ) ) )
		);
	}

	/**
	 * "3 months ago" from a WordPress.org date string.
	 *
	 * @param string $date Date.
	 * @return string
	 */
	private static function ago( $date ) {
		$time = $date ? strtotime( $date ) : 0;
		/* translators: %s: human time difference. */
		return $time ? sprintf( __( '%s ago', 'stackpulse' ), human_time_diff( $time ) ) : '—';
	}

	/**
	 * One-line verdict for the overall score.
	 *
	 * @param array $summary Scanner::summary().
	 * @return string
	 */
	private static function verdict( array $summary ) {
		if ( $summary['counts']['closed'] ) {
			/* translators: %d: number of plugins. */
			return sprintf( _n( 'Action needed: %d closed plugin is installed.', 'Action needed: %d closed plugins are installed.', $summary['counts']['closed'], 'stackpulse' ), $summary['counts']['closed'] );
		}
		switch ( $summary['grade'] ) {
			case 'A':
				return __( 'Excellent. Your plugins are well maintained.', 'stackpulse' );
			case 'B':
				return __( 'Good. A few plugins could use a look.', 'stackpulse' );
			case 'C':
				return __( 'Fair. Some plugins need attention.', 'stackpulse' );
			case '–':
				return __( 'No plugins have been scored yet.', 'stackpulse' );
			default:
				return __( 'Poor. Replace or remove the flagged plugins soon.', 'stackpulse' );
		}
	}

	/**
	 * Status of the overall score, for its colour.
	 *
	 * @param array $summary Summary.
	 * @return string
	 */
	private static function overall_status( array $summary ) {
		if ( null === $summary['score'] ) {
			return 'unknown';
		}
		if ( $summary['counts']['closed'] || $summary['score'] < 60 ) {
			return 'closed';
		}
		if ( $summary['score'] < 80 ) {
			return 'aging';
		}
		return 'healthy';
	}

	/**
	 * Stacked bar of statuses.
	 *
	 * @param array $summary Summary.
	 */
	private static function distribution_bar( array $summary ) {
		if ( ! $summary['total'] ) {
			return;
		}
		echo '<div class="sp-dist" role="img" aria-label="' . esc_attr__( 'Plugins by status', 'stackpulse' ) . '">';
		foreach ( array( 'healthy', 'aging', 'abandoned', 'closed', 'unknown' ) as $status ) {
			$n = $summary['counts'][ $status ];
			if ( $n ) {
				printf( '<span class="sp-dist__seg sp-dist__seg--%1$s" style="flex-grow:%2$d"></span>', esc_attr( $status ), (int) $n );
			}
		}
		echo '</div>';
	}

	/**
	 * 30-day score trend: a sparkline and the change in points.
	 */
	private static function trend() {
		$history = Scanner::history( 30 );
		if ( count( $history ) < 2 ) {
			echo '<p class="sp-trend sp-muted">' . esc_html__( 'The 30-day trend appears after scans on two different days.', 'stackpulse' ) . '</p>';
			return;
		}

		$values = array_values( $history );
		$min    = min( $values );
		$max    = max( $values );
		$range  = max( 1, $max - $min );
		$width  = 160;
		$height = 36;
		$step   = $width / ( count( $values ) - 1 );
		$points = array();
		foreach ( $values as $i => $value ) {
			$points[] = round( $i * $step, 1 ) . ',' . round( $height - 3 - ( ( $value - $min ) / $range ) * ( $height - 6 ), 1 );
		}

		$change = end( $values ) - reset( $values );
		$class  = $change > 0 ? 'is-up' : ( $change < 0 ? 'is-down' : '' );
		if ( 0 === $change ) {
			$text = __( 'No change in 30 days', 'stackpulse' );
		} else {
			/* translators: %s: signed change in points, e.g. +6. */
			$text = sprintf( __( '%s points in 30 days', 'stackpulse' ), ( $change > 0 ? '+' : '−' ) . abs( $change ) );
		}

		printf(
			'<div class="sp-trend %1$s"><svg class="sp-spark" viewBox="0 0 %2$d %3$d" width="%2$d" height="%3$d" role="img" aria-label="%4$s"><polyline points="%5$s" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/></svg><span>%6$s</span></div>',
			esc_attr( $class ),
			(int) $width,
			(int) $height,
			esc_attr__( 'Stack health over the last 30 days', 'stackpulse' ),
			esc_attr( implode( ' ', $points ) ),
			esc_html( $text )
		);
	}

	/* ---------------------------------------------------------------------
	 * Plugins screen
	 * ------------------------------------------------------------------ */

	/**
	 * Health column, placed right after the plugin name.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function plugins_column( $columns ) {
		if ( ! self::allowed() ) {
			return $columns;
		}
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'name' === $key ) {
				$out['stackpulse'] = __( 'Health', 'stackpulse' );
			}
		}
		if ( ! isset( $out['stackpulse'] ) ) {
			$out['stackpulse'] = __( 'Health', 'stackpulse' );
		}
		return $out;
	}

	/**
	 * Health cell: score ring, status and last update.
	 *
	 * @param string $column Column id.
	 * @param string $file   Plugin basename.
	 */
	public static function plugins_column_cell( $column, $file ) {
		if ( 'stackpulse' !== $column ) {
			return;
		}
		$items = Scanner::results()['items'];
		if ( ! isset( $items[ $file ] ) ) {
			echo '<span class="sp-muted">' . esc_html__( 'Not checked yet', 'stackpulse' ) . '</span>';
			return;
		}
		$item = $items[ $file ];

		echo '<div class="sp-cell">';
		self::print_ring( $item['score'], $item['status'], 'sm' );
		echo '<div class="sp-cell__text">';
		self::print_pill( $item['status'] );
		if ( ! empty( $item['last_updated'] ) ) {
			/* translators: %s: e.g. "3 months ago". */
			echo '<span class="sp-cell__meta">' . esc_html( sprintf( __( 'Updated %s', 'stackpulse' ), self::ago( $item['last_updated'] ) ) ) . '</span>';
		}
		$until = Scanner::snoozed_until( $file );
		if ( $until ) {
			/* translators: %s: date. */
			echo '<span class="sp-cell__meta">' . esc_html( sprintf( __( 'Snoozed until %s', 'stackpulse' ), wp_date( get_option( 'date_format' ), $until ) ) ) . '</span>';
		}
		echo '</div></div>';
	}

	/**
	 * Full-width warning row under a closed or abandoned plugin, styled like core's update notice.
	 *
	 * @param string $file        Plugin basename.
	 * @param array  $plugin_data Plugin headers.
	 */
	public static function plugin_warning_row( $file, $plugin_data ) {
		if ( ! self::allowed() ) {
			return;
		}
		$items = Scanner::results()['items'];
		if ( empty( $items[ $file ] ) || ! in_array( $items[ $file ]['status'], array( 'closed', 'abandoned' ), true ) || Scanner::snoozed_until( $file ) ) {
			return;
		}
		$item = $items[ $file ];

		$wp_list_table = _get_list_table( 'WP_Plugins_List_Table' );
		$colspan       = $wp_list_table ? $wp_list_table->get_column_count() : 5;
		$active        = is_plugin_active( $file ) ? 'active' : 'inactive';
		$type          = 'closed' === $item['status'] ? 'notice-error' : 'notice-warning';
		$title         = 'closed' === $item['status']
			? __( 'Closed on WordPress.org.', 'stackpulse' )
			: __( 'Abandoned.', 'stackpulse' );

		printf( '<tr class="plugin-update-tr %1$s sp-warning-tr"><td colspan="%2$d" class="plugin-update colspanchange"><div class="update-message notice inline %3$s notice-alt"><p>', esc_attr( $active ), (int) $colspan, esc_attr( $type ) );
		echo '<strong>' . esc_html( $title ) . '</strong> ' . esc_html( implode( ' ', $item['reasons'] ) );
		if ( ! empty( $item['alternative'] ) ) {
			echo ' ' . esc_html__( 'Suggested replacement:', 'stackpulse' ) . ' ';
			self::alternative_link( $item['alternative'] );
		}
		printf( ' <a href="%1$s" class="sp-snooze">%2$s</a>', esc_url( self::snooze_url( $file ) ), esc_html__( 'Snooze 30 days', 'stackpulse' ) );
		echo '</p></div></td></tr>';
	}

	/**
	 * Summary strip above the plugins table.
	 */
	public static function plugins_summary_strip() {
		if ( ! self::allowed() ) {
			return;
		}
		if ( '' === Settings::get( 'connect' ) ) {
			self::connect_prompt();
		}
		$s = Scanner::summary();
		if ( ! $s['checked_at'] ) {
			return;
		}
		?>
		<div class="sp-strip">
			<?php self::print_ring( $s['score'], self::overall_status( $s ), 'md' ); ?>
			<div class="sp-strip__main">
				<strong>
					<?php
					/* translators: 1: score, 2: letter grade. */
					echo esc_html( sprintf( __( 'Stack health %1$s · Grade %2$s', 'stackpulse' ), null === $s['score'] ? '–' : $s['score'], $s['grade'] ) );
					?>
				</strong>
				<span><?php echo esc_html( self::verdict( $s ) ); ?></span>
			</div>
			<div class="sp-strip__chips">
				<?php foreach ( Scorer::labels() as $status => $label ) : ?>
					<?php if ( $s['counts'][ $status ] ) : ?>
						<span class="sp-chip sp-chip--<?php echo esc_attr( $status ); ?>"><b><?php echo (int) $s['counts'][ $status ]; ?></b> <?php echo esc_html( $label ); ?></span>
					<?php endif; ?>
				<?php endforeach; ?>
			</div>
			<div class="sp-strip__actions">
				<a class="button" href="<?php echo esc_url( self::report_url() ); ?>"><?php esc_html_e( 'View full report', 'stackpulse' ); ?></a>
				<span class="sp-muted">
					<?php
					/* translators: %s: time since last check. */
					echo esc_html( sprintf( __( 'Checked %s ago', 'stackpulse' ), human_time_diff( $s['checked_at'] ) ) );
					?>
				</span>
			</div>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Add Plugins screen
	 * ------------------------------------------------------------------ */

	/**
	 * Score each search result before install, from the data already in the card.
	 *
	 * Core prints the description inside a paragraph. The score row closes that paragraph, because
	 * <details> is not allowed inside one, and opens an empty one that core's own CSS hides.
	 *
	 * @param string $description Card description.
	 * @param array  $plugin      Plugin data from the WordPress.org search.
	 * @return string
	 */
	public static function install_card_score( $description, $plugin ) {
		if ( ! self::allowed() || ! is_array( $plugin ) || empty( $plugin['slug'] ) ) {
			return $description;
		}

		$data   = array(
			'last_updated' => isset( $plugin['last_updated'] ) ? (string) $plugin['last_updated'] : '',
			'tested'       => isset( $plugin['tested'] ) ? (string) $plugin['tested'] : '',
			'rating'       => isset( $plugin['rating'] ) ? (int) $plugin['rating'] : 0,
			'num_ratings'  => isset( $plugin['num_ratings'] ) ? (int) $plugin['num_ratings'] : 0,
		);
		$scored = Scorer::score(
			array(
				'status' => 'ok',
				'data'   => $data,
			)
		);
		$labels = Scorer::labels();
		$more   = count( $scored['reasons'] ) - 1;

		ob_start();
		?>
		</p><details class="sp-install sp-install--<?php echo esc_attr( $scored['status'] ); ?>">
			<summary>
				<?php self::print_ring( $scored['score'], $scored['status'], 'sm' ); ?>
				<span class="sp-install__text">
					<strong><?php echo esc_html( $labels[ $scored['status'] ] ); ?></strong>
					<span>
						<?php
						echo esc_html( $scored['reasons'] ? $scored['reasons'][0] : __( 'No issues found.', 'stackpulse' ) );
						if ( $more > 0 ) {
							/* translators: %d: number of further reasons. */
							echo ' ' . esc_html( sprintf( __( '+%d more', 'stackpulse' ), $more ) );
						}
						?>
					</span>
				</span>
				<span class="sp-install__toggle"><?php esc_html_e( 'Details', 'stackpulse' ); ?></span>
			</summary>
			<ul class="sp-checks">
				<?php foreach ( self::install_checks( $data ) as $key => $check ) : ?>
					<?php $points = $scored['lost'][ $key ]; ?>
					<li class="<?php echo $points ? 'is-lost' : ( $check['known'] ? 'is-ok' : 'is-na' ); ?>">
						<span class="sp-checks__label"><?php echo esc_html( $check['label'] ); ?></span>
						<span class="sp-checks__value"><?php echo esc_html( $check['value'] ); ?></span>
						<span class="sp-checks__points">
							<?php
							if ( $points ) {
								/* translators: %d: points taken off the health score. */
								echo esc_html( sprintf( __( '−%d points', 'stackpulse' ), $points ) );
							} else {
								echo $check['known'] ? esc_html__( 'OK', 'stackpulse' ) : esc_html__( 'Not scored', 'stackpulse' );
							}
							?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
			<span class="sp-install__source"><?php esc_html_e( 'Health score by StackPulse. Starts at 100.', 'stackpulse' ); ?></span>
		</details><p>
		<?php
		return $description . trim( ob_get_clean() );
	}

	/**
	 * The checks behind a search result's score, keyed like the scorer's "lost" points.
	 *
	 * @param array $data Plugin data passed to the scorer.
	 * @return array[] { label:string, value:string, known:bool }
	 */
	private static function install_checks( array $data ) {
		$tested = Scorer::branch( $data['tested'] );
		$rated  = $data['num_ratings'] >= 10;

		return array(
			'updated' => array(
				'label' => __( 'Last update', 'stackpulse' ),
				'value' => self::ago( $data['last_updated'] ),
				'known' => (bool) $data['last_updated'],
			),
			'tested'  => array(
				'label' => __( 'Tested up to', 'stackpulse' ),
				'value' => $tested
					? sprintf(
						/* translators: 1: tested-up-to WordPress version, 2: this site's WordPress version. */
						__( '%1$s (you run %2$s)', 'stackpulse' ),
						$tested,
						Scorer::branch( get_bloginfo( 'version' ) )
					)
					: '—',
				'known' => (bool) $tested,
			),
			'rating'  => array(
				'label' => __( 'Rating', 'stackpulse' ),
				'value' => $rated
					? sprintf(
						/* translators: %s: star rating. */
						__( '%s out of 5', 'stackpulse' ),
						number_format_i18n( $data['rating'] / 20, 1 )
					)
					: __( 'Too few ratings', 'stackpulse' ),
				'known' => $rated,
			),
		);
	}
	/* ---------------------------------------------------------------------
	 * Dashboard
	 * ------------------------------------------------------------------ */

	/**
	 * Dashboard widget (site dashboard on the main site, and the network dashboard).
	 */
	public static function dashboard_widget() {
		if ( ! self::allowed() || ( ! is_network_admin() && ! is_main_site() ) ) {
			return;
		}
		wp_add_dashboard_widget( 'stackpulse', __( 'StackPulse', 'stackpulse' ), array( __CLASS__, 'render_widget' ) );
	}

	/**
	 * Dashboard widget body.
	 */
	public static function render_widget() {
		$s = Scanner::summary();
		if ( ! $s['checked_at'] ) {
			printf(
				'<p>%1$s</p><p><a href="%2$s">%3$s</a></p>',
				esc_html__( 'Your plugins have not been checked yet.', 'stackpulse' ),
				esc_url( self::report_url() ),
				esc_html__( 'Open StackPulse', 'stackpulse' )
			);
			return;
		}
		?>
		<div class="sp-widget">
			<div class="sp-widget__head">
				<?php self::print_ring( $s['score'], self::overall_status( $s ), 'md' ); ?>
				<div>
					<strong>
						<?php
						/* translators: %s: letter grade. */
						echo esc_html( sprintf( __( 'Grade %s', 'stackpulse' ), $s['grade'] ) );
						?>
					</strong>
					<p><?php echo esc_html( self::verdict( $s ) ); ?></p>
				</div>
			</div>
			<?php self::distribution_bar( $s ); ?>
			<?php $risky = array_slice( Scanner::risky_items(), 0, 5, true ); ?>
			<?php if ( $risky ) : ?>
				<ul class="sp-widget__list">
					<?php foreach ( $risky as $item ) : ?>
						<li><?php self::print_pill( $item['status'] ); ?> <?php echo esc_html( $item['name'] ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p class="sp-widget__foot">
				<a href="<?php echo esc_url( self::report_url() ); ?>"><?php esc_html_e( 'Open full report', 'stackpulse' ); ?></a>
				<span class="sp-muted">
					<?php
					/* translators: %s: time since last check. */
					echo esc_html( sprintf( __( 'Checked %s ago', 'stackpulse' ), human_time_diff( $s['checked_at'] ) ) );
					?>
				</span>
			</p>
		</div>
		<?php
	}

	/**
	 * Notice on the Dashboard when a closed plugin is installed (the Plugins screen shows inline rows instead).
	 */
	public static function dashboard_notice() {
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'dashboard-network' ), true ) || ! self::allowed() ) {
			return;
		}
		$closed = array_filter(
			Scanner::risky_items(),
			static function ( $item ) {
				return 'closed' === $item['status'];
			}
		);
		if ( ! $closed ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'StackPulse:', 'stackpulse' ),
			/* translators: %s: plugin names. */
			esc_html( sprintf( __( 'These plugins were closed on WordPress.org and will get no security fixes: %s.', 'stackpulse' ), implode( ', ', wp_list_pluck( $closed, 'name' ) ) ) ),
			esc_url( self::report_url() ),
			esc_html__( 'See the report', 'stackpulse' )
		);
	}

	/* ---------------------------------------------------------------------
	 * Site Health tab
	 * ------------------------------------------------------------------ */

	/**
	 * Content of the StackPulse tab in Site Health (report or settings).
	 *
	 * @param string $tab Requested Site Health tab.
	 */
	public static function render_tab( $tab ) {
		if ( self::PAGE !== $tab || ! self::allowed() || ! is_main_site() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only section switch.
		$section = isset( $_GET['section'] ) && 'settings' === sanitize_key( wp_unslash( $_GET['section'] ) ) ? 'settings' : 'report';
		?>
		<div class="health-check-body sp-wrap">

			<?php
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display-only flags set by our own redirects.
			if ( isset( $_GET['stackpulse_scanned'] ) ) :
				?>
				<div class="notice notice-success inline sp-no-print"><p><?php esc_html_e( 'Scan finished. The report is up to date.', 'stackpulse' ); ?></p></div>
			<?php elseif ( isset( $_GET['stackpulse_failed'] ) ) : ?>
				<div class="notice notice-error inline sp-no-print"><p><?php esc_html_e( 'WordPress.org could not be reached, so the report was not updated. Please try again later.', 'stackpulse' ); ?></p></div>
			<?php elseif ( isset( $_GET['stackpulse_snoozed'] ) ) : ?>
				<div class="notice notice-success inline sp-no-print"><p><?php esc_html_e( 'Snooze updated.', 'stackpulse' ); ?></p></div>
				<?php
			endif;
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			?>

			<nav class="sp-subnav sp-no-print" aria-label="<?php esc_attr_e( 'StackPulse sections', 'stackpulse' ); ?>">
				<a href="<?php echo esc_url( self::report_url() ); ?>" class="<?php echo 'report' === $section ? 'is-active' : ''; ?>" <?php echo 'report' === $section ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Report', 'stackpulse' ); ?></a>
				<a href="<?php echo esc_url( self::report_url( 'settings' ) ); ?>" class="<?php echo 'settings' === $section ? 'is-active' : ''; ?>" <?php echo 'settings' === $section ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Settings', 'stackpulse' ); ?></a>
			</nav>

			<?php 'settings' === $section ? self::render_settings() : self::render_report(); ?>
		</div>
		<?php
	}

	/**
	 * The report.
	 */
	private static function render_report() {
		$s        = Scanner::summary();
		$results  = Scanner::results();
		$items    = $results['items'];
		$risky    = Scanner::risky_items();
		$inactive = Scanner::inactive_items();
		$branch   = Scorer::branch( get_bloginfo( 'version' ) );
		$can_del  = current_user_can( 'delete_plugins' );
		$connect  = Settings::connected();

		uasort(
			$items,
			static function ( $a, $b ) {
				$sa = null === $a['score'] ? 101 : $a['score'];
				$sb = null === $b['score'] ? 101 : $b['score'];
				return $sa <=> $sb;
			}
		);
		?>
		<article class="sp-report">

			<header class="sp-report__header">
				<div>
					<p class="sp-eyebrow"><?php esc_html_e( 'Plugin health report', 'stackpulse' ); ?></p>
					<h2 class="sp-report__title"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h2>
					<p class="sp-report__meta">
						<?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?>
						<span aria-hidden="true">·</span>
						<?php
						if ( $s['checked_at'] ) {
							/* translators: %s: date and time. */
							echo esc_html( sprintf( __( 'Generated %s', 'stackpulse' ), wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $s['checked_at'] ) ) );
						} else {
							esc_html_e( 'Not scanned yet', 'stackpulse' );
						}
						?>
						<span aria-hidden="true">·</span>
						<?php
						/* translators: 1: WordPress version, 2: PHP version. */
						echo esc_html( sprintf( __( 'WordPress %1$s · PHP %2$s', 'stackpulse' ), get_bloginfo( 'version' ), PHP_VERSION ) );
						?>
					</p>
				</div>
				<div class="sp-report__actions sp-no-print">
					<?php if ( $connect ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="stackpulse_scan" />
							<?php wp_nonce_field( 'stackpulse_scan' ); ?>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Scan now', 'stackpulse' ); ?></button>
						</form>
					<?php endif; ?>
					<?php if ( $s['checked_at'] ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="stackpulse_export" />
							<?php wp_nonce_field( 'stackpulse_export' ); ?>
							<button type="submit" class="button"><?php esc_html_e( 'Export CSV', 'stackpulse' ); ?></button>
						</form>
						<button type="button" class="button" data-sp-print><?php esc_html_e( 'Print / Save as PDF', 'stackpulse' ); ?></button>
					<?php endif; ?>
				</div>
			</header>

			<?php
			if ( ! $connect ) {
				self::connect_prompt();
			}
			?>

			<?php if ( ! $s['checked_at'] ) : ?>
				<?php if ( $connect ) : ?>
					<div class="sp-card sp-empty">
						<p><?php esc_html_e( 'No report yet. Click "Scan now" to check your plugins.', 'stackpulse' ); ?></p>
					</div>
				<?php endif; ?>
				<?php
				echo '</article>';
				return;
			endif;
			?>

			<section class="sp-overview">
				<div class="sp-card sp-score-card">
					<?php self::print_ring( $s['score'], self::overall_status( $s ), 'lg', __( 'out of 100', 'stackpulse' ) ); ?>
					<div>
						<p class="sp-card__label"><?php esc_html_e( 'Stack health', 'stackpulse' ); ?></p>
						<p class="sp-grade sp-grade--<?php echo esc_attr( self::overall_status( $s ) ); ?>">
							<?php
							/* translators: %s: letter grade. */
							echo esc_html( sprintf( __( 'Grade %s', 'stackpulse' ), $s['grade'] ) );
							?>
						</p>
						<p class="sp-verdict"><?php echo esc_html( self::verdict( $s ) ); ?></p>
						<?php self::trend(); ?>
					</div>
				</div>

				<div class="sp-card">
					<p class="sp-card__label">
						<?php
						/* translators: %d: number of plugins. */
						echo esc_html( sprintf( _n( '%d plugin checked', '%d plugins checked', $s['total'], 'stackpulse' ), $s['total'] ) );
						?>
					</p>
					<?php self::distribution_bar( $s ); ?>
					<ul class="sp-legend">
						<?php foreach ( Scorer::labels() as $status => $label ) : ?>
							<li class="<?php echo $s['counts'][ $status ] ? '' : 'is-zero'; ?>">
								<span class="sp-dot sp-dot--<?php echo esc_attr( $status ); ?>"></span>
								<?php echo esc_html( $label ); ?>
								<b><?php echo (int) $s['counts'][ $status ]; ?></b>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>

				<div class="sp-card">
					<p class="sp-card__label"><?php esc_html_e( 'Key findings', 'stackpulse' ); ?></p>
					<dl class="sp-facts">
						<div class="<?php echo $s['counts']['closed'] ? 'is-bad' : ''; ?>">
							<dt><?php esc_html_e( 'Closed on WordPress.org', 'stackpulse' ); ?></dt>
							<dd><?php echo (int) $s['counts']['closed']; ?></dd>
						</div>
						<div class="<?php echo $s['counts']['abandoned'] ? 'is-bad' : ''; ?>">
							<dt><?php esc_html_e( 'No update in 2+ years', 'stackpulse' ); ?></dt>
							<dd><?php echo (int) $s['counts']['abandoned']; ?></dd>
						</div>
						<div class="<?php echo $s['updates'] ? 'is-warn' : ''; ?>">
							<dt>
								<?php esc_html_e( 'Updates waiting', 'stackpulse' ); ?>
								<?php if ( $s['updates'] && current_user_can( 'update_plugins' ) ) : ?>
									<a class="sp-no-print" href="<?php echo esc_url( is_multisite() ? network_admin_url( 'update-core.php' ) : admin_url( 'update-core.php' ) ); ?>"><?php esc_html_e( 'Update now', 'stackpulse' ); ?></a>
								<?php endif; ?>
							</dt>
							<dd><?php echo (int) $s['updates']; ?></dd>
						</div>
						<div class="<?php echo $s['untested'] ? 'is-warn' : ''; ?>">
							<dt>
								<?php
								/* translators: %s: WordPress version. */
								echo esc_html( sprintf( __( 'Not tested with WordPress %s', 'stackpulse' ), $branch ) );
								?>
							</dt>
							<dd><?php echo (int) $s['untested']; ?></dd>
						</div>
						<div class="<?php echo $inactive ? 'is-warn' : ''; ?>">
							<dt>
								<?php esc_html_e( 'Inactive plugins', 'stackpulse' ); ?>
								<?php if ( $inactive ) : ?>
									<a class="sp-no-print" href="#sp-inactive"><?php esc_html_e( 'Review', 'stackpulse' ); ?></a>
								<?php endif; ?>
							</dt>
							<dd><?php echo (int) count( $inactive ); ?></dd>
						</div>
					</dl>
				</div>
			</section>

			<section class="sp-section">
				<h3 class="sp-section__title">
					<?php esc_html_e( 'Needs attention', 'stackpulse' ); ?>
					<span class="sp-count"><?php echo (int) count( $risky ); ?></span>
					<?php if ( $s['snoozed'] ) : ?>
						<span class="sp-muted">
							<?php
							/* translators: %d: number of plugins. */
							echo esc_html( sprintf( _n( '%d snoozed', '%d snoozed', $s['snoozed'], 'stackpulse' ), $s['snoozed'] ) );
							?>
						</span>
					<?php endif; ?>
				</h3>

				<?php if ( ! $risky ) : ?>
					<div class="sp-card sp-allclear">
						<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
						<?php esc_html_e( 'Nothing needs attention. Every plugin listed on WordPress.org is open and recently maintained.', 'stackpulse' ); ?>
					</div>
				<?php else : ?>
					<div class="sp-issues">
						<?php foreach ( $risky as $file => $item ) : ?>
							<div class="sp-card sp-issue sp-issue--<?php echo esc_attr( $item['status'] ); ?>">
								<div class="sp-issue__head">
									<?php self::print_ring( $item['score'], $item['status'], 'md' ); ?>
									<div>
										<h4><?php echo esc_html( $item['name'] ); ?></h4>
										<?php self::print_pill( $item['status'] ); ?>
										<span class="sp-muted"><?php echo esc_html( 'v' . $item['version'] ); ?> · <?php echo $item['active'] ? esc_html__( 'Active', 'stackpulse' ) : esc_html__( 'Inactive', 'stackpulse' ); ?></span>
									</div>
								</div>
								<ul class="sp-issue__reasons">
									<?php foreach ( $item['reasons'] as $reason ) : ?>
										<li><?php echo esc_html( $reason ); ?></li>
									<?php endforeach; ?>
								</ul>
								<?php if ( ! empty( $item['alternative'] ) ) : ?>
									<div class="sp-alt">
										<span class="sp-alt__label"><?php esc_html_e( 'Suggested replacement', 'stackpulse' ); ?></span>
										<?php self::alternative_link( $item['alternative'], 'sp-alt__link' ); ?>
									</div>
								<?php endif; ?>
								<p class="sp-issue__actions sp-no-print">
									<a href="<?php echo esc_url( self::snooze_url( $file ) ); ?>"><?php esc_html_e( 'Snooze 30 days', 'stackpulse' ); ?></a>
								</p>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</section>

			<section class="sp-section">
				<h3 class="sp-section__title"><?php esc_html_e( 'All plugins', 'stackpulse' ); ?></h3>
				<div class="sp-card sp-card--flush">
					<table class="sp-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Plugin', 'stackpulse' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Score', 'stackpulse' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Status', 'stackpulse' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Last updated', 'stackpulse' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Tested up to', 'stackpulse' ); ?></th>
								<th scope="col" class="sp-num"><?php esc_html_e( 'Active installs', 'stackpulse' ); ?></th>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $items as $file => $item ) : ?>
							<?php
							$tested_ok = ! empty( $item['tested'] ) && ! version_compare( Scorer::branch( $item['tested'] ), $branch, '<' );
							$until     = Scanner::snoozed_until( $file );
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( $item['name'] ); ?></strong>
									<span class="sp-muted sp-block">
										<?php echo esc_html( 'v' . $item['version'] ); ?> · <?php echo $item['active'] ? esc_html__( 'Active', 'stackpulse' ) : esc_html__( 'Inactive', 'stackpulse' ); ?>
									</span>
									<?php if ( ! empty( $item['update'] ) ) : ?>
										<span class="sp-flag sp-flag--update">
											<?php
											/* translators: %s: version number. */
											echo esc_html( sprintf( __( 'Update to %s available', 'stackpulse' ), $item['update'] ) );
											?>
										</span>
									<?php endif; ?>
									<?php if ( $until ) : ?>
										<span class="sp-flag">
											<?php
											/* translators: %s: date. */
											echo esc_html( sprintf( __( 'Snoozed until %s', 'stackpulse' ), wp_date( get_option( 'date_format' ), $until ) ) );
											?>
											<a class="sp-no-print" href="<?php echo esc_url( self::snooze_url( $file, false ) ); ?>"><?php esc_html_e( 'Unsnooze', 'stackpulse' ); ?></a>
										</span>
									<?php endif; ?>
								</td>
								<td>
									<div class="sp-scorebar">
										<?php self::print_ring( $item['score'], $item['status'], 'xs' ); ?>
										<span class="sp-bar"><span class="sp-bar__fill sp-bar__fill--<?php echo esc_attr( $item['status'] ); ?>" style="width:<?php echo (int) $item['score']; ?>%"></span></span>
									</div>
								</td>
								<td><?php self::print_pill( $item['status'] ); ?></td>
								<td>
									<?php if ( ! empty( $item['last_updated'] ) ) : ?>
										<span title="<?php echo esc_attr( $item['last_updated'] ); ?>"><?php echo esc_html( self::ago( $item['last_updated'] ) ); ?></span>
									<?php else : ?>
										<span class="sp-muted">—</span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( ! empty( $item['tested'] ) ) : ?>
										<span class="<?php echo $tested_ok ? 'sp-ok' : 'sp-warn'; ?>"><?php echo esc_html( Scorer::branch( $item['tested'] ) ); ?></span>
									<?php else : ?>
										<span class="sp-muted">—</span>
									<?php endif; ?>
								</td>
								<td class="sp-num">
									<?php if ( empty( $item['installs'] ) ) : ?>
										<span class="sp-muted">—</span>
									<?php else : ?>
										<?php echo esc_html( number_format_i18n( $item['installs'] ) . '+' ); ?>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>

			<section class="sp-section" id="sp-inactive">
				<h3 class="sp-section__title">
					<?php esc_html_e( 'Inactive plugins', 'stackpulse' ); ?>
					<span class="sp-count"><?php echo (int) count( $inactive ); ?></span>
				</h3>
				<?php if ( ! $inactive ) : ?>
					<div class="sp-card sp-allclear">
						<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
						<?php esc_html_e( 'No inactive plugins. Nothing unused is left on the server.', 'stackpulse' ); ?>
					</div>
				<?php else : ?>
					<div class="sp-card">
						<p class="sp-inactive__lead">
							<?php esc_html_e( 'Inactive plugins still sit on the server, and attackers can reach a vulnerable file even when the plugin is off. Delete the ones you no longer use.', 'stackpulse' ); ?>
						</p>
						<ul class="sp-inactive">
							<?php foreach ( $inactive as $file => $item ) : ?>
								<li>
									<span>
										<strong><?php echo esc_html( $item['name'] ); ?></strong>
										<span class="sp-muted"><?php echo esc_html( 'v' . $item['version'] ); ?></span>
									</span>
									<?php self::print_pill( $item['status'] ); ?>
									<?php if ( $can_del ) : ?>
										<a class="sp-delete sp-no-print" href="<?php echo esc_url( self::delete_url( array( $file ) ) ); ?>">
											<?php
											/* translators: %s: plugin name. */
											echo esc_html( sprintf( __( 'Delete %s', 'stackpulse' ), $item['name'] ) );
											?>
										</a>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
						<?php if ( $can_del && count( $inactive ) > 1 ) : ?>
							<p class="sp-no-print">
								<a class="button" href="<?php echo esc_url( self::delete_url( array_keys( $inactive ) ) ); ?>">
									<?php
									/* translators: %d: number of plugins. */
									echo esc_html( sprintf( __( 'Delete all %d inactive plugins', 'stackpulse' ), count( $inactive ) ) );
									?>
								</a>
								<span class="sp-muted"><?php esc_html_e( 'WordPress asks you to confirm before anything is deleted.', 'stackpulse' ); ?></span>
							</p>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</section>

			<footer class="sp-report__footer">
				<details>
					<summary><?php esc_html_e( 'How the score works', 'stackpulse' ); ?></summary>
					<ul>
						<li><?php esc_html_e( 'Every plugin starts at 100.', 'stackpulse' ); ?></li>
						<li><?php esc_html_e( 'Last update: −10 after 6 months, −25 after 1 year (Aging), −50 after 2 years (Abandoned).', 'stackpulse' ); ?></li>
						<li><?php esc_html_e( 'Tested up to: −10 if behind your WordPress version, −20 if 3 or more versions behind.', 'stackpulse' ); ?></li>
						<li><?php esc_html_e( 'Rating: −10 if under 3 stars with at least 10 ratings.', 'stackpulse' ); ?></li>
						<li><?php esc_html_e( 'Update waiting on this site: −15.', 'stackpulse' ); ?></li>
						<li><?php esc_html_e( 'Closed on WordPress.org: 0. Plugins not on WordPress.org are not scored.', 'stackpulse' ); ?></li>
						<li><?php esc_html_e( 'Stack health is the average score of all scored plugins. Grades: A 90+, B 80+, C 70+, D 60+, F below 60.', 'stackpulse' ); ?></li>
					</ul>
				</details>
				<p class="sp-muted"><?php esc_html_e( 'Data: WordPress.org Plugins API and this site\'s update data. Report by StackPulse.', 'stackpulse' ); ?></p>
			</footer>
		</article>
		<?php
	}

	/**
	 * Settings section.
	 */
	private static function render_settings() {
		$settings = Settings::all();
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		?>
		<?php settings_errors(); ?>
		<form method="post" action="options.php" class="sp-settings sp-card">
			<?php settings_fields( 'stackpulse' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'WordPress.org checks', 'stackpulse' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[connect]" value="1" <?php checked( Settings::connected() ); ?> />
							<?php esc_html_e( 'Allow StackPulse to check my plugins with WordPress.org', 'stackpulse' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Sends the slugs of installed plugins to api.wordpress.org, plus the name and tags of closed or abandoned ones to find alternatives. Your site URL and settings are not sent. When this is off, nothing is sent and scheduled checks stop.', 'stackpulse' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="stackpulse-frequency"><?php esc_html_e( 'Check frequency', 'stackpulse' ); ?></label></th>
					<td>
						<select id="stackpulse-frequency" name="<?php echo esc_attr( Settings::OPTION ); ?>[frequency]">
							<option value="twicedaily" <?php selected( $settings['frequency'], 'twicedaily' ); ?>><?php esc_html_e( 'Twice a day', 'stackpulse' ); ?></option>
							<option value="daily" <?php selected( $settings['frequency'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'stackpulse' ); ?></option>
							<option value="weekly" <?php selected( $settings['frequency'], 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'stackpulse' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Emails', 'stackpulse' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Emails', 'stackpulse' ); ?></legend>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[email_alerts]" value="1" <?php checked( $settings['email_alerts'] ); ?> />
								<?php esc_html_e( 'Email me when a plugin is closed or becomes abandoned', 'stackpulse' ); ?>
							</label>
							<br />
							<label>
								<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[weekly]" value="1" <?php checked( $settings['weekly'] ); ?> />
								<?php esc_html_e( 'Send a weekly summary, even when nothing changed', 'stackpulse' ); ?>
							</label>
						</fieldset>
						<p>
							<label for="stackpulse-email" class="screen-reader-text"><?php esc_html_e( 'Email address', 'stackpulse' ); ?></label>
							<input id="stackpulse-email" type="email" class="regular-text" name="<?php echo esc_attr( Settings::OPTION ); ?>[email_to]" value="<?php echo esc_attr( $settings['email_to'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" />
						</p>
						<p class="description"><?php esc_html_e( 'Leave empty to use the site admin email.', 'stackpulse' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Ignore plugins', 'stackpulse' ); ?></th>
					<td>
						<fieldset class="sp-ignore-list">
							<legend class="screen-reader-text"><?php esc_html_e( 'Ignore plugins', 'stackpulse' ); ?></legend>
							<?php
							$own = plugin_basename( STACKPULSE_FILE );
							foreach ( get_plugins() as $file => $data ) :
								$slug = Scanner::slug_for( $file, $data );
								if ( ! $slug || $file === $own ) {
									continue;
								}
								?>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( Settings::OPTION ); ?>[ignored][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, (array) $settings['ignored'], true ) ); ?> />
									<?php echo esc_html( $data['Name'] ); ?>
								</label>
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Ignored plugins are left out of the score, the report and emails. To pause warnings for a while instead, use "Snooze 30 days" in the report.', 'stackpulse' ); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<?php
	}
}
