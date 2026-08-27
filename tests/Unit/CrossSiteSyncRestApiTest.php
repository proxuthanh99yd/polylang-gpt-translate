<?php

use PHPUnit\Framework\TestCase;
use PLGT\CrossSiteSync\Server\Sync_REST_API;

if (!class_exists('WP_Error')) {
    class WP_Error
    {
        private string $code;
        private string $message;
        private array $data;

        public function __construct($code = '', $message = '', $data = [])
        {
            $this->code = $code;
            $this->message = $message;
            $this->data = $data;
        }

        public function get_error_code()
        {
            return $this->code;
        }

        public function get_error_message()
        {
            return $this->message;
        }

        public function get_error_data()
        {
            return $this->data;
        }
    }
}

if (!class_exists('WP_REST_Request')) {
    class WP_REST_Request
    {
        private array $headers;
        private string $body;

        public function __construct(array $headers = [], string $body = '')
        {
            $this->headers = $headers;
            $this->body = $body;
        }

        public function get_headers()
        {
            // Mirror WP core canonicalize_header_name(): strtolower + '-' => '_'
            $canonicalized = [];
            foreach ($this->headers as $name => $value) {
                $canonicalized[str_replace('-', '_', strtolower($name))] = $value;
            }

            return $canonicalized;
        }

        public function get_header($name)
        {
            foreach ($this->headers as $header => $value) {
                if (strtolower($header) === strtolower($name)) {
                    return is_array($value) ? ($value[0] ?? '') : $value;
                }
            }

            return '';
        }

        public function get_body()
        {
            return $this->body;
        }
    }
}

class CrossSiteSyncRestApiTest extends TestCase
{
    public function testSafeHeadersRedactsAuthenticationHeaders()
    {
        $request = new WP_REST_Request([
            'x-signature' => ['signature-value'],
            'X-Public-Key' => ['public-key-value'],
            'x-nonce' => ['nonce-value'],
            'Authorization' => ['Bearer secret'],
            'Cookie' => ['wordpress_logged_in=secret'],
            'x-source-site' => ['https://source.example'],
        ]);

        $headers = $this->invokePrivateStatic(Sync_REST_API::class, 'get_safe_headers_for_log', [$request]);

        $this->assertSame(['[redacted]'], $headers['x_signature']);
        $this->assertSame(['[redacted]'], $headers['x_public_key']);
        $this->assertSame(['[redacted]'], $headers['x_nonce']);
        $this->assertSame(['[redacted]'], $headers['authorization']);
        $this->assertSame(['[redacted]'], $headers['cookie']);
        $this->assertSame(['https://source.example'], $headers['x_source_site']);
    }

    public function testVerifyAuthenticationRejectsMissingRequiredHeaders()
    {
        $request = new WP_REST_Request([], '{"post_data":{"post_title":"Hello"}}');

        $result = $this->invokePrivateStatic(Sync_REST_API::class, 'verify_authentication', [$request]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('rest_forbidden', $result->get_error_code());
        $this->assertSame('Missing required authentication headers.', $result->get_error_message());
        $this->assertSame(['status' => 403], $result->get_error_data());
    }

    public function testVerifyAuthenticationRejectsOutOfRangeTimestampBeforeSignatureCheck()
    {
        $request = new WP_REST_Request([
            'X-Timestamp' => [(string) (time() - 301)],
            'X-Nonce' => ['nonce-value'],
            'X-Signature' => ['signature-value'],
            'X-Public-Key' => [base64_encode('public-key-value')],
        ], '{"post_data":{"post_title":"Hello"}}');

        $result = $this->invokePrivateStatic(Sync_REST_API::class, 'verify_authentication', [$request]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('rest_forbidden', $result->get_error_code());
        $this->assertSame('Timestamp is too old or in the future.', $result->get_error_message());
        $this->assertSame(['status' => 403], $result->get_error_data());
    }

    public function testValidateSyncDataRequiresPostDataSourceSiteAndSourcePostId()
    {
        $result = $this->invokePrivateStatic(Sync_REST_API::class, 'validate_sync_data', [[
            'post_data' => ['post_title' => 'Hello'],
            'source_site' => 'https://site-a.example',
        ]]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('missing_field', $result->get_error_code());
        $this->assertSame('Missing required field: source_post_id', $result->get_error_message());
        $this->assertSame(['status' => 400], $result->get_error_data());
    }

    public function testValidateSyncDataRequiresPostTitle()
    {
        $result = $this->invokePrivateStatic(Sync_REST_API::class, 'validate_sync_data', [[
            'post_data' => ['post_title' => ''],
            'source_site' => 'https://site-a.example',
            'source_post_id' => 123,
        ]]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('invalid_data', $result->get_error_code());
        $this->assertSame('Post title is required', $result->get_error_message());
        $this->assertSame(['status' => 400], $result->get_error_data());
    }

    public function testValidateSyncDataAcceptsRequiredPayload()
    {
        $result = $this->invokePrivateStatic(Sync_REST_API::class, 'validate_sync_data', [[
            'post_data' => ['post_title' => 'Hello'],
            'source_site' => 'https://site-a.example',
            'source_post_id' => 123,
        ]]);

        $this->assertTrue($result);
    }

    public function testVerifyAuthenticationFailsClosedWhenPinnedKeyNotConfigured()
    {
        $request = new WP_REST_Request([
            'X-Timestamp' => [(string) time()],
            'X-Nonce' => ['nonce-value'],
            'X-Signature' => ['signature-value'],
            'X-Public-Key' => [base64_encode('-----BEGIN PUBLIC KEY-----attacker-----END PUBLIC KEY-----')],
        ], '{"post_data":{"post_title":"Hello"}}');

        $result = $this->invokePrivateStatic(Sync_REST_API::class, 'verify_authentication', [$request]);

        $this->assertInstanceOf(WP_Error::class, $result);
        $this->assertSame('rest_forbidden', $result->get_error_code());
        $this->assertSame(
            'Web A public key is not configured. Please contact the site administrator.',
            $result->get_error_message()
        );
        $this->assertSame(['status' => 403], $result->get_error_data());
    }

    private function invokePrivateStatic(string $class, string $method, array $args = [])
    {
        $reflection = new ReflectionMethod($class, $method);

        return $reflection->invokeArgs(null, $args);
    }
}
