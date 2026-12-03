<?php
/**
 * The hourly WP-Cron event `certificate_generator_publish_scheduled_templates` (includes/Cron/jobs.php).
 *
 * It was named for publishing scheduled templates, which is the Pro add-on's now (its ScheduledTemplatesTest).
 * The event itself stays in the free plugin because stalled bulk generation jobs are restarted on it
 * (Jobs::resume_stale, covered in JobsEngineTest), and a stored cron hook name can't be renamed without a migration.
 */
class HourlyEventTest extends WP_UnitTestCase {

	private const HOOK = 'certificate_generator_publish_scheduled_templates';

	public function test_the_free_plugin_does_not_publish_scheduled_templates(): void {
		global $wpdb;
		$table = \CertificateGenerator\Database\CustomTables::instance()->get_table( 'certificate_templates' );
		$wpdb->insert(
			$table,
			array(
				'template_name'    => 'Due Yesterday',
				'certificate_type' => 'HourlyType',
				'status'           => 'scheduled',
				'event_date'       => gmdate( 'Y-m-d', strtotime( '-1 day' ) ),
				'created_at'       => current_time( 'mysql' ),
				'updated_at'       => current_time( 'mysql' ),
			)
		);
		$id = (int) $wpdb->insert_id;

		do_action( self::HOOK );

		$this->assertSame( 'scheduled', $wpdb->get_var( $wpdb->prepare( "SELECT status FROM $table WHERE id = %d", $id ) ), 'saved data is left as it is' );
		$this->assertFalse( method_exists( 'CertificateGenerator_Cron_Jobs', 'publish_scheduled_templates' ) );
	}

	public function test_the_hourly_event_is_still_scheduled_and_still_restarts_stalled_jobs(): void {
		wp_clear_scheduled_hook( self::HOOK );

		CertificateGenerator_Cron_Jobs::init();

		$this->assertNotFalse( wp_next_scheduled( self::HOOK ), 'the event is scheduled' );
		$this->assertSame( 'hourly', wp_get_schedule( self::HOOK ) );
		$this->assertNotFalse( has_action( self::HOOK, array( \CertificateGenerator\Services\Jobs::class, 'resume_stale' ) ), 'stalled jobs ride on it' );
	}

	public function test_deactivating_the_free_plugin_clears_the_event(): void {
		CertificateGenerator_Cron_Jobs::init();
		$this->assertNotFalse( wp_next_scheduled( self::HOOK ) );

		CertificateGenerator_Cron_Jobs::deactivate();

		$this->assertFalse( wp_next_scheduled( self::HOOK ) );
	}
}
