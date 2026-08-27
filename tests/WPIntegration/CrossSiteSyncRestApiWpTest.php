<?php

use PLGT\CrossSiteSync\Server\Sync_REST_API;

class CrossSiteSyncRestApiWpTest extends WP_UnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        do_action('rest_api_init');
    }

    public function testSyncRoutesAreRegistered()
    {
        $routes = rest_get_server()->get_routes();

        $this->assertArrayHasKey('/plgt/v1/sync', $routes);
        $this->assertArrayHasKey('/plgt/v1/sync-taxonomy', $routes);
        $this->assertArrayHasKey('/plgt/v1/sync/public-key', $routes);
    }

    public function testSyncRouteRejectsMissingAuthenticationHeaders()
    {
        $request = new WP_REST_Request('POST', '/plgt/v1/sync');
        $request->set_body(wp_json_encode([
            'post_data' => ['post_title' => 'Hello'],
            'source_site' => 'site-a',
            'source_post_id' => 123,
        ]));

        $response = rest_do_request($request);

        $this->assertSame(403, $response->get_status());
        $this->assertSame('rest_forbidden', $response->get_data()['code']);
    }

    public function testAuthenticationRejectsOldTimestampBeforeSignatureValidation()
    {
        $request = new WP_REST_Request('POST', '/plgt/v1/sync');
        $request->set_headers([
            'X-Timestamp' => (string) (time() - 301),
            'X-Nonce' => 'nonce-value',
            'X-Signature' => 'signature-value',
            'X-Public-Key' => base64_encode('public-key-value'),
        ]);
        $request->set_body(wp_json_encode([
            'post_data' => ['post_title' => 'Hello'],
            'source_site' => 'site-a',
            'source_post_id' => 123,
        ]));

        $result = $this->invokePrivateStatic(Sync_REST_API::class, 'verify_authentication', [$request]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('Timestamp is too old or in the future.', $result->get_error_message());
    }

    private function invokePrivateStatic(string $class, string $method, array $args = [])
    {
        $reflection = new ReflectionMethod($class, $method);

        return $reflection->invokeArgs(null, $args);
    }
}
