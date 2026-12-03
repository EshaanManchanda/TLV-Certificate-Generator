<?php
/**
 * CRUD + bulk-action + filter coverage for src/Admin/Pages/TemplatesPage.php.
 * See StudentsCrudTest.php for the [WB]/[BB] tagging convention.
 *
 * Note: the "Duplicate" row action runs on admin_init via wp_safe_redirect()+exit()
 * (TemplatesPage::register()), which is not safe to invoke directly in-process —
 * covered here only as a black-box check that the link is rendered; the actual
 * redirect/copy behavior needs a browser/HTTP-level (E2E) check.
 */
class TemplatesCrudTest extends WP_UnitTestCase {

	private string $table;
	private string $events_table;

	public function set_up(): void {
		parent::set_up();
		$this->table        = \CertificateGenerator\Database\CustomTables::instance()->get_table( 'certificate_templates' );
		$this->events_table = \CertificateGenerator\Database\CustomTables::instance()->get_table( 'events' );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
	}

	public function tear_down(): void {
		$_POST                     = array();
		$_GET                      = array();
		$_SERVER['REQUEST_METHOD'] = 'GET';
		parent::tear_down();
	}

	private function make_event( string $code ): int {
		global $wpdb;
		$wpdb->insert(
			$this->events_table,
			array(
				'event_code' => $code,
				'event_name' => $code . ' Name',
				'status'     => 'open',
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** [WB]+[BB] valid create writes the row and shows a success notice. */
	public function test_create_template_success(): void {
		global $wpdb;

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'cg_template_nonce' => wp_create_nonce( 'cg_save_template' ),
			'template_name'     => 'Merit Certificate',
			'certificate_type'  => 'Merit',
			'status'            => 'draft',
		);

		$page = new \CertificateGenerator\Admin\Pages\TemplatesPage();
		ob_start();
		$page->render_edit();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Template added.', $output ); // [BB]

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE template_name = %s", 'Merit Certificate' ), ARRAY_A );
		$this->assertNotNull( $row ); // [WB]
		$this->assertSame( 'Merit', $row['certificate_type'] );
		$this->assertSame( 'draft', $row['status'] );
	}

	/** [BB] missing required name/type fails validation; [WB] no row written. */
	public function test_create_template_missing_fields_fails(): void {
		global $wpdb;

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'cg_template_nonce' => wp_create_nonce( 'cg_save_template' ),
			'template_name'     => '',
			'certificate_type'  => '',
		);

		$page = new \CertificateGenerator\Admin\Pages\TemplatesPage();
		ob_start();
		$page->render_edit();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Template name is required.', $output ); // [BB]
		$this->assertStringContainsString( 'Certificate type is required.', $output ); // [BB]
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table}" ) ); // [WB]
	}

	// The "Scheduled" status (auto-publish on the Event Date) is the Pro add-on's, with its Event Date rule: see
	// certificate-generator-pro/tests/ScheduledTemplatesTest.php. The tests below are what the free plugin does on
	// its own, and what the extension hooks (certificate_generator_template_statuses and
	// certificate_generator_template_validation_errors) do.

	private function render_editor( int $id = 0 ): string {
		$_GET['id'] = $id ? (string) $id : '';
		ob_start();
		( new \CertificateGenerator\Admin\Pages\TemplatesPage() )->render_edit();
		return (string) ob_get_clean();
	}

	private function post_template( array $fields, int $id = 0 ): string {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array_merge(
			array(
				'cg_template_nonce' => wp_create_nonce( 'cg_save_template' ),
				'template_name'     => 'Status Test',
				'certificate_type'  => 'Merit',
			),
			$fields
		);
		return $this->render_editor( $id );
	}

