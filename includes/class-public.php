<?php
if (!defined('ABSPATH')) exit;

class PLGT_Public
{
    public function init_hooks()
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }
}