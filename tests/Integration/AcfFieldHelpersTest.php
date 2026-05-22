<?php
/**
 * Integration Tests for ACF Field Helpers
 * 
 * @package PolylangGPTTranslate
 * @group Integration
 */

use PHPUnit\Framework\TestCase;

class AcfFieldHelpersTest extends TestCase
{
    /**
     * Test that ACF Field Helpers class exists
     */
    public function testAcfFieldHelpersExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Field_Helpers'));
    }

    /**
     * Test is_empty_value method with different field types
     * Note: This test may fail if Field_Value_Helpers class is not autoloaded
     * In production, this class is loaded via classmap autoloading
     */
    public function testIsEmptyValue()
    {
        // Skip test if class is not available (autoload issue in test environment)
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Field_Value_Helpers')) {
            $this->markTestSkipped('Field_Value_Helpers class not available in test environment');
            return;
        }
        
        // Test empty string
        $this->assertTrue(PLGT_ACF_Field_Helpers::is_empty_value('', 'text'));
        
        // Test non-empty string
        $this->assertFalse(PLGT_ACF_Field_Helpers::is_empty_value('test', 'text'));
        
        // Test empty array
        $this->assertTrue(PLGT_ACF_Field_Helpers::is_empty_value([], 'repeater'));
        
        // Test non-empty array
        $this->assertFalse(PLGT_ACF_Field_Helpers::is_empty_value([1, 2, 3], 'repeater'));
        
        // Test null
        $this->assertTrue(PLGT_ACF_Field_Helpers::is_empty_value(null, 'text'));
    }

    /**
     * Test handle_pll_state method exists
     */
    public function testHandlePllStateExists()
    {
        $this->assertTrue(method_exists('PLGT_ACF_Field_Helpers', 'handle_pll_state'));
    }

    /**
     * Test link_relationship_field method exists
     */
    public function testLinkRelationshipFieldExists()
    {
        $this->assertTrue(method_exists('PLGT_ACF_Field_Helpers', 'link_relationship_field'));
    }

    /**
     * Test link_taxonomy_field method exists
     */
    public function testLinkTaxonomyFieldExists()
    {
        $this->assertTrue(method_exists('PLGT_ACF_Field_Helpers', 'link_taxonomy_field'));
    }
}