	private function make_template( string $status, string $name = 'Stored Template' ): int {
		global $wpdb;
		$wpdb->insert(
			$this->table,
			array(
				'template_name'    => $name,
				'certificate_type' => 'Merit',
				'status'           => $status,
				'event_date'       => '2026-12-15',
				'created_at'       => current_time( 'mysql' ),
				'updated_at'       => current_time( 'mysql' ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	private function status_of( int $id ): string {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$this->table} WHERE id = %d", $id ) );
	}

	/** The free plugin offers Draft, Published and Archived; Scheduled needs the Pro add-on. */
	public function test_the_editor_offers_draft_published_and_archived_only(): void {
		$html = $this->render_editor();

		$this->assertMatchesRegularExpression( '#<select id="status" name="status">(?:(?!</select>).)*value="draft"#s', $html );
		$this->assertStringContainsString( '<option value="published"', $html );
		$this->assertStringContainsString( '<option value="archived"', $html );
		$this->assertStringNotContainsString( '<option value="scheduled"', $html );
		$this->assertStringNotContainsString( 'auto-publishes on the Event Date', $html, 'no hint about a status that is not on offer' );
	}

	public function test_posting_scheduled_without_the_add_on_saves_a_draft(): void {
		global $wpdb;

		$output = $this->post_template( array( 'status' => 'scheduled', 'event_date' => '' ) );

		$this->assertStringContainsString( 'Template added.', $output, 'no Event Date rule without the add-on' );
		$this->assertSame( 'draft', $wpdb->get_var( "SELECT status FROM {$this->table} WHERE template_name = 'Status Test'" ) );
	}

	/** A template saved as scheduled (before the move, or while the add-on was active) must not be quietly rewritten. */
	public function test_a_template_already_saved_as_scheduled_keeps_that_status_when_edited(): void {
		$id = $this->make_template( 'scheduled' );

		$html = $this->render_editor( $id );
		$this->assertMatchesRegularExpression( '#<option value="scheduled"\s+selected=\'selected\'#', $html, 'its status stays selectable and selected' );

		$this->post_template( array( 'status' => 'scheduled', 'template_name' => 'Renamed', 'event_date' => '15-12-2026' ), $id );

		$this->assertSame( 'scheduled', $this->status_of( $id ) );
	}

	public function test_a_template_saved_as_scheduled_can_be_moved_to_another_status(): void {
		$id = $this->make_template( 'scheduled' );

		$this->post_template( array( 'status' => 'published', 'template_name' => 'Now live', 'event_date' => '15-12-2026' ), $id );

		$this->assertSame( 'published', $this->status_of( $id ) );
	}

	public function test_a_status_that_is_neither_offered_nor_current_becomes_a_draft(): void {
		$id = $this->make_template( 'published' );

		$this->post_template( array( 'status' => 'scheduled', 'template_name' => 'Tampered' ), $id );

		$this->assertSame( 'draft', $this->status_of( $id ), 'a crafted status the editor never offered is not accepted' );
	}

	public function test_the_list_filter_and_bulk_actions_do_not_offer_scheduled_without_the_add_on(): void {
		$this->make_template( 'scheduled' );

		ob_start();
		( new \CertificateGenerator\Admin\Pages\TemplatesPage() )->render_list();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Stored Template', $html, 'a scheduled template is still listed' );
		$this->assertStringNotContainsString( '<option value="scheduled"', $html );
		$this->assertStringContainsString( '<option value="draft"', $html );
	}

	public function test_duplicate_to_date_falls_back_to_draft_for_a_status_that_is_not_offered(): void {
		global $wpdb;
		$src = $this->make_template( 'published', 'Participation 2026-06' );

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'cg_delete_template_nonce' => wp_create_nonce( 'cg_delete_template' ),
			'bulk_action'              => 'duplicate_to_date',
			'template_ids'             => array( $src ),
			'bulk_new_event_date'      => '2027-01-20',
			'bulk_new_status'          => 'scheduled',
		);
		ob_start();
		( new \CertificateGenerator\Admin\Pages\TemplatesPage() )->render_list();
		ob_get_clean();

		$this->assertSame( 'draft', $wpdb->get_var( "SELECT status FROM {$this->table} WHERE event_date = '2027-01-20'" ) );
	}

	// ── Extension hooks ────────────────────────────────────────────────────

	public function test_the_statuses_filter_adds_a_status_to_the_editor_the_list_and_the_save(): void {
		global $wpdb;
		$add = static function ( array $statuses ): array {
			$statuses['scheduled'] = 'Scheduled';
			return $statuses;
		};
		add_filter( 'certificate_generator_template_statuses', $add );

		$this->assertArrayHasKey( 'scheduled', \CertificateGenerator\Admin\Pages\TemplatesPage::statuses() );
		$this->assertStringContainsString( '<option value="scheduled"', $this->render_editor() );
		$this->assertStringContainsString( 'auto-publishes on the Event Date', $this->render_editor(), 'the hint appears with the status' );

		$this->post_template( array( 'status' => 'scheduled', 'event_date' => '15-12-2026' ) );
		remove_filter( 'certificate_generator_template_statuses', $add );

		$this->assertSame( 'scheduled', $wpdb->get_var( "SELECT status FROM {$this->table} WHERE template_name = 'Status Test'" ) );
	}

	public function test_a_statuses_filter_that_returns_nothing_usable_keeps_the_free_list(): void {
		$statuses = array( 'draft', 'published', 'archived' );
		foreach ( array( 'not an array', array() ) as $bad ) {
			$break = static fn() => $bad;
			add_filter( 'certificate_generator_template_statuses', $break );
			$this->assertSame( $statuses, array_keys( \CertificateGenerator\Admin\Pages\TemplatesPage::statuses() ) );
			remove_filter( 'certificate_generator_template_statuses', $break );
		}
	}

	public function test_the_validation_filter_can_refuse_a_save_and_receives_what_was_submitted(): void {
		global $wpdb;
		$seen   = null;
		$refuse = static function ( array $errors, array $fields ) use ( &$seen ): array {
			$seen     = $fields;
			$errors[] = 'Blocked by an extension.';
			return $errors;
		};
		add_filter( 'certificate_generator_template_validation_errors', $refuse, 10, 2 );

		$output = $this->post_template( array( 'status' => 'published', 'event_date' => ' 15-12-2026 ' ) );
		remove_filter( 'certificate_generator_template_validation_errors', $refuse, 10 );

		$this->assertStringContainsString( 'Blocked by an extension.', $output );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table}" ), 'nothing is saved while an error remains' );
		$this->assertSame( array( 'status' => 'published', 'event_date' => '15-12-2026' ), $seen, 'event date arrives trimmed' );
	}

	public function test_a_validation_filter_that_returns_a_non_array_keeps_the_errors_so_far(): void {
		global $wpdb;
		$break = static fn() => 'oops';
		add_filter( 'certificate_generator_template_validation_errors', $break, 10, 2 );

		$output = $this->post_template( array( 'status' => 'draft', 'template_name' => '' ) );
		remove_filter( 'certificate_generator_template_validation_errors', $break, 10 );

		$this->assertStringContainsString( 'Template name is required.', $output );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table}" ) );
	}

