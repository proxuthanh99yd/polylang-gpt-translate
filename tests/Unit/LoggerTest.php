<?php
/**
 * Unit Tests for PLGT_Logger
 * 
 * @package PolylangGPTTranslate
 * @group Unit
 */

use PHPUnit\Framework\TestCase;
use PLGT\PLGT_Logger;

class LoggerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Clear any existing loggers
        if (method_exists(PLGT_Logger::class, 'reset')) {
            PLGT_Logger::reset();
        }
    }

    /**
     * Test that logger can be instantiated
     */
    public function testLoggerExists()
    {
        $this->assertTrue(class_exists('PLGT\PLGT_Logger'));
    }

    /**
     * Test general logging method
     */
    public function testGeneralLogging()
    {
        $message = 'Test general log message';
        $context = ['key' => 'value'];
        
        // Should not throw exception
        PLGT_Logger::general($message, $context, 'info');
        $this->assertTrue(true);
    }

    /**
     * Test ACF post logging
     */
    public function testAcfPostLogging()
    {
        $message = 'Test ACF post log';
        $context = ['post_id' => 123];
        
        PLGT_Logger::acf_post($message, $context, 'info');
        $this->assertTrue(true);
    }

    /**
     * Test ACF term logging
     */
    public function testAcfTermLogging()
    {
        $message = 'Test ACF term log';
        $context = ['term_id' => 456];
        
        PLGT_Logger::acf_term($message, $context, 'info');
        $this->assertTrue(true);
    }

    /**
     * Test option page logging
     */
    public function testOptionPageLogging()
    {
        $message = 'Test option page log';
        $context = ['option_slug' => 'test-options'];
        
        PLGT_Logger::option_page($message, $context, 'info');
        $this->assertTrue(true);
    }

    /**
     * Test GPT API logging
     */
    public function testGptApiLogging()
    {
        $message = 'Test GPT API log';
        $context = ['request_id' => 'abc123'];
        
        PLGT_Logger::gpt_api($message, $context, 'info');
        $this->assertTrue(true);
    }

    /**
     * Test different log levels
     */
    public function testLogLevels()
    {
        $message = 'Test log levels';
        $context = [];
        
        $levels = ['debug', 'info', 'warning', 'error'];
        
        foreach ($levels as $level) {
            PLGT_Logger::general($message, $context, $level);
            $this->assertTrue(true);
        }
    }

    /**
     * Test logging with empty context
     */
    public function testLoggingWithEmptyContext()
    {
        $message = 'Test with empty context';
        
        PLGT_Logger::general($message, [], 'info');
        $this->assertTrue(true);
    }

    /**
     * Test logging with complex context
     */
    public function testLoggingWithComplexContext()
    {
        $message = 'Test with complex context';
        $context = [
            'post_id' => 123,
            'nested' => [
                'key' => 'value',
                'array' => [1, 2, 3]
            ],
            'object' => (object)['prop' => 'value']
        ];
        
        PLGT_Logger::general($message, $context, 'info');
        $this->assertTrue(true);
    }
}