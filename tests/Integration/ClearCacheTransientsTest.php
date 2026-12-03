<?php
/**
 * Settings → Clear Cache (certificate_generator_clear_cache_transients()). Until 8.0.0 it deleted only names used
 * before 7.6.0, so the caches the plugin writes today (filter dropdown lists, page URLs, notice flags) were never
 * cleared, and its LIKE patterns treated "_" as a wildcard. It must clear the caches and keep the state that sits
 * next to them: Bulk Send batches, download job data, analytics counters, other plugins' options.
 */
class ClearCacheTransientsTest extends WP_UnitTestCase {

	private function option_exists( string $name ): bool {
		global $wpdb;
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}

	public function test_current_caches_are_cleared(): void {
		$caches = array(
			'certificate_generator_unique_schools',
			'certificate_generator_unique_cert_types',
			'certificate_generator_unique_years',
			'certificate_generator_unique_import_sources',
			'certificate_generator_unique_events',
			'certificate_generator_result_page_url',
			'certificate_generator_verify_page_url',
			'certificate_generator_duplicate_template_warning',
			'certificate_generator_event_date_invalid_42',
		);
		foreach ( $caches as $name ) {
			set_transient( $name, 'cached', HOUR_IN_SECONDS );
		}

		certificate_generator_clear_cache_transients();

		foreach ( $caches as $name ) {
			$this->assertFalse( get_transient( $name ), "$name is cleared" );
			$this->assertFalse( $this->option_exists( '_transient_timeout_' . $name ), "$name timeout row is gone" );
		}
	}

	public function test_names_from_before_7_6_are_cleared(): void {
		foreach ( array( 'cert_search_abc', 'cg_unique_schools', 'certificate_progress_7', 'cert_batch_9', 'cg_event_date_invalid_3', 'cg_duplicate_template_warning' ) as $name ) {
			set_transient( $name, 'old', HOUR_IN_SECONDS );
		}

		certificate_generator_clear_cache_transients();

		foreach ( array( 'cert_search_abc', 'cg_unique_schools', 'certificate_progress_7', 'cert_batch_9', 'cg_event_date_invalid_3', 'cg_duplicate_template_warning' ) as $name ) {
			$this->assertFalse( get_transient( $name ), "$name is cleared" );
		}
	}

	public function test_state_and_look_alike_names_are_kept(): void {
		set_transient( 'certificate_generator_batch_running', array( 'offset' => 50 ), HOUR_IN_SECONDS );
		set_transient( 'certificate_generator_dljob_abc', array( 'cursor' => 3 ), HOUR_IN_SECONDS );
		set_transient( 'certificate_generator_analytics_sent_gold', 12 );
		// "_" was a LIKE wildcard: '_transient_cert_search_%' also matched these.
		add_option( 'xtransientxcertxsearchx1', 'other plugin', '', 'no' );
		add_option( '_transient_certXsearch_1', 'other plugin', '', 'no' );

		certificate_generator_clear_cache_transients();

		$this->assertSame( array( 'offset' => 50 ), get_transient( 'certificate_generator_batch_running' ), 'a running Bulk Send batch is kept' );
		$this->assertSame( array( 'cursor' => 3 ), get_transient( 'certificate_generator_dljob_abc' ), 'a download job is kept' );
		$this->assertSame( 12, (int) get_transient( 'certificate_generator_analytics_sent_gold' ), 'analytics counters are kept' );
		$this->assertTrue( $this->option_exists( 'xtransientxcertxsearchx1' ) );
		$this->assertTrue( $this->option_exists( '_transient_certXsearch_1' ), 'a look-alike name survives the LIKE' );
	}

	public function test_running_it_twice_is_harmless(): void {
		set_transient( 'certificate_generator_unique_years', array( 2026 ), HOUR_IN_SECONDS );
		certificate_generator_clear_cache_transients();
		certificate_generator_clear_cache_transients();
		$this->assertFalse( get_transient( 'certificate_generator_unique_years' ) );
	}
}
