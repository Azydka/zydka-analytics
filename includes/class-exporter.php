<?php
/**
 * Manual CSV exports for Zydka Analytics.
 *
 * @package Zydka_Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Zydka_Analytics_Exporter {
	private const ACTION = 'zydka_analytics_export_csv';
	private const LIMIT  = 1000;

	/**
	 * Register admin export handler.
	 */
	public static function init(): void {
		add_action( 'admin_post_' . self::ACTION, [ __CLASS__, 'handle_export' ] );
	}

	/**
	 * Build a secure export URL for the admin page.
	 *
	 * @param string $type Export type.
	 * @return string
	 */
	public static function export_url( string $type ): string {
		return add_query_arg(
			[
				'action'       => self::ACTION,
				'zydka_export' => $type,
				'_wpnonce'     => wp_create_nonce( self::nonce_action( $type ) ),
			],
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Handle a CSV export request.
	 */
	public static function handle_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die(
				esc_html__( 'Vous n’avez pas l’autorisation d’exporter ces données.', 'zydka-analytics' ),
				'',
				[ 'response' => 403 ]
			);
		}

		$type = isset( $_GET['zydka_export'] ) ? sanitize_key( wp_unslash( $_GET['zydka_export'] ) ) : '';

		if ( ! in_array( $type, [ 'events', 'validated', 'track_summary' ], true ) ) {
			wp_die(
				esc_html__( 'Export inconnu.', 'zydka-analytics' ),
				'',
				[ 'response' => 400 ]
			);
		}

		check_admin_referer( self::nonce_action( $type ) );

		switch ( $type ) {
			case 'events':
				self::export_events();
				break;
			case 'validated':
				self::export_validated_listens();
				break;
			case 'track_summary':
				self::export_track_summary();
				break;
		}
	}

	/**
	 * Export latest received events.
	 */
	private static function export_events(): void {
		global $wpdb;

		$table = self::table_name( 'zydka_stream_events' );

		if ( ! self::table_exists( $table ) ) {
			wp_die(
				esc_html__( 'La table des événements est absente.', 'zydka-analytics' ),
				'',
				[ 'response' => 500 ]
			);
		}

		$rows = $wpdb->get_results(
			"SELECT id, received_at, track_id, event_type, playhead_seconds, duration_seconds, page_url
			FROM {$table}
			ORDER BY id DESC
			LIMIT " . self::LIMIT,
			ARRAY_A
		);

		self::send_csv(
			'zydka-analytics-events-' . gmdate( 'Y-m-d' ) . '.csv',
			[ 'id', 'received_at', 'track_id', 'event_type', 'playhead_seconds', 'duration_seconds', 'page_url' ],
			is_array( $rows ) ? $rows : []
		);
	}

	/**
	 * Export latest validated listens.
	 */
	private static function export_validated_listens(): void {
		global $wpdb;

		$table = self::table_name( 'zydka_validated_streams' );

		if ( ! self::table_exists( $table ) ) {
			wp_die(
				esc_html__( 'La table des écoutes validées est absente.', 'zydka-analytics' ),
				'',
				[ 'response' => 500 ]
			);
		}

		$columns = [ 'id', 'validated_at', 'session_id', 'track_id', 'listen_seconds', 'validation_rule' ];
		$select  = $columns;

		if ( self::column_exists( $table, 'source' ) ) {
			$columns[] = 'source';
			$select[]  = 'source';
		}

		if ( self::column_exists( $table, 'confidence_score' ) ) {
			$columns[] = 'confidence_score';
			$select[]  = 'confidence_score';
		}

		$rows = $wpdb->get_results(
			'SELECT ' . implode( ', ', $select ) . "
			FROM {$table}
			ORDER BY id DESC
			LIMIT " . self::LIMIT,
			ARRAY_A
		);

		self::send_csv(
			'zydka-analytics-validated-listens-' . gmdate( 'Y-m-d' ) . '.csv',
			$columns,
			is_array( $rows ) ? $rows : []
		);
	}

	/**
	 * Export a simple aggregate by track.
	 */
	private static function export_track_summary(): void {
		global $wpdb;

		$table = self::table_name( 'zydka_validated_streams' );

		if ( ! self::table_exists( $table ) ) {
			wp_die(
				esc_html__( 'La table des écoutes validées est absente.', 'zydka-analytics' ),
				'',
				[ 'response' => 500 ]
			);
		}

		$rows = $wpdb->get_results(
			"SELECT
				track_id,
				COUNT(*) AS validated_listens,
				MIN(validated_at) AS first_validation,
				MAX(validated_at) AS last_validation,
				AVG(listen_seconds) AS average_listen_seconds,
				SUM(listen_seconds) AS total_listen_seconds
			FROM {$table}
			WHERE track_id <> ''
			GROUP BY track_id
			ORDER BY validated_listens DESC, last_validation DESC
			LIMIT " . self::LIMIT,
			ARRAY_A
		);

		$rows = self::add_report_context( is_array( $rows ) ? $rows : [], 'track_summary' );

		self::send_csv(
			'zydka-analytics-track-summary-' . gmdate( 'Y-m-d' ) . '.csv',
			[
				'report_source',
				'system_name',
				'developed_by',
				'developed_for',
				'plugin_version',
				'report_type',
				'track_id',
				'validated_listens',
				'first_validation',
				'last_validation',
				'average_listen_seconds',
				'total_listen_seconds',
			],
			$rows
		);
	}

	/**
	 * Add non-sensitive report context to aggregate exports.
	 *
	 * @param array<int,array<string,mixed>> $rows Data rows.
	 * @param string                         $report_type Report type.
	 * @return array<int,array<string,mixed>>
	 */
	private static function add_report_context( array $rows, string $report_type ): array {
		foreach ( $rows as $index => $row ) {
			$rows[ $index ] = array_merge(
				[
					'report_source'  => 'louis94.com',
					'system_name'    => 'Louis94 Verified Plays',
					'developed_by'   => 'Atelier Zydka',
					'developed_for'  => 'louis94.com',
					'plugin_version' => ZYDKA_ANALYTICS_VERSION,
					'report_type'    => $report_type,
				],
				$row
			);
		}

		return $rows;
	}

	/**
	 * Send CSV headers and rows.
	 *
	 * @param string              $filename Download filename.
	 * @param array<int,string>   $columns CSV columns.
	 * @param array<int,mixed[]>  $rows Data rows.
	 */
	private static function send_csv( string $filename, array $columns, array $rows ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		$output = fopen( 'php://output', 'w' );

		if ( false === $output ) {
			exit;
		}

		fputcsv( $output, $columns );

		foreach ( $rows as $row ) {
			$line = [];

			foreach ( $columns as $column ) {
				$line[] = isset( $row[ $column ] ) && is_scalar( $row[ $column ] ) ? (string) $row[ $column ] : '';
			}

			fputcsv( $output, $line );
		}

		fclose( $output );
		exit;
	}

	/**
	 * Build a table name from the active WordPress prefix.
	 *
	 * @param string $suffix Table suffix.
	 * @return string
	 */
	private static function table_name( string $suffix ): string {
		global $wpdb;

		return $wpdb->prefix . $suffix;
	}

	/**
	 * Check whether a table exists.
	 *
	 * @param string $table_name Full table name.
	 * @return bool
	 */
	private static function table_exists( string $table_name ): bool {
		global $wpdb;

		$found = $wpdb->get_var(
			$wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$wpdb->esc_like( $table_name )
			)
		);

		return $found === $table_name;
	}

	/**
	 * Check whether a column exists before using optional data.
	 *
	 * @param string $table_name Full table name.
	 * @param string $column Column name.
	 * @return bool
	 */
	private static function column_exists( string $table_name, string $column ): bool {
		global $wpdb;

		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SHOW COLUMNS FROM {$table_name} LIKE %s",
				$column
			)
		);

		return $found === $column;
	}

	/**
	 * Build a nonce action for one export type.
	 *
	 * @param string $type Export type.
	 * @return string
	 */
	private static function nonce_action( string $type ): string {
		return self::ACTION . '_' . $type;
	}
}
