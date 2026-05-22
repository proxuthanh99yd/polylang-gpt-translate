<?php
/**
 * Integration Tests for ACF Post Translation
 * 
 * @package PolylangGPTTranslate
 * @group Integration
 */

use PHPUnit\Framework\TestCase;

class PostTranslationTest extends TestCase
{
    /**
     * Test that ACF Post Handler class exists
     */
    public function testAcfPostHandlerExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Post_Handler'));
    }

    /**
     * Test that Post Translation Handler class exists
     */
    public function testPostTranslationHandlerExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Post_Translation_Handler'));
    }

    /**
     * Test that Post Empty Field Handler class exists
     */
    public function testPostEmptyFieldHandlerExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Post_Empty_Field_Handler'));
    }

    /**
     * Test that Post Handler Base class exists
     */
    public function testPostHandlerBaseExists()
    {
        $this->assertTrue(class_exists('PLGT_ACF_Post_Handler_Base'));
    }

    /**
     * Test that translate_only_empty method exists
     */
    public function testTranslateOnlyEmptyExists()
    {
        $this->assertTrue(method_exists('PLGT_ACF_Post_Empty_Field_Handler', 'translate_only_empty'));
    }

    /**
     * Test that Empty Field Processor class exists
     */
    public function testEmptyFieldProcessorExists()
    {
        $this->assertTrue(class_exists('PLGT\AutoTranslate\ACF\Handlers\EmptyField\Empty_Field_Processor'));
    }

    /**
     * Test that Empty Field Dispatcher class exists
     */
    public function testEmptyFieldDispatcherExists()
    {
        $this->assertTrue(class_exists('PLGT\AutoTranslate\ACF\Handlers\EmptyField\Empty_Field_Dispatcher'));
    }
}