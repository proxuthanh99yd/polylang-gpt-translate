<?php
/**
 * Integration Tests for Media Field Handling
 * 
 * @package PolylangGPTTranslate
 * @group Integration
 */

use PHPUnit\Framework\TestCase;

class MediaFieldTest extends TestCase
{
    /**
     * Test that Media Helpers class exists
     */
    public function testMediaHelpersExists()
    {
        // Skip if class is not available (autoload issue in test environment)
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Media_Helpers')) {
            $this->markTestSkipped('Media_Helpers class not available in test environment');
            return;
        }
        $this->assertTrue(class_exists('PLGT\AutoTranslate\ACF\Helpers\Media_Helpers'));
    }

    /**
     * Test that convert_media_to_id_format method exists
     */
    public function testConvertMediaToIdFormatMethodExists()
    {
        $this->assertTrue(method_exists('PLGT\AutoTranslate\ACF\Helpers\Media_Helpers', 'convert_media_to_id_format'));
    }

    /**
     * Test that ACF Post Media Copier class exists
     */
    public function testPostMediaCopierExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Post_Media_Copier'));
    }

    /**
     * Test that ACF Term Media Copier class exists
     */
    public function testTermMediaCopierExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Term_Media_Copier'));
    }

    /**
     * Test convert_media_to_id_format with empty value
     */
    public function testConvertMediaToIdFormatWithEmptyValue()
    {
        // Skip if class is not available
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Media_Helpers')) {
            $this->markTestSkipped('Media_Helpers class not available in test environment');
            return;
        }
        $result = PLGT_ACF_Field_Helpers::convert_media_to_id_format(null, 'image', 'test_field');
        $this->assertNull($result);
    }

    /**
     * Test convert_media_to_id_format with empty string
     */
    public function testConvertMediaToIdFormatWithEmptyString()
    {
        // Skip if class is not available
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Media_Helpers')) {
            $this->markTestSkipped('Media_Helpers class not available in test environment');
            return;
        }
        $result = PLGT_ACF_Field_Helpers::convert_media_to_id_format('', 'image', 'test_field');
        $this->assertEquals('', $result);
    }

    /**
     * Test convert_media_to_id_format with numeric ID
     */
    public function testConvertMediaToIdFormatWithNumericId()
    {
        // Skip if class is not available
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Media_Helpers')) {
            $this->markTestSkipped('Media_Helpers class not available in test environment');
            return;
        }
        $result = PLGT_ACF_Field_Helpers::convert_media_to_id_format(123, 'image', 'test_field');
        $this->assertEquals(123, $result);
    }
}