	/** [BB] created template appears in the rendered list, with its Duplicate action link. */
	public function test_template_appears_in_list_output_with_duplicate_link(): void {
		global $wpdb;
		$wpdb->insert(
			$this->table,
			array(
				'template_name'    => 'Visible Template',
				'certificate_type' => 'Merit',
				'status'           => 'draft',
				'created_at'       => current_time( 'mysql' ),
				'updated_at'       => current_time( 'mysql' ),
			)
		);

		$page = new \CertificateGenerator\Admin\Pages\TemplatesPage();
		ob_start();
		$page->render_list();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Visible Template', $output ); // [BB]
		$this->assertStringContainsString( 'Duplicate', $output ); // [BB]
	}

	/** [WB]+[BB] update in place, no duplicate row. */
	public function test_update_template_success(): void {
		global $wpdb;
		$wpdb->insert(
			$this->table,
			array(
				'template_name'    => 'Old Template',
				'certificate_type' => 'Merit',
				'status'           => 'draft',
				'created_at'       => current_time( 'mysql' ),
				'updated_at'       => current_time( 'mysql' ),
			)
		);
		$id = (int) $wpdb->insert_id;

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_GET['id']                = $id;
		$_POST                     = array(
			'cg_template_nonce' => wp_create_nonce( 'cg_save_template' ),
			'template_name'     => 'New Template',
			'certificate_type'  => 'Merit',
			'status'            => 'published',
		);

		$page = new \CertificateGenerator\Admin\Pages\TemplatesPage();
		ob_start();
		$page->render_edit();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Template updated.', $output ); // [BB]
		$this->assertSame( 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table} WHERE id = {$id}" ) ); // [WB]
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $id ), ARRAY_A );
		$this->assertSame( 'New Template', $row['template_name'] );
		$this->assertSame( 'published', $row['status'] );
	}

	/** [WB] delete removes only the targeted row. */
	public function test_bulk_delete_removes_only_selected_row(): void {
		global $wpdb;
		$wpdb->insert( $this->table, array( 'template_name' => 'Delete Tpl', 'certificate_type' => 'X', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );
		$to_delete = (int) $wpdb->insert_id;
		$wpdb->insert( $this->table, array( 'template_name' => 'Keep Tpl', 'certificate_type' => 'X', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );
		$to_keep = (int) $wpdb->insert_id;

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'cg_delete_template_nonce' => wp_create_nonce( 'cg_delete_template' ),
			'bulk_action'              => 'delete',
			'template_ids'             => array( $to_delete ),
		);

		$page = new \CertificateGenerator\Admin\Pages\TemplatesPage();
		ob_start();
		$page->render_list();
		ob_get_clean();

		$this->assertNull( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $to_delete ), ARRAY_A ) ); // [WB]
		$this->assertNotNull( $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $to_keep ), ARRAY_A ) ); // [WB]
	}

	/** [WB] bulk_edit updates cert_type/status/event_id only (not template_name/template_url). */
	public function test_bulk_edit_updates_cert_type_status_and_event_only(): void {
		global $wpdb;
		$event_id = $this->make_event( 'TPL-BULK-01' );

		$wpdb->insert( $this->table, array( 'template_name' => 'Tpl A', 'certificate_type' => 'Old', 'status' => 'draft', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );
		$id1 = (int) $wpdb->insert_id;
		$wpdb->insert( $this->table, array( 'template_name' => 'Tpl B (untouched)', 'certificate_type' => 'Old', 'status' => 'draft', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );
		$id2_untouched = (int) $wpdb->insert_id;

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'cg_delete_template_nonce' => wp_create_nonce( 'cg_delete_template' ),
			'bulk_action'              => 'bulk_edit',
			'template_ids'             => array( $id1 ),
			'bulk_certificate_type'    => 'New',
			'bulk_status'              => 'published',
			'bulk_event_id'            => (string) $event_id,
		);

		$page = new \CertificateGenerator\Admin\Pages\TemplatesPage();
		ob_start();
		$page->render_list();
		$output = ob_get_clean();

		$this->assertStringContainsString( '1 template(s) updated via bulk edit.', $output ); // [BB]

		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $id1 ), ARRAY_A );
		$this->assertSame( 'New', $row['certificate_type'] ); // [WB]
		$this->assertSame( 'published', $row['status'] );
		$this->assertSame( (string) $event_id, (string) $row['event_id'] );
		$this->assertSame( 'Tpl A', $row['template_name'] ); // name untouched by bulk edit

		$untouched = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $id2_untouched ), ARRAY_A );
		$this->assertSame( 'draft', $untouched['status'] ); // [WB] not selected, unchanged
	}

	/** [BB] event_filter narrows the rendered template list to only the linked event. */
	public function test_event_filter_shows_only_matching_templates(): void {
		global $wpdb;
		$event_a = $this->make_event( 'TPL-FILT-A' );

		$wpdb->insert( $this->table, array( 'template_name' => 'In Event Tpl', 'certificate_type' => 'X', 'event_id' => $event_a, 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );
		$wpdb->insert( $this->table, array( 'template_name' => 'No Event Tpl', 'certificate_type' => 'X', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );

		$_GET = array( 'event_filter' => (string) $event_a );

		$page = new \CertificateGenerator\Admin\Pages\TemplatesPage();
		ob_start();
		$page->render_list();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'In Event Tpl', $output ); // [BB]
		$this->assertStringNotContainsString( 'No Event Tpl', $output ); // [BB]
	}

	/** [BB] status_filter still narrows results as before (no regression from the event filter addition). */
	public function test_status_filter_still_narrows_results(): void {
		global $wpdb;
		$wpdb->insert( $this->table, array( 'template_name' => 'Published Tpl', 'certificate_type' => 'X', 'status' => 'published', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );
		$wpdb->insert( $this->table, array( 'template_name' => 'Draft Tpl', 'certificate_type' => 'X', 'status' => 'draft', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );

		$_GET = array( 'status_filter' => 'published' );

		$page = new \CertificateGenerator\Admin\Pages\TemplatesPage();
		ob_start();
		$page->render_list();
		$output = ob_get_clean();

		$this->assertStringContainsString( 'Published Tpl', $output ); // [BB]
		$this->assertStringNotContainsString( 'Draft Tpl', $output ); // [BB]
	}

	/** [WB] duplicate_to_date copies templates to the new event date, swapping the Y-m in the name. */
	public function test_duplicate_to_new_event_date(): void {
		global $wpdb;
		$wpdb->insert( $this->table, array( 'template_name' => 'Participation 2026-06', 'certificate_type' => 'Participation', 'event_date' => '2026-06-08', 'status' => 'published', 'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ) ) );
		$src = (int) $wpdb->insert_id;

		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = array(
			'cg_delete_template_nonce' => wp_create_nonce( 'cg_delete_template' ),
			'bulk_action'              => 'duplicate_to_date',
			'template_ids'             => array( $src ),
			'bulk_new_event_date'      => '2026-12-15',
			'bulk_new_status'          => 'archived', // (a "scheduled" copy is the Pro add-on's; see the fallback test above)
		);

		ob_start();
		( new \CertificateGenerator\Admin\Pages\TemplatesPage() )->render_list();
		ob_get_clean();

		$copy = $wpdb->get_row( "SELECT * FROM {$this->table} WHERE event_date = '2026-12-15'", ARRAY_A );
		$this->assertNotNull( $copy ); // [WB]
		$this->assertSame( 'Participation 2026-12', $copy['template_name'] );
		$this->assertSame( 'archived', $copy['status'] );
		$this->assertSame( 'published', $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$this->table} WHERE id = %d", $src ) ) ); // original untouched
	}
}
