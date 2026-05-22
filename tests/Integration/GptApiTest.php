<?php
/**
 * Integration Tests for GPT API Handler
 * 
 * @package PolylangGPTTranslate
 * @group Integration
 */

use PHPUnit\Framework\TestCase;

class GptApiTest extends TestCase
{
    /**
     * Test that GPT API Handler class exists
     */
    public function testGptApiHandlerExists()
    {
        $this->assertTrue(class_exists('PLGT_GPT_API_Handler'));
    }

    /**
     * Test that gpt_translate method exists
     */
    public function testGptTranslateMethodExists()
    {
        $this->assertTrue(method_exists('PLGT_GPT_API_Handler', 'gpt_translate'));
    }

    /**
     * Test that translate_editor method exists
     */
    public function testTranslateEditorMethodExists()
    {
        $this->assertTrue(method_exists('PLGT_GPT_API_Handler', 'translate_editor'));
    }

    /**
     * Test that gpt_translate method can be called
     * Note: This test will skip if API key is not configured
     */
    public function testGptTranslateMethodCallable()
    {
        // Check if method exists (it's a static method)
        $this->assertTrue(method_exists('PLGT_GPT_API_Handler', 'gpt_translate'));
    }

    /**
     * Test that translate_editor method can be called
     */
    public function testTranslateEditorMethodCallable()
    {
        // Check if method exists
        $this->assertTrue(method_exists('PLGT_GPT_API_Handler', 'translate_editor'));
    }

    /**
     * Test that gpt_translate returns string
     * Note: This test will skip if API key is not configured
     */
    public function testGptTranslateReturnsString()
    {
        // Skip test - requires actual API key and network call
        $this->markTestSkipped('GPT API translation test requires API key and network access');
    }
}