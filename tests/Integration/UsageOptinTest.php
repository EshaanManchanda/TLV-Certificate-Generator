<?php
/**
 * Opt-in usage ping (includes/Admin/usage-optin.php): nothing leaves the site without an explicit "Allow".
 */
class UsageOptinTest extends WP_UnitTestCase {

	/** @var array<int, array{url: string, body: array}> */
	private array $sent = array();

	public function set_up(): void {
		parent::set_up();
		delete_option( 'certificate_generator_usage_optin' );
		$this->sent = array();
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) {
				if ( CERTIFICATE_GENERATOR_USAGE_ENDPOINT !== $url ) {
					return $preempt; // other requests (cron, rewrite flush…) are not ours to count
				}
				$this->sent[] =array( 'url' => $url, 'body' => json_decode( (string) $args['body'], true ) );
				return array( 'response' => array( 'code' => 200 ), 'body' => '{}', 'headers' => array(), 'cookies' => array() );
			},
			10,
			3
		);
	}

	public function test_nothing_sent_without_optin(): void {
		certificate_generator_usage_send( 'ping' );
		update_option( 'certificate_generator_usage_optin', 'no' );
		certificate_generator_usage_send( 'ping' );
		certificate_generator_deactivate();
		$this->assertSame( array(), $this->sent );
	}

	public function test_allow_sends_activated_with_documented_keys_only(): void {
		update_option( 'certificate_generator_usage_optin', 'yes' );

		$this->assertCount( 1, $this->sent );
		$this->assertSame( CERTIFICATE_GENERATOR_USAGE_ENDPOINT, $this->sent[0]['url'] );
		$body = $this->sent[0]['body'];
		$this->assertSame( 'activated', $body['event'] );
		$this->assertSame(
			array( 'event', 'site_url', 'site_name', 'admin_email', 'plugin_version', 'wp_version', 'php_version', 'locale', 'timezone', 'multisite', 'pro_active', 'certificate_count', 'integrations' ),
			array_keys( $body )
		);
	}

	public function test_opting_out_sends_one_optout_then_stops(): void {
		update_option( 'certificate_generator_usage_optin', 'yes' );
		update_option( 'certificate_generator_usage_optin', 'no' );
		certificate_generator_usage_send( 'ping' );

		$this->assertSame( array( 'activated', 'optout' ), array_column( array_column( $this->sent, 'body' ), 'event' ) );
	}

	public function test_deactivation_pings_only_when_opted_in(): void {
		update_option( 'certificate_generator_usage_optin', 'yes' );
		$this->sent = array();
		certificate_generator_deactivate();

		$this->assertSame( 'deactivated', $this->sent[0]['body']['event'] ?? null );
	}
}
