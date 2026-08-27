<?php

use PHPUnit\Framework\TestCase;

class BatchTranslationTest extends TestCase
{
    public function testGptTranslateBatchMethodExists()
    {
        $this->assertTrue(method_exists('PLGT_GPT_API_Handler', 'gpt_translate_batch'));
    }

    public function testBatchResponseRequiresEveryRequestedId()
    {
        $method = new ReflectionMethod('PLGT_GPT_API_Handler', 'parse_batch_response');

        $items = [
            ['id' => 'slides.0.heading', 'text' => 'Hello'],
            ['id' => 'slides.1.heading', 'text' => 'World'],
        ];

        $response = json_encode([
            'translations' => [
                ['id' => 'slides.0.heading', 'text' => 'Xin chào'],
            ],
        ]);

        $this->assertFalse($method->invoke(null, $response, $items));
    }

    public function testBatchResponseMapsTranslationsById()
    {
        $method = new ReflectionMethod('PLGT_GPT_API_Handler', 'parse_batch_response');

        $items = [
            ['id' => 'slides.0.heading', 'text' => 'Hello'],
            ['id' => 'slides.1.heading', 'text' => 'World'],
        ];

        $response = json_encode([
            'translations' => [
                ['id' => 'slides.1.heading', 'text' => 'Thế giới'],
                ['id' => 'slides.0.heading', 'text' => 'Xin chào'],
            ],
        ]);

        $this->assertSame([
            'slides.1.heading' => 'Thế giới',
            'slides.0.heading' => 'Xin chào',
        ], $method->invoke(null, $response, $items));
    }

    public function testAcfBatchTranslationHelperExists()
    {
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\ACF_Batch_Translation_Helper')) {
            require_once __DIR__ . '/../../includes/auto-translate/acf/helpers/class-acf-batch-translation-helper.php';
        }

        $this->assertTrue(class_exists('PLGT\AutoTranslate\ACF\Helpers\ACF_Batch_Translation_Helper'));
        $this->assertTrue(method_exists('PLGT\AutoTranslate\ACF\Helpers\ACF_Batch_Translation_Helper', 'translate_batchable_fields'));
    }
}
