<?php
/**
 * Recipient filters on Bulk Send, Download Certificates and the CSV exports.
 *
 * The filter FIELDS (Event, certificate type, school, year, issue dates, email, import source) are the Pro add-on's:
 * each screen fires certificate_generator_recipient_filter_fields where they go (the add-on's own
 * RecipientFiltersTest covers them). The free plugin keeps the engine that applies filters, including the School
 * Coordinator scope (SchoolCoordinatorTest, BulkSendAlreadySentTest), and reads them from the request. These tests
 * cover the free plugin on its own: basic choices only, the hook in the right place, the engine intact.
 */
class RecipientFilterFieldsTest extends WP_UnitTestCase {

	/** @var array<int, array{0: callable, 1: string}> */
	private array $spies = array();

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		foreach ( $this->spies as list( $callback ) ) {
			remove_action( 'certificate_generator_recipient_filter_fields', $callback );
		}
		$this->spies = array();
		$_GET        = array();
		$_POST       = array();
		parent::tear_down();
	}

	/** Listens on the hook: records each context and prints a marker where the add-on's fields would go. */
	private function spy( array &$contexts ): void {
		$callback = static function ( $context ) use ( &$contexts ): void {
			$contexts[] = $context;
			echo '<!--spy:' . esc_html( (string) $context ) . '-->';
		};
		add_action( 'certificate_generator_recipient_filter_fields', $callback );
		$this->spies[] = array( $callback );
	}

	private function capture( callable $render ): string {
		ob_start();
		$render();
		return (string) ob_get_clean();
	}

	// ── Bulk Send ──────────────────────────────────────────────────────────

	public function test_bulk_send_offers_recipient_type_and_email_status_only(): void {
		$html = $this->capture( 'certificate_generator_bulk_send_page' );

		$this->assertStringContainsString( 'name="post_types[]"', $html );
		$this->assertStringContainsString( 'name="email_status[]"', $html );
		$this->assertStringContainsString( 'id="cert-start-bulk-send"', $html, 'the send button is still there' );
		foreach ( array( 'cert-filter-events', 'cert-filter-certificate-types', 'cert-filter-schools', 'cert-filter-year', 'cert-filter-sources', 'cert-filter-date-from', 'cert-filter-email-search', 'cert-filter-email-list', 'More filters' ) as $field ) {
			$this->assertStringNotContainsString( $field, $html, "$field belongs to the Pro add-on now" );
		}
	}

	public function test_bulk_send_fires_the_hook_inside_the_form_after_email_status(): void {
		$contexts = array();
		$this->spy( $contexts );

		$html = $this->capture( 'certificate_generator_bulk_send_page' );

		$this->assertSame( array( 'bulk_send' ), $contexts );
		$form  = strpos( $html, 'id="bulk-send-form"' );
		$mark  = strpos( $html, '<!--spy:bulk_send-->' );
		$end   = strpos( $html, '</form>', (int) $form );
		$state = strpos( $html, 'name="email_status[]"' );
		$this->assertTrue( $form < $state && $state < $mark && $mark < $end, 'inside #bulk-send-form, after Email status' );
	}

	public function test_the_filter_options_ajax_action_is_no_longer_registered_by_the_free_plugin(): void {
		$this->assertFalse( has_action( 'wp_ajax_certificate_generator_get_filter_options' ) );
		$this->assertFalse( function_exists( 'certificate_generator_ajax_get_filter_options' ) );
	}

	public function test_bulk_send_still_has_its_preview_and_send_actions(): void {
		$this->assertNotFalse( has_action( 'wp_ajax_certificate_generator_preview_recipients' ) );
		$this->assertNotFalse( has_action( 'wp_ajax_certificate_generator_send_to_filtered' ) );
	}

	// ── Download Certificates ──────────────────────────────────────────────

	public function test_download_offers_the_recipient_type_only(): void {
		$html = $this->capture( 'certificate_generator_render_admin_cert_download_page' );

		$this->assertStringContainsString( 'name="filter_entity"', $html, 'Certificates For (students, teachers, schools)' );
		$this->assertStringContainsString( 'Preview', $html );
		foreach ( array( 'filter_event[]', 'filter_email', 'filter_school[]', 'filter_cert_type[]', 'filter_year[]', 'filter_date_from', 'filter_date_to' ) as $field ) {
			$this->assertStringNotContainsString( 'name="' . $field . '"', $html, "$field belongs to the Pro add-on now" );
		}
	}

	public function test_download_fires_the_hook_for_table_rows_after_certificates_for(): void {
		$contexts = array();
		$this->spy( $contexts );

		$html = $this->capture( 'certificate_generator_render_admin_cert_download_page' );

		$this->assertSame( array( 'download' ), $contexts );
		$entity = strpos( $html, 'name="filter_entity"' );
		$mark   = strpos( $html, '<!--spy:download-->' );
		$table  = strpos( $html, '</table>', (int) $entity );
		$this->assertTrue( $entity < $mark && $mark < $table, 'inside the filter table, after the entity row' );
	}

	/** Filters are read from the request by the free plugin, so a link that carries them still narrows the result. */
	public function test_the_engine_still_applies_filters_from_the_request(): void {
		global $wpdb;
		$table = \CertificateGenerator\Database\CustomTables::instance()->get_table( 'students' );
		foreach ( array( 'EngineTypeA', 'EngineTypeA', 'EngineTypeB' ) as $i => $type ) {
			$wpdb->insert(
				$table,
				array(
					'student_name'     => 'Engine ' . $i,
					'email'            => 'engine' . $i . '@example.test',
					'certificate_type' => $type,
					'issue_date'       => '2026-02-01',
					'import_source'    => 'engine-test',
				)
			);
		}
		$_GET = array(
			'filter_entity'    => 'students',
			'filter_cert_type' => array( 'EngineTypeA' ),
			'filter_email'     => 'engine',
		);

		$filters = certificate_generator_admin_cert_read_filters( 'GET' );

		$this->assertSame( array( 'EngineTypeA' ), $filters['certificate_types'] );
		$this->assertSame( 2, (int) certificate_generator_admin_cert_count( $filters ) );
		$this->assertCount( 2, certificate_generator_admin_cert_query( $filters ) );
	}

	public function test_with_no_filters_the_download_covers_every_record_of_the_type(): void {
		global $wpdb;
		$table = \CertificateGenerator\Database\CustomTables::instance()->get_table( 'students' );
		$before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table" );
		foreach ( array( 'NoFilterA', 'NoFilterB', 'NoFilterC' ) as $i => $type ) {
			$wpdb->insert(
				$table,
				array(
					'student_name'     => 'No filter ' . $i,
					'email'            => 'nofilter' . $i . '@example.test',
					'certificate_type' => $type,
					'issue_date'       => '2026-03-01',
				)
			);
		}
		$_GET = array( 'filter_entity' => 'students' );

		$filters = certificate_generator_admin_cert_read_filters( 'GET' );

		$this->assertSame( $before + 3, (int) certificate_generator_admin_cert_count( $filters ) );
	}

	// ── CSV exports ────────────────────────────────────────────────────────

	public function test_the_export_forms_have_no_filter_fields_without_the_add_on(): void {
		$html = $this->capture( 'certificate_generator_render_export_filter_fields' );

		$this->assertSame( '', $html );
	}

	public function test_the_export_forms_fire_the_hook_and_print_what_the_add_on_supplies(): void {
		$contexts = array();
		$this->spy( $contexts );

		$html = $this->capture( 'certificate_generator_render_export_filter_fields' );

		$this->assertSame( array( 'export' ), $contexts );
		$this->assertSame( '<!--spy:export-->', $html );
	}

	public function test_the_export_still_builds_its_where_clause_from_the_request(): void {
		$_POST = array(
			'filter_cert_type' => array( 'ExportType' ),
			'filter_year'      => array( '2026' ),
		);

		[ $where, $params ] = certificate_generator_export_filter_where();

		$this->assertStringContainsString( 'WHERE', $where );
		$this->assertContains( 'ExportType', $params );
	}

	public function test_the_export_without_filters_covers_everything(): void {
		$_POST = array();

		[ $where, $params ] = certificate_generator_export_filter_where();

		$this->assertSame( '', $where );
		$this->assertSame( array(), $params );
	}
}
