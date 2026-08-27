<?php

class GptApiWpTest extends WP_UnitTestCase
{
    public function tearDown(): void
    {
        remove_all_filters('pre_http_request');
        delete_option('plgt_openai_api_key');
        delete_option('plgt_openai_model');
        delete_option('plgt_openai_base_url');
        parent::tearDown();
    }

    public function testGptTranslateReturnsOriginalTextOnHttpError()
    {
        $this->configureApiOptions();
        add_filter('pre_http_request', function () {
            return new WP_Error('http_request_failed', 'network down');
        });

        $this->assertSame('Hello', PLGT_GPT_API_Handler::gpt_translate('Hello', 'en', 'vi'));
    }

    public function testGptTranslateReturnsOriginalTextOnInvalidJson()
    {
        $this->configureApiOptions();
        add_filter('pre_http_request', function () {
            return [
                'response' => ['code' => 200, 'message' => 'OK'],
                'body' => '{invalid-json',
            ];
        });

        $this->assertSame('Hello', PLGT_GPT_API_Handler::gpt_translate('Hello', 'en', 'vi'));
    }

    public function testGptTranslateReturnsTranslatedContentOnValidCompletion()
    {
        $this->configureApiOptions();
        add_filter('pre_http_request', function () {
            return [
                'response' => ['code' => 200, 'message' => 'OK'],
                'body' => wp_json_encode([
                    'choices' => [
                        ['message' => ['content' => 'Xin chào']],
                    ],
                ]),
            ];
        });

        $this->assertSame('Xin chào', PLGT_GPT_API_Handler::gpt_translate('Hello', 'en', 'vi'));
    }

    private function configureApiOptions(): void
    {
        update_option('plgt_openai_api_key', 'test-api-key');
        update_option('plgt_openai_model', 'test-model');
        update_option('plgt_openai_base_url', 'https://api.example.test/v1/chat/completions');
    }
}
