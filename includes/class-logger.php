<?php

/**
 * PLGT Logger Service
 * Monolog-based logging with channels and levels
 */

namespace PLGT;

use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Formatter\LineFormatter;

if (!defined('ABSPATH')) {
    exit;
}

class PLGT_Logger
{
    /**
     * @var array Logger instances by channel
     */
    private static $loggers = [];

    /**
     * @var string Log directory path
     */
    private static $log_dir = null;

    /**
     * Get or create logger instance for a channel
     *
     * @param string $channel Channel name (e.g., 'acf_post', 'gpt_api')
     * @param int $level Log level (default: Logger::DEBUG)
     * @return Logger
     */
    public static function get_logger($channel = 'general', $level = Logger::DEBUG)
    {
        if (isset(self::$loggers[$channel])) {
            return self::$loggers[$channel];
        }

        // Initialize log directory
        if (self::$log_dir === null) {
            self::$log_dir = self::get_log_directory();
        }

        // Create logger instance
        $logger = new Logger('PLGT.' . $channel);

        // Determine log level from WordPress debug mode
        $wp_debug = defined('WP_DEBUG') && WP_DEBUG;
        $wp_debug_log = defined('WP_DEBUG_LOG') && WP_DEBUG_LOG;
        
        // If WP_DEBUG_LOG is enabled, use it; otherwise use plugin log file
        if ($wp_debug_log && defined('WP_DEBUG_LOG') && WP_DEBUG_LOG) {
            // Use WordPress debug.log
            $log_file = WP_CONTENT_DIR . '/debug.log';
        } else {
            // Use plugin-specific log file
            $log_file = self::$log_dir . '/plgt-' . $channel . '.log';
        }

        // Set log level based on WordPress debug mode
        $log_level = $wp_debug ? Logger::DEBUG : Logger::INFO;

        // Create rotating file handler (keeps 7 days of logs, max 10MB per file)
        $handler = new RotatingFileHandler(
            $log_file,
            7, // Keep 7 days
            $log_level,
            true, // Bubble up
            0664 // File permissions
        );

        // Custom formatter: [YYYY-MM-DD HH:MM:SS] CHANNEL.LEVEL: Message Context
        $formatter = new LineFormatter(
            "[%datetime%] %channel%.%level_name%: %message% %context% %extra%\n",
            'Y-m-d H:i:s',
            true, // Allow inline line breaks
            true  // Ignore empty context/extra
        );
        $handler->setFormatter($formatter);

        $logger->pushHandler($handler);

        // In development, also log to console if WP_DEBUG is enabled
        if ($wp_debug && defined('WP_CLI') && WP_CLI) {
            $console_handler = new StreamHandler('php://stdout', $log_level);
            $console_handler->setFormatter($formatter);
            $logger->pushHandler($console_handler);
        }

        self::$loggers[$channel] = $logger;

        return $logger;
    }

    /**
     * Get log directory path
     *
     * @return string
     */
    private static function get_log_directory()
    {
        $upload_dir = wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/plgt-logs';

        // Create directory if it doesn't exist
        if (!file_exists($log_dir)) {
            wp_mkdir_p($log_dir);
            
            // Add .htaccess to protect logs
            $htaccess_content = "Order deny,allow\nDeny from all\n";
            file_put_contents($log_dir . '/.htaccess', $htaccess_content);
            
            // Add index.php to prevent directory listing
            file_put_contents($log_dir . '/index.php', "<?php\n// Silence is golden.\n");
        }

        return $log_dir;
    }

    /**
     * Log debug message
     *
     * @param string $message
     * @param array $context
     * @param string $channel
     */
    public static function debug($message, $context = [], $channel = 'general')
    {
        self::get_logger($channel)->debug($message, $context);
    }

    /**
     * Log info message
     *
     * @param string $message
     * @param array $context
     * @param string $channel
     */
    public static function info($message, $context = [], $channel = 'general')
    {
        self::get_logger($channel)->info($message, $context);
    }

    /**
     * Log warning message
     *
     * @param string $message
     * @param array $context
     * @param string $channel
     */
    public static function warning($message, $context = [], $channel = 'general')
    {
        self::get_logger($channel)->warning($message, $context);
    }

    /**
     * Log error message
     *
     * @param string $message
     * @param array $context
     * @param string $channel
     */
    public static function error($message, $context = [], $channel = 'general')
    {
        self::get_logger($channel)->error($message, $context);
    }

    /**
     * Log ACF Post operations
     *
     * @param string $message
     * @param array $context
     * @param string $level
     */
    public static function acf_post($message, $context = [], $level = 'info')
    {
        $method = $level === 'error' ? 'error' : ($level === 'warning' ? 'warning' : ($level === 'debug' ? 'debug' : 'info'));
        self::$method($message, $context, 'acf_post');
    }

    /**
     * Log ACF Term operations
     *
     * @param string $message
     * @param array $context
     * @param string $level
     */
    public static function acf_term($message, $context = [], $level = 'info')
    {
        $method = $level === 'error' ? 'error' : ($level === 'warning' ? 'warning' : ($level === 'debug' ? 'debug' : 'info'));
        self::$method($message, $context, 'acf_term');
    }

    /**
     * Log GPT API operations
     *
     * @param string $message
     * @param array $context
     * @param string $level
     */
    public static function gpt_api($message, $context = [], $level = 'info')
    {
        $method = $level === 'error' ? 'error' : ($level === 'warning' ? 'warning' : ($level === 'debug' ? 'debug' : 'info'));
        self::$method($message, $context, 'gpt_api');
    }

    /**
     * Log ACF Field Helpers operations
     *
     * @param string $message
     * @param array $context
     * @param string $level
     */
    public static function acf_field_helpers($message, $context = [], $level = 'info')
    {
        $method = $level === 'error' ? 'error' : ($level === 'warning' ? 'warning' : ($level === 'debug' ? 'debug' : 'info'));
        self::$method($message, $context, 'acf_field_helpers');
    }

    /**
     * Log Option Page operations
     *
     * @param string $message
     * @param array $context
     * @param string $level
     */
    public static function option_page($message, $context = [], $level = 'info')
    {
        $method = $level === 'error' ? 'error' : ($level === 'warning' ? 'warning' : ($level === 'debug' ? 'debug' : 'info'));
        self::$method($message, $context, 'option_page');
    }

    /**
     * Log General operations
     *
     * @param string $message
     * @param array $context
     * @param string $level
     */
    public static function general($message, $context = [], $level = 'info')
    {
        $method = $level === 'error' ? 'error' : ($level === 'warning' ? 'warning' : ($level === 'debug' ? 'debug' : 'info'));
        self::$method($message, $context, 'general');
    }

    /**
     * Log Cross-Site Sync operations
     *
     * @param string $message
     * @param array $context
     * @param string $level
     */
    public static function cross_site_sync($message, $context = [], $level = 'info')
    {
        $method = $level === 'error' ? 'error' : ($level === 'warning' ? 'warning' : ($level === 'debug' ? 'debug' : 'info'));
        self::$method($message, $context, 'cross_site_sync');
    }

    /**
     * Clear all loggers (useful for testing)
     */
    public static function clear_loggers()
    {
        self::$loggers = [];
    }
}
