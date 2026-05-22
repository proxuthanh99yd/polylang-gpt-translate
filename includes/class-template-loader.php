<?php
if (!defined('ABSPATH')) exit;

class PLGT_Template_Loader
{
    public static function load($template_name, $args = [], $return = false)
    {
        $template_path = 'polylang-gpt-translate/' . $template_name;
        $located = locate_template($template_path) ?: PLGT_PATH . 'templates/' . $template_name;
        if (!file_exists($located)) {
            return '';
        }
        extract($args, EXTR_SKIP);
        if ($return) {
            ob_start();
            include $located;
            return ob_get_clean();
        } else {
            include $located;
        }
    }
}
