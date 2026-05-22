<?php
/**
 * Integration Tests for Taxonomy Field Linking
 * 
 * @package PolylangGPTTranslate
 * @group Integration
 */

use PHPUnit\Framework\TestCase;

class TaxonomyFieldTest extends TestCase
{
    /**
     * Test that Taxonomy Helpers class exists
     */
    public function testTaxonomyHelpersExists()
    {
        $this->assertTrue(class_exists('PLGT\AutoTranslate\ACF\Helpers\Taxonomy_Helpers'));
    }

    /**
     * Test that link_taxonomy_field method exists
     */
    public function testLinkTaxonomyFieldMethodExists()
    {
        $this->assertTrue(method_exists('PLGT\AutoTranslate\ACF\Helpers\Taxonomy_Helpers', 'link_taxonomy_field'));
    }

    /**
     * Test that handle_taxonomy_field_linking method exists
     */
    public function testHandleTaxonomyFieldLinkingMethodExists()
    {
        $this->assertTrue(method_exists('PLGT\AutoTranslate\ACF\Helpers\Taxonomy_Helpers', 'handle_taxonomy_field_linking'));
    }

    /**
     * Test that convert_taxonomy_to_term_id_format method exists
     */
    public function testConvertTaxonomyToTermIdFormatMethodExists()
    {
        $this->assertTrue(method_exists('PLGT\AutoTranslate\ACF\Helpers\Taxonomy_Helpers', 'convert_taxonomy_to_term_id_format'));
    }

    /**
     * Test link_taxonomy_field with empty value
     */
    public function testLinkTaxonomyFieldWithEmptyValue()
    {
        // Skip if class is not available
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Taxonomy_Helpers')) {
            $this->markTestSkipped('Taxonomy_Helpers class not available in test environment');
            return;
        }
        $field = ['type' => 'taxonomy', 'name' => 'test_field'];
        $result = PLGT_ACF_Field_Helpers::link_taxonomy_field(null, $field, 'vi');
        $this->assertNull($result);
    }

    /**
     * Test link_taxonomy_field with empty array
     */
    public function testLinkTaxonomyFieldWithEmptyArray()
    {
        // Skip if class is not available
        if (!class_exists('PLGT\AutoTranslate\ACF\Helpers\Taxonomy_Helpers')) {
            $this->markTestSkipped('Taxonomy_Helpers class not available in test environment');
            return;
        }
        $field = ['type' => 'taxonomy', 'name' => 'test_field'];
        $result = PLGT_ACF_Field_Helpers::link_taxonomy_field([], $field, 'vi');
        $this->assertEquals([], $result);
    }
}