<?php
/**
 * Admin overview page for Zydka Analytics.
 *
 * @package Zydka_Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Zydka_Analytics_Admin_Page {
	private const MENU_SLUG = 'zydka-analytics';

	/**
	 * Register admin hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', [ __CLASS__, 'register_menu' ] );
	}

	/**
	 * Add the WordPress admin menu entry.
	 */
	public static function register_menu(): void {
		add_menu_page(
			__( 'Zydka Analytics - Overview', 'zydka-analytics' ),
			__( 'Zydka Analytics', 'zydka-analytics' ),
			'manage_options',
			self::MENU_SLUG,
			[ __CLASS__, 'render_page' ],
			'dashicons-chart-area',
			58
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Zydka Analytics - Overview', 'zydka-analytics' ),
			__( 'Overview', 'zydka-analytics' ),
			'manage_options',
			self::MENU_SLUG,
			[ __CLASS__, 'render_page' ]
		);
	}

	/**
	 * Render the internal overview.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Vous n’avez pas l’autorisation de consulter cette page.', 'zydka-analytics' ) );
		}

		$data = self::load_dashboard_data();
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Zydka Analytics - Overview', 'zydka-analytics' ); ?></h1>
			<p class="description">
				<?php echo esc_html__( 'Zydka Analytics — développé par Atelier Zydka pour louis94.com.', 'zydka-analytics' ); ?>
			</p>
			<p class="description">
				<?php echo esc_html__( 'Ce tableau est un reporting propriétaire interne louis94.com. Il ne constitue pas un reporting officiel SACEM, Spotify, Apple Music, Deezer, YouTube ou DSP.', 'zydka-analytics' ); ?>
			</p>

			<h2><?php echo esc_html__( 'Vue d’ensemble', 'zydka-analytics' ); ?></h2>
			<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;max-width:1100px;">
				<?php self::render_metric_card( __( 'Événements reçus', 'zydka-analytics' ), $data['summary']['total_events'] ); ?>
				<?php self::render_metric_card( __( 'Écoutes validées', 'zydka-analytics' ), $data['summary']['total_validated'] ); ?>
				<?php self::render_metric_card( __( 'Tracks distinctes', 'zydka-analytics' ), $data['summary']['distinct_tracks'] ); ?>
				<?php self::render_metric_card( __( 'Dernier événement reçu', 'zydka-analytics' ), $data['summary']['last_event_received'] ); ?>
				<?php self::render_metric_card( __( 'Dernière écoute validée', 'zydka-analytics' ), $data['summary']['last_validated_listen'] ); ?>
			</div>

			<?php self::render_exports_section( $data['technical']['table_statuses'] ); ?>
			<?php self::render_top_tracks_table( $data['top_tracks'], ! empty( $data['technical']['table_statuses']['validated'] ) ); ?>
			<?php self::render_events_table( $data['latest_events'], ! empty( $data['technical']['table_statuses']['events'] ) ); ?>
			<?php self::render_validated_table( $data['latest_validated'], ! empty( $data['technical']['table_statuses']['validated'] ) ); ?>
			<?php self::render_technical_state( $data['technical'] ); ?>
		</div>
		<?php
	}

	/**
	 * Gather read-only admin data.
	 *
	 * @return array<string,mixed>
	 */
	private static function load_dashboard_data(): array {
		global $wpdb;

		$tables         = self::get_table_names();
		$table_statuses = [];

		foreach ( $tables as $key => $table_name ) {
			$table_statuses[ $key ] = self::table_exists( $table_name );
		}

		$summary = [
			'total_events'          => self::missing_table_label(),
			'total_validated'       => self::missing_table_label(),
			'distinct_tracks'       => self::missing_table_label(),
			'last_event_received'   => self::missing_table_label(),
			'last_validated_listen' => self::missing_table_label(),
		];

		$top_tracks       = [];
		$latest_events    = [];
		$latest_validated = [];

		if ( $table_statuses['events'] ) {
			$events_table = $tables['events'];

			$summary['total_events']        = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$events_table}" );
			$summary['distinct_tracks']     = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT track_id) FROM {$events_table} WHERE track_id <> ''" );
			$summary['last_event_received'] = self::format_nullable_datetime( $wpdb->get_var( "SELECT MAX(received_at) FROM {$events_table}" ) );

			$latest_events = $wpdb->get_results(
				"SELECT received_at, event_type, track_id, playhead_seconds, page_url
				FROM {$events_table}
				ORDER BY id DESC
				LIMIT 20"
			);
		}

		if ( $table_statuses['validated'] ) {
			$validated_table = $tables['validated'];

			$summary['total_validated']       = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$validated_table}" );
			$summary['last_validated_listen'] = self::format_nullable_datetime( $wpdb->get_var( "SELECT MAX(validated_at) FROM {$validated_table}" ) );

			$top_tracks = $wpdb->get_results(
				"SELECT track_id, COUNT(*) AS validated_count, MAX(validated_at) AS last_validated_at, AVG(listen_seconds) AS avg_listen_seconds
				FROM {$validated_table}
				WHERE track_id <> ''
				GROUP BY track_id
				ORDER BY validated_count DESC, last_validated_at DESC
				LIMIT 10"
			);

			$latest_validated = $wpdb->get_results(
				"SELECT validated_at, track_id, listen_seconds, validation_rule, session_id
				FROM {$validated_table}
				ORDER BY id DESC
				LIMIT 20"
			);
		}

		return [
			'summary'          => $summary,
			'top_tracks'       => is_array( $top_tracks ) ? $top_tracks : [],
			'latest_events'    => is_array( $latest_events ) ? $latest_events : [],
			'latest_validated' => is_array( $latest_validated ) ? $latest_validated : [],
			'technical'        => [
				'endpoint'       => '/wp-json/' . ZYDKA_ANALYTICS_REST_NAMESPACE . '/streams/event',
				'version'        => ZYDKA_ANALYTICS_VERSION,
				'prefix'         => $wpdb->prefix,
				'tables'         => $tables,
				'table_statuses' => $table_statuses,
			],
		];
	}

	/**
	 * Build plugin table names from the active WordPress prefix.
	 *
	 * @return array<string,string>
	 */
	private static function get_table_names(): array {
		global $wpdb;

		return [
			'events'    => $wpdb->prefix . 'zydka_stream_events',
			'sessions'  => $wpdb->prefix . 'zydka_stream_sessions',
			'validated' => $wpdb->prefix . 'zydka_validated_streams',
		];
	}

	/**
	 * Check whether a database table exists.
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
	 * Render one overview metric card.
	 *
	 * @param string     $label Metric label.
	 * @param int|string $value Metric value.
	 */
	private static function render_metric_card( string $label, $value ): void {
		?>
		<div class="card" style="margin:0;max-width:none;">
			<h3 style="margin:0 0 8px;font-size:13px;"><?php echo esc_html( $label ); ?></h3>
			<div style="font-size:24px;font-weight:600;line-height:1.2;">
				<?php echo esc_html( self::format_display_value( $value ) ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render manual CSV exports.
	 *
	 * @param array<string,bool> $table_statuses Table status map.
	 */
	private static function render_exports_section( array $table_statuses ): void {
		$events_available    = ! empty( $table_statuses['events'] );
		$validated_available = ! empty( $table_statuses['validated'] );
		?>
		<h2><?php echo esc_html__( 'Exports CSV', 'zydka-analytics' ); ?></h2>
		<div class="card" style="max-width:1100px;">
			<p>
				<?php echo esc_html__( 'Exports internes des données propriétaires louis94.com. Ces exports ne constituent pas des rapports DSP, SACEM, Spotify, Apple Music, Deezer ou YouTube.', 'zydka-analytics' ); ?>
			</p>
			<p>
				<?php self::render_export_button( __( 'Exporter les événements reçus', 'zydka-analytics' ), 'events', $events_available ); ?>
				<?php self::render_export_button( __( 'Exporter les écoutes validées', 'zydka-analytics' ), 'validated', $validated_available ); ?>
				<?php self::render_export_button( __( 'Exporter le résumé par track', 'zydka-analytics' ), 'track_summary', $validated_available ); ?>
			</p>
			<?php if ( ! $events_available || ! $validated_available ) : ?>
				<p class="description"><?php echo esc_html__( 'Un export est indisponible quand sa table source est absente.', 'zydka-analytics' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render one export button or disabled explanation.
	 *
	 * @param string $label Button label.
	 * @param string $type Export type.
	 * @param bool   $available Whether the backing table exists.
	 */
	private static function render_export_button( string $label, string $type, bool $available ): void {
		if ( ! $available ) {
			?>
			<span class="button disabled" aria-disabled="true" style="margin-right:8px;"><?php echo esc_html( $label ); ?></span>
			<?php
			return;
		}

		?>
		<a class="button button-secondary" style="margin-right:8px;" href="<?php echo esc_url( Zydka_Analytics_Exporter::export_url( $type ) ); ?>">
			<?php echo esc_html( $label ); ?>
		</a>
		<?php
	}

	/**
	 * Render top validated tracks.
	 *
	 * @param array<int,object> $rows Top track rows.
	 * @param bool              $table_exists Whether the source table exists.
	 */
	private static function render_top_tracks_table( array $rows, bool $table_exists ): void {
		?>
		<h2><?php echo esc_html__( 'Top tracks validées', 'zydka-analytics' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php echo esc_html__( 'Track', 'zydka-analytics' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Écoutes validées', 'zydka-analytics' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Dernière validation', 'zydka-analytics' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Écoute moyenne', 'zydka-analytics' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $table_exists ) : ?>
					<?php self::render_empty_row( 4, __( 'Table absente.', 'zydka-analytics' ) ); ?>
				<?php elseif ( empty( $rows ) ) : ?>
					<?php self::render_empty_row( 4, self::empty_value_label() ); ?>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( (string) $row->track_id ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $row->validated_count ) ); ?></td>
							<td><?php echo esc_html( self::format_nullable_datetime( $row->last_validated_at ?? '' ) ); ?></td>
							<td><?php echo esc_html( self::format_seconds( $row->avg_listen_seconds ?? null ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render latest received events.
	 *
	 * @param array<int,object> $rows Event rows.
	 * @param bool              $table_exists Whether the source table exists.
	 */
	private static function render_events_table( array $rows, bool $table_exists ): void {
		?>
		<h2><?php echo esc_html__( 'Derniers événements reçus', 'zydka-analytics' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php echo esc_html__( 'Date', 'zydka-analytics' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Événement', 'zydka-analytics' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Track', 'zydka-analytics' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Position', 'zydka-analytics' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Page', 'zydka-analytics' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $table_exists ) : ?>
					<?php self::render_empty_row( 5, __( 'Table absente.', 'zydka-analytics' ) ); ?>
				<?php elseif ( empty( $rows ) ) : ?>
					<?php self::render_empty_row( 5, self::empty_value_label() ); ?>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( self::format_nullable_datetime( $row->received_at ?? '' ) ); ?></td>
							<td><?php echo esc_html( (string) $row->event_type ); ?></td>
							<td><?php echo esc_html( (string) $row->track_id ); ?></td>
							<td><?php echo esc_html( self::format_seconds( $row->playhead_seconds ?? null ) ); ?></td>
							<td><?php self::render_url_cell( (string) ( $row->page_url ?? '' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render latest validated listens.
	 *
	 * @param array<int,object> $rows Validated stream rows.
	 * @param bool              $table_exists Whether the source table exists.
	 */
	private static function render_validated_table( array $rows, bool $table_exists ): void {
		?>
		<h2><?php echo esc_html__( 'Dernières écoutes validées', 'zydka-analytics' ); ?></h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th scope="col"><?php echo esc_html__( 'Date', 'zydka-analytics' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Track', 'zydka-analytics' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Durée écoutée', 'zydka-analytics' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Règle de validation', 'zydka-analytics' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Session', 'zydka-analytics' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( ! $table_exists ) : ?>
					<?php self::render_empty_row( 5, __( 'Table absente.', 'zydka-analytics' ) ); ?>
				<?php elseif ( empty( $rows ) ) : ?>
					<?php self::render_empty_row( 5, self::empty_value_label() ); ?>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( self::format_nullable_datetime( $row->validated_at ?? '' ) ); ?></td>
							<td><?php echo esc_html( (string) $row->track_id ); ?></td>
							<td><?php echo esc_html( self::format_seconds( $row->listen_seconds ?? null ) ); ?></td>
							<td><?php echo esc_html( (string) $row->validation_rule ); ?></td>
							<td><?php echo esc_html( (string) $row->session_id ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render technical state block.
	 *
	 * @param array<string,mixed> $technical Technical data.
	 */
	private static function render_technical_state( array $technical ): void {
		$tables         = is_array( $technical['tables'] ?? null ) ? $technical['tables'] : [];
		$table_statuses = is_array( $technical['table_statuses'] ?? null ) ? $technical['table_statuses'] : [];
		?>
		<h2><?php echo esc_html__( 'État technique', 'zydka-analytics' ); ?></h2>
		<table class="widefat striped" style="max-width:1100px;">
			<tbody>
				<tr>
					<th scope="row"><?php echo esc_html__( 'Endpoint REST', 'zydka-analytics' ); ?></th>
					<td><?php echo esc_html( (string) $technical['endpoint'] ); ?></td>
					<td><?php self::render_badge( 'ok' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html__( 'Version plugin', 'zydka-analytics' ); ?></th>
					<td><?php echo esc_html( (string) $technical['version'] ); ?></td>
					<td><?php self::render_badge( 'ok' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><?php echo esc_html__( 'Préfixe SQL détecté', 'zydka-analytics' ); ?></th>
					<td><?php echo esc_html( (string) $technical['prefix'] ); ?></td>
					<td><?php self::render_badge( '' === (string) $technical['prefix'] ? 'warning' : 'ok' ); ?></td>
				</tr>
				<?php foreach ( $tables as $key => $table_name ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( self::table_label( (string) $key ) ); ?></th>
						<td><code><?php echo esc_html( $table_name ); ?></code></td>
						<td><?php self::render_badge( ! empty( $table_statuses[ $key ] ) ? 'ok' : 'missing' ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render a compact status badge.
	 *
	 * @param string $status Status key.
	 */
	private static function render_badge( string $status ): void {
		$label = __( 'Attention', 'zydka-analytics' );
		$color = '#996800';

		if ( 'ok' === $status ) {
			$label = __( 'OK', 'zydka-analytics' );
			$color = '#008a20';
		} elseif ( 'missing' === $status ) {
			$label = __( 'Table absente', 'zydka-analytics' );
			$color = '#b32d2e';
		}
		?>
		<span style="display:inline-block;padding:2px 8px;border:1px solid currentColor;border-radius:999px;color:<?php echo esc_attr( $color ); ?>;font-size:12px;font-weight:600;">
			<?php echo esc_html( $label ); ?>
		</span>
		<?php
	}

	/**
	 * Render a table empty state row.
	 *
	 * @param int    $columns Column count.
	 * @param string $message Empty message.
	 */
	private static function render_empty_row( int $columns, string $message ): void {
		?>
		<tr>
			<td colspan="<?php echo esc_attr( (string) $columns ); ?>"><?php echo esc_html( $message ); ?></td>
		</tr>
		<?php
	}

	/**
	 * Render a safe URL cell.
	 *
	 * @param string $url Stored page URL.
	 */
	private static function render_url_cell( string $url ): void {
		if ( '' === $url ) {
			echo esc_html( self::empty_value_label() );
			return;
		}

		?>
		<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer">
			<?php echo esc_html( self::truncate( $url, 80 ) ); ?>
		</a>
		<?php
	}

	/**
	 * Format a nullable MySQL datetime value for display.
	 *
	 * @param mixed $value Date value.
	 * @return string
	 */
	private static function format_nullable_datetime( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		if ( '' === $value || '0000-00-00 00:00:00' === $value ) {
			return self::empty_value_label();
		}

		$timestamp = strtotime( $value );

		if ( false === $timestamp ) {
			return $value;
		}

		return wp_date(
			sprintf( '%s %s', get_option( 'date_format' ), get_option( 'time_format' ) ),
			$timestamp
		);
	}

	/**
	 * Format seconds for display.
	 *
	 * @param mixed $value Seconds value.
	 * @return string
	 */
	private static function format_seconds( $value ): string {
		if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
			return self::empty_value_label();
		}

		$total_seconds = max( 0, (int) round( (float) $value ) );
		$minutes       = intdiv( $total_seconds, 60 );
		$seconds       = $total_seconds % 60;

		if ( $minutes > 0 ) {
			return sprintf(
				/* translators: 1: minutes, 2: seconds. */
				__( '%1$d min %2$d s', 'zydka-analytics' ),
				$minutes,
				$seconds
			);
		}

		return sprintf(
			/* translators: %d is a number of seconds. */
			__( '%d s', 'zydka-analytics' ),
			$seconds
		);
	}

	/**
	 * Format generic display values.
	 *
	 * @param mixed $value Value to format.
	 * @return string
	 */
	private static function format_display_value( $value ): string {
		if ( is_int( $value ) ) {
			return number_format_i18n( $value );
		}

		return is_scalar( $value ) ? (string) $value : self::empty_value_label();
	}

	/**
	 * Truncate long text without trusting it.
	 *
	 * @param string $value Text value.
	 * @param int    $max_length Maximum length.
	 * @return string
	 */
	private static function truncate( string $value, int $max_length ): string {
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			if ( mb_strlen( $value ) <= $max_length ) {
				return $value;
			}

			return mb_substr( $value, 0, $max_length - 3 ) . '...';
		}

		if ( strlen( $value ) <= $max_length ) {
			return $value;
		}

		return substr( $value, 0, $max_length - 3 ) . '...';
	}

	/**
	 * Return a human table label.
	 *
	 * @param string $key Table key.
	 * @return string
	 */
	private static function table_label( string $key ): string {
		switch ( $key ) {
			case 'events':
				return 'zydka_stream_events';
			case 'sessions':
				return 'zydka_stream_sessions';
			case 'validated':
				return 'zydka_validated_streams';
			default:
				return $key;
		}
	}

	/**
	 * Return the empty-value label.
	 */
	private static function empty_value_label(): string {
		return __( 'Aucune donnée disponible pour le moment.', 'zydka-analytics' );
	}

	/**
	 * Return the missing-table label.
	 */
	private static function missing_table_label(): string {
		return __( 'Table absente', 'zydka-analytics' );
	}
}
