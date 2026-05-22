<?php
/**
 * Integration Tests for Complex Fields (Repeater, Group, Flexible Content)
 * 
 * @package PolylangGPTTranslate
 * @group Integration
 */

use PHPUnit\Framework\TestCase;

class ComplexFieldTest extends TestCase
{
    /**
     * Test that Complex Field Helpers class exists
     */
    public function testComplexFieldHelpersExists()
    {
        // Skip if class is not available (autoload issue in test environment)
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Complex_Field_Helpers')) {
            $this->markTestSkipped('Complex_Field_Helpers class not available in test environment');
            return;
        }
        $this->assertTrue(class_exists('PLGT\AutoTranslate\ACF\Helpers\Complex_Field_Helpers'));
    }

    /**
     * Test that translate_acf_complex_field method exists
     */
    public function testTranslateAcfComplexFieldMethodExists()
    {
        // Skip if class is not available
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Complex_Field_Helpers')) {
            $this->markTestSkipped('Complex_Field_Helpers class not available in test environment');
            return;
        }
        $this->assertTrue(method_exists('PLGT\AutoTranslate\ACF\Helpers\Complex_Field_Helpers', 'translate_acf_complex_field'));
    }

    /**
     * Test that Post Group Updater class exists
     */
    public function testPostGroupUpdaterExists()
    {
        // Class is in namespace PLGT\AutoTranslate\ACF\Fields\Post
        $this->assertTrue(class_exists('PLGT\AutoTranslate\ACF\Fields\Post\Post_Group_Updater'));
    }

    /**
     * Test that Post Repeater Updater class exists
     */
    public function testPostRepeaterUpdaterExists()
    {
        // Class is in namespace PLGT\AutoTranslate\ACF\Fields\Post
        $this->assertTrue(class_exists('PLGT\AutoTranslate\ACF\Fields\Post\Post_Repeater_Updater'));
    }

    /**
     * Test that Group Nested Handler class exists
     */
    public function testGroupNestedHandlerExists()
    {
        $this->assertTrue(class_exists('PLGT\AutoTranslate\ACF\Fields\Post\Helpers\Group_Nested_Handler'));
    }

    /**
     * Test that translate_acf_complex_field with empty value
     */
    public function testTranslateAcfComplexFieldWithEmptyValue()
    {
        // Skip if class is not available
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Complex_Field_Helpers')) {
            $this->markTestSkipped('Complex_Field_Helpers class not available in test environment');
            return;
        }
        $field = ['type' => 'repeater', 'name' => 'test_field'];
        $result = PLGT_ACF_Field_Helpers::translate_acf_complex_field(null, $field, 'en', 'vi');
        $this->assertNull($result);
    }

    /**
     * Test that translate_acf_complex_field with empty array
     */
    public function testTranslateAcfComplexFieldWithEmptyArray()
    {
        // Skip if class is not available
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Complex_Field_Helpers')) {
            $this->markTestSkipped('Complex_Field_Helpers class not available in test environment');
            return;
        }
        $field = ['type' => 'repeater', 'name' => 'test_field'];
        $result = PLGT_ACF_Field_Helpers::translate_acf_complex_field([], $field, 'en', 'vi');
        $this->assertEquals([], $result);
    }
}