<?php
/**
 * Integration Tests for ACF Option Page Integration
 * 
 * @package PolylangGPTTranslate
 * @group Integration
 */

use PHPUnit\Framework\TestCase;

class OptionPageIntegrationTest extends TestCase
{
    /**
     * Test that Option Page Integration class exists
     */
    public function testOptionPageIntegrationExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Option_Page_Integration'));
    }

    /**
     * Test that Option Page Handler class exists
     */
    public function testOptionPageHandlerExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Option_Page_Handler'));
    }

    /**
     * Test get_option_translates method exists
     */
    public function testGetOptionTranslatesExists()
    {
        $this->assertTrue(method_exists('PLGT_ACF_Option_Page_Integration', 'get_option_translates'));
    }

    /**
     * Test save_option_translates method exists
     */
    public function testSaveOptionTranslatesExists()
    {
        $this->assertTrue(method_exists('PLGT_ACF_Option_Page_Integration', 'save_option_translates'));
    }

    /**
     * Test get_acf_option_fields method exists
     */
    public function testGetAcfOptionFieldsExists()
    {
        $this->assertTrue(method_exists('PLGT_ACF_Option_Page_Integration', 'get_acf_option_fields'));
    }

    /**
     * Test translate_acf_fields_for_option_page method exists
     */
    public function testTranslateAcfFieldsForOptionPageExists()
    {
        $this->assertTrue(method_exists('PLGT_ACF_Option_Page_Integration', 'translate_acf_fields_for_option_page'));
    }

    /**
     * Test translate_all_option_pages method exists
     */
    public function testTranslateAllOptionPagesExists()
    {
        $this->assertTrue(method_exists('PLGT_ACF_Option_Page_Integration', 'translate_all_option_pages'));
    }
}