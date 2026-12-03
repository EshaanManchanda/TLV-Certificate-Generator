<?php
/**
 * Analytics counts (includes/Admin/analytics.php). They used to come from the older wp_certificate_generator log,
 * which keeps certificates deleted since and knows nothing of revocations. They now come from wp_cg_certificates:
 * one per serial number (older versions added a row each time a certificate was generated again), previews left out.
 */
class AnalyticsCountsTest extends WP_UnitTestCase {

	private string $table;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		$this->table = \CertificateGenerator\Database\CustomTables::instance()->get_table( 'certificates' );
		$wpdb->query( "DELETE FROM {$this->table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test table; rolled back after the test
	}

	private function row( array $fields ): void {
		global $wpdb;
		$wpdb->insert(
			$this->table,
			array_merge(
				array(
					'recipient_name'   => 'Analytics Kid',
					'certificate_type' => 'Gold',
					'generated_via'    => 'manual',
					'issued_at'        => current_time( 'mysql' ),
				),
				$fields
			)
		);
	}

	private function days( int $days ): string {
		return gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) + $days * DAY_IN_SECONDS );
	}

	private function seed(): void {
		$this->row( array( 'serial_number' => 'AN-1' ) );
		$this->row( array( 'serial_number' => 'AN-1' ) ); // generated again by an older version: same certificate
		$this->row( array( 'serial_number' => 'AN-2', 'certificate_type' => 'Silver', 'expires_at' => $this->days( 10 ) ) );
		$this->row( array( 'serial_number' => 'AN-3', 'expires_at' => $this->days( -5 ), 'issued_at' => '2025-01-15 10:00:00' ) );
		$this->row( array( 'serial_number' => '' ) );     // no serial: counts once on its own
		$this->row( array( 'serial_number' => 'AN-P', 'generated_via' => 'preview' ) ); // template preview, not issued
	}

	public function test_overview_counts_each_certificate_once_and_skips_previews(): void {
		$this->seed();
		$stats = CertificateGenerator_Analytics_Dashboard::get_instance()->get_overview_stats();

		$this->assertSame( 4, $stats['total_certificates'], 'AN-1 (twice) + AN-2 + AN-3 + the one without a serial' );
		$this->assertSame( 3, $stats['with_serial'] );
		$this->assertSame( 1, $stats['expiring_soon'] );
		$this->assertSame( 1, $stats['expired'] );
		$this->assertSame( 3, $stats['issued_this_month'], 'AN-3 was issued in 2025' );
		$this->assertEquals( 0.1, $stats['avg_per_day'] );
	}

	public function test_chart_data_uses_the_same_rules(): void {
		$this->seed();
		$charts = CertificateGenerator_Analytics_Dashboard::get_instance()->get_chart_data();

		$types = array_column( $charts['by_type'], 'count', 'certificate_type' );
		$this->assertSame( array( 'Gold' => '3', 'Silver' => '1' ), $types );
		$this->assertSame( array( 'manual' => '4' ), array_column( $charts['by_method'], 'count', 'generated_via' ), 'previews are not a method' );

		$status = array_column( $charts['expiration_status'], 'count', 'status' );
		$this->assertSame( 3, $status['Valid'] );
		$this->assertSame( 1, $status['Expiring Soon (30d)'] );
		$this->assertSame( 1, $status['Expired'] );
	}

	public function test_the_old_log_table_is_not_read(): void {
		global $wpdb;
		$legacy = $wpdb->prefix . 'certificate_generator';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $legacy ) ) === $legacy ) {
			$wpdb->insert( $legacy, array( 'student_name' => 'Deleted since', 'certificate_data' => '{}', 'serial_number' => 'OLD-1' ) );
		}
		$this->row( array( 'serial_number' => 'AN-9' ) );

		$this->assertSame( 1, CertificateGenerator_Analytics_Dashboard::get_instance()->get_overview_stats()['total_certificates'] );
	}

	public function test_stat_tiles_keep_one_decimal_and_group_thousands(): void {
		foreach ( array( array( 0.7, '>0.7<' ), array( 1738, '>1,738<' ), array( '12', '>12<' ), array( 2.0, '>2<' ) ) as list( $value, $shown ) ) {
			ob_start();
			certificate_generator_ui_stat( 'Avg', $value );
			$this->assertStringContainsString( $shown, (string) ob_get_clean(), var_export( $value, true ) . ' was rounded to a whole number' );
		}
	}

	public function test_an_empty_table_gives_zeros(): void {
		$stats = CertificateGenerator_Analytics_Dashboard::get_instance()->get_overview_stats();
		$this->assertSame( 0, $stats['total_certificates'] );
		$this->assertSame( array(), CertificateGenerator_Analytics_Dashboard::get_instance()->get_chart_data()['by_type'] );
	}
}
