<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CertificateGenerator_Analytics_Dashboard {
	private static $instance = null;

	public static function get_instance() {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_certificate_generator_get_analytics_data', array( $this, 'ajax_get_analytics_data' ) );
		add_action( 'wp_ajax_certificate_generator_export_expiration_report', array( $this, 'export_expiration_report' ) );
		add_action( 'wp_ajax_certificate_generator_export_monthly_report', array( $this, 'export_monthly_report' ) );
	}

	public function add_analytics_menu() {
		add_submenu_page(
			'cg-dashboard',
			'Certificate Analytics',
			'Analytics',
			'certificate_generator_manage_settings',
			'cg-analytics',
			array( $this, 'render_analytics_page' )
		);
	}

	public function enqueue_assets( $hook ) {
		if ( strpos( $hook, 'cg-analytics' ) === false ) {
			return;
		}

		wp_enqueue_script( 'chart-js', CERTIFICATE_GENERATOR_URL . 'assets/vendor/chart.js/chart.umd.min.js', array(), '4.4.0', true );
		wp_enqueue_script( 'cg-analytics-js', CERTIFICATE_GENERATOR_URL . 'assets/js/analytics-script.js', array( 'jquery', 'chart-js' ), '1.0.0', true );

		wp_localize_script(
			'cg-analytics-js',
			'cgAnalytics',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'cg_analytics_nonce' ),
			)
		);
	}

	public function render_analytics_page() {
		if ( ! current_user_can( 'certificate_generator_manage_settings' ) ) {
			return;
		}

		$stats = $this->get_overview_stats();
		?>
		<div class="wrap cg-analytics-page">
			<?php
			certificate_generator_ui_page_header(
				'Certificate Analytics',
				'How many certificates have been issued, how they were generated, and which are about to expire.',
				'<a href="' . esc_url( admin_url( 'admin-ajax.php?action=certificate_generator_export_expiration_report&nonce=' . wp_create_nonce( 'cg_export_nonce' ) ) ) . '" class="button button-primary">Export Expiration Report (CSV)</a>'
				. '<a href="' . esc_url( admin_url( 'admin-ajax.php?action=certificate_generator_export_monthly_report&nonce=' . wp_create_nonce( 'cg_export_nonce' ) ) ) . '" class="button">Export Monthly Report (CSV)</a>'
			);
			?>

			<div class="cg-stats">
				<?php
				certificate_generator_ui_stat( 'Total Certificates', $stats['total_certificates'] );
				certificate_generator_ui_stat( 'Issued This Month', $stats['issued_this_month'] );
				certificate_generator_ui_stat( 'With Serial Number', $stats['with_serial'] );
				certificate_generator_ui_stat( 'Expiring in 30 Days', $stats['expiring_soon'], '', $stats['expiring_soon'] ? 'warn' : '' );
				certificate_generator_ui_stat( 'Expired', $stats['expired'], '', $stats['expired'] ? 'bad' : '' );
				certificate_generator_ui_stat( 'Avg Per Day (30d)', $stats['avg_per_day'] );
				?>
			</div>

			<?php if ( ! $stats['total_certificates'] ) : ?>
				<?php certificate_generator_ui_card_open(); ?>
				<?php echo certificate_generator_ui_empty( 'No certificates issued yet. Charts appear here once certificates are generated or sent.', admin_url( 'admin.php?page=certificate-bulk-send' ), 'Go to Bulk Send', 'chart-bar' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
				<?php certificate_generator_ui_card_close(); ?>
			<?php else : ?>
			<div class="cg-grid cg-charts">
				<?php
				foreach ( array(
					'cg-issuance-chart'   => 'Certificates Issued Over Time',
					'cg-type-chart'       => 'Certificates by Type',
					'cg-method-chart'     => 'Generation Method Distribution',
					'cg-expiration-chart' => 'Expiration Status',
				) as $chart_id => $chart_title ) {
					certificate_generator_ui_card_open( $chart_title, array( 'icon' => 'chart-bar' ) );
					echo '<canvas id="' . esc_attr( $chart_id ) . '"></canvas>';
					certificate_generator_ui_card_close();
				}
				?>
			</div>
			<?php endif; ?>
		</div>

		<script type="application/json" id="cg-analytics-data">
			<?php echo json_encode( $this->get_chart_data() ); ?>
		</script>
		<?php
	}

	/**
	 * One key per issued certificate: older versions added a row each time a certificate was generated again, so
	 * rows that share a serial number count once. Rows without a serial count one each.
	 */
	private const ONE_PER_CERTIFICATE = "COALESCE(NULLIF(serial_number, ''), CONCAT('#', id))";

	/** Previews are drawn for the template editor, not issued. */
	private const ISSUED = "(generated_via IS NULL OR generated_via <> 'preview')";

	/**
	 * The certificates table, or '' when it doesn't exist yet. Counts come from wp_cg_certificates, where
	 * certificates are issued, revoked and deleted; the older wp_certificate_generator log keeps rows that were
	 * deleted since, so it over-counts.
	 */
	private function certificates_table(): string {
		$tables = \CertificateGenerator\Database\CustomTables::instance();
		return $tables->table_exists( 'certificates' ) ? $tables->get_table( 'certificates' ) : '';
	}

	/** Issued certificates matching $where (a fragment with %s placeholders filled from $args). */
	private function count_certificates( string $table, string $where = '1=1', array $args = array() ): int {
		global $wpdb;
		$sql = 'SELECT COUNT(DISTINCT ' . self::ONE_PER_CERTIFICATE . ") FROM $table WHERE " . self::ISSUED . " AND ( $where )";
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table from CustomTables, fixed fragments; values go through prepare()
		return (int) $wpdb->get_var( $args ? $wpdb->prepare( $sql, ...$args ) : $sql );
	}

	/** current_time( 'mysql' ) moved by $days. */
	private function days_from_now( int $days ): string {
		return gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) + $days * DAY_IN_SECONDS );
	}

	public function get_overview_stats() {
		$table = $this->certificates_table();
		if ( '' === $table ) {
			return array(
				'total_certificates' => 0,
				'issued_this_month'  => 0,
				'with_serial'        => 0,
				'expiring_soon'      => 0,
				'expired'            => 0,
				'avg_per_day'        => 0,
			);
		}

		$now          = current_time( 'mysql' );
		$last_30_days = $this->count_certificates( $table, 'issued_at >= %s', array( $this->days_from_now( -30 ) ) );

		return array(
			'total_certificates' => $this->count_certificates( $table ),
			'issued_this_month'  => $this->count_certificates( $table, 'issued_at >= %s', array( current_time( 'Y-m-01 00:00:00' ) ) ),
			'with_serial'        => $this->count_certificates( $table, "serial_number IS NOT NULL AND serial_number <> ''" ),
			'expiring_soon'      => $this->count_certificates( $table, 'expires_at IS NOT NULL AND expires_at BETWEEN %s AND %s', array( $now, $this->days_from_now( 30 ) ) ),
			'expired'            => $this->count_certificates( $table, 'expires_at IS NOT NULL AND expires_at < %s', array( $now ) ),
			'avg_per_day'        => round( $last_30_days / 30, 1 ),
		);
	}

	public function get_chart_data() {
		global $wpdb;
		$table = $this->certificates_table();
		if ( '' === $table ) {
			return array(
				'issuance_over_time' => array(),
				'by_type'            => array(),
				'by_method'          => array(),
				'expiration_status'  => array(),
			);
		}

		$count  = 'COUNT(DISTINCT ' . self::ONE_PER_CERTIFICATE . ')';
		$issued = self::ISSUED;
		$now    = current_time( 'mysql' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table from CustomTables and fixed fragments; no user input
		$issuance_over_time = $wpdb->get_results(
			"SELECT DATE(issued_at) AS date, $count AS count FROM $table
			 WHERE $issued AND issued_at IS NOT NULL
			 GROUP BY DATE(issued_at) ORDER BY date DESC LIMIT 90",
			ARRAY_A
		);
		$by_type = $wpdb->get_results(
			"SELECT certificate_type, $count AS count FROM $table
			 WHERE $issued AND certificate_type IS NOT NULL AND certificate_type <> ''
			 GROUP BY certificate_type ORDER BY count DESC LIMIT 10",
			ARRAY_A
		);
		$by_method = $wpdb->get_results(
			"SELECT generated_via, $count AS count FROM $table
			 WHERE $issued AND generated_via IS NOT NULL
			 GROUP BY generated_via",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

		$expiration_status = array(
			array(
				'status' => 'Valid',
				'count'  => $this->count_certificates( $table, 'expires_at IS NULL OR expires_at > %s', array( $now ) ),
			),
			array(
				'status' => 'Expiring Soon (30d)',
				'count'  => $this->count_certificates( $table, 'expires_at BETWEEN %s AND %s', array( $now, $this->days_from_now( 30 ) ) ),
			),
			array(
				'status' => 'Expired',
				'count'  => $this->count_certificates( $table, 'expires_at IS NOT NULL AND expires_at < %s', array( $now ) ),
			),
		);

		return array(
			'issuance_over_time' => $issuance_over_time,
			'by_type'            => $by_type,
			'by_method'          => $by_method,
			'expiration_status'  => $expiration_status,
		);
	}

	public function ajax_get_analytics_data() {
		check_ajax_referer( 'cg_analytics_nonce', 'nonce' );
		if ( ! current_user_can( 'certificate_generator_manage_settings' ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		wp_send_json_success( $this->get_chart_data() );
	}

	public function export_expiration_report() {
		if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), 'cg_export_nonce' ) ) {
			wp_die( 'Invalid nonce' );
		}
		if ( ! current_user_can( 'certificate_generator_manage_settings' ) ) {
			wp_die( 'Unauthorized' );
		}

		global $wpdb;
		$table_name = $this->certificates_table();
		if ( '' === $table_name ) {
			wp_die( esc_html__( 'No certificate data available to export.', 'certificate-generator' ) );
		}
		$one    = self::ONE_PER_CERTIFICATE;
		$issued = self::ISSUED;

		// One row per certificate (the first row of a serial that has several), previews left out.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table from CustomTables and fixed fragments; no user input
		$results = $wpdb->get_results(
			"SELECT id, recipient_name AS student_name, serial_number, issued_at, expires_at, created_at
             FROM $table_name
             WHERE id IN ( SELECT MIN(id) FROM $table_name WHERE $issued GROUP BY $one )
             ORDER BY expires_at IS NULL, expires_at ASC",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename="certificate_expiration_report_' . gmdate( 'd-m-Y' ) . '.csv"' );

		$output = fopen( 'php://output', 'w' );
		certificate_generator_fputcsv( $output, array( 'ID', 'Student Name', 'Serial Number', 'Issued At', 'Expires At', 'Status', 'Created At' ) );

		foreach ( $results as $row ) {
			if ( empty( $row['expires_at'] ) ) {
				$status = 'No Expiration';
			} else {
				$expires_ts = strtotime( $row['expires_at'] );
				if ( $expires_ts < time() ) {
					$status = 'Expired';
				} elseif ( $expires_ts <= strtotime( '+30 days' ) ) {
					$status = 'Expiring Soon (30d)';
				} else {
					$status = 'Valid';
				}
			}
			certificate_generator_fputcsv(
				$output,
				array(
					$row['id'],
					$row['student_name'],
					$row['serial_number'] ?? 'N/A',
					certificate_generator_format_date( $row['issued_at'] ?? '' ),
					$row['expires_at'] ? certificate_generator_format_date( $row['expires_at'] ) : 'N/A',
					$status,
					certificate_generator_format_date( $row['created_at'] ?? '' ),
				)
			);
		}

		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes a php://output / php://temp stream
		exit;
	}

	public function export_monthly_report() {
		if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), 'cg_export_nonce' ) ) {
			wp_die( 'Invalid nonce' );
		}
		if ( ! current_user_can( 'certificate_generator_manage_settings' ) ) {
			wp_die( 'Unauthorized' );
		}

		global $wpdb;
		$table_name = $this->certificates_table();
		if ( '' === $table_name ) {
			wp_die( esc_html__( 'No certificate data available to export.', 'certificate-generator' ) );
		}
		$one    = self::ONE_PER_CERTIFICATE;
		$issued = self::ISSUED;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- table from CustomTables and fixed fragments; no user input
		$results = $wpdb->get_results(
			"SELECT DATE_FORMAT(issued_at, '%m-%Y') as month, COUNT(DISTINCT $one) as count
             FROM $table_name
             WHERE $issued AND issued_at IS NOT NULL
             GROUP BY DATE_FORMAT(issued_at, '%Y-%m')
             ORDER BY DATE_FORMAT(issued_at, '%Y-%m') DESC",
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared

		header( 'Content-Type: text/csv' );
		header( 'Content-Disposition: attachment; filename="certificate_monthly_report_' . gmdate( 'd-m-Y' ) . '.csv"' );

		$output = fopen( 'php://output', 'w' );
		certificate_generator_fputcsv( $output, array( 'Month', 'Certificates Issued' ) );

		foreach ( $results as $row ) {
			certificate_generator_fputcsv( $output, array( $row['month'], $row['count'] ) );
		}

		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes a php://output / php://temp stream
		exit;
	}
}