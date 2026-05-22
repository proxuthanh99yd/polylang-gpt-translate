<?php
if (!defined('ABSPATH')) exit;

class PLGT_Admin
{
    private $settings;

    public function __construct()
    {
        $this->settings = new PLGT_Settings();
    }

    public function init_hooks()
    {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_notices', [$this, 'show_activation_notice']);
        add_action('admin_head', [$this, 'remove_default_submenu']);

        // Add metabox for translate sync
        add_action('add_meta_boxes', [$this, 'add_translate_sync_metabox']);

        // Add metabox for taxonomy translate sync
        add_action('init', [$this, 'add_taxonomy_translate_sync_metabox']);
    }

    public function add_menu()
    {
        add_menu_page(
            __('Polylang GPT Translate', 'polylang-gpt-translate'),
            __('GPT Translate', 'polylang-gpt-translate'),
            'manage_options',
            'plgt-translate',
            [$this, 'render_settings_page'],
            'dashicons-translation'
        );

        // Add settings submenu
        add_submenu_page(
            'plgt-translate',
            __('Settings', 'polylang-gpt-translate'),
            __('Settings', 'polylang-gpt-translate'),
            'manage_options',
            'plgt-settings',
            [$this, 'render_settings_page']
        );
    }

    // public function render_page()
    // {
    //     PLGT_Template_Loader::load('translate-form.php');
    // }

    public function render_settings_page()
    {
        $this->settings->render_page();
    }



    public function show_activation_notice()
    {
        // Show notice if plugin is newly activated and no API key is set
        if (get_transient('plgt_activated') && !get_option('plgt_openai_api_key')) {
?>
            <div class="notice notice-warning is-dismissible">
                <p>
                    <strong><?php _e('Polylang GPT Translate', 'polylang-gpt-translate'); ?></strong>:
                    <?php _e('Please configure your OpenAI API key to start using the translation features.', 'polylang-gpt-translate'); ?>
                    <a href="<?php echo admin_url('admin.php?page=plgt-settings'); ?>" class="button button-primary"
                        style="margin-left: 10px;">
                        <?php _e('Configure Now', 'polylang-gpt-translate'); ?>
                    </a>
                </p>
            </div>
<?php
            delete_transient('plgt_activated');
        }
    }





    public function remove_default_submenu()
    {
        // Remove the default submenu that WordPress creates automatically
        remove_submenu_page('plgt-translate', 'plgt-translate');
    }

    public function enqueue_assets($hook)
    {
        // Always load admin CSS for taxonomy columns
        wp_enqueue_style('plgt-admin-css', PLGT_URL . 'assets/css/admin.css', [], PLGT_VERSION);

        // Always load admin JS for taxonomy translation functionality
        wp_enqueue_script('plgt-admin-js', PLGT_URL . 'assets/js/admin.js', ['jquery'], PLGT_VERSION, true);

        // Localize script for taxonomy translation AJAX
        wp_localize_script('plgt-admin-js', 'plgt_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('plgt_translate_taxonomy'),
            'translate_sync_nonce' => wp_create_nonce('plgt_translate_sync'),
            'translating_text' => __('Translating with GPT...', 'polylang-gpt-translate'),
            'network_error' => __('Network error. Please try again.', 'polylang-gpt-translate'),
        ]);

        // Load additional assets only for plugin pages
        if ($hook === 'toplevel_page_plgt-translate' || $hook === 'gpt-translate_page_plgt-settings') {
            wp_enqueue_script('plgt-settings-js', PLGT_URL . 'assets/js/settings.js', ['jquery'], PLGT_VERSION, true);

            // Localize script for AJAX functionality
            wp_localize_script('plgt-settings-js', 'PLGT_Ajax', [
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('plgt_translate'),
            ]);
        }
    }

    /**
     * Add translate sync metabox to post editor
     */
    public function add_translate_sync_metabox()
    {
        global $post;

        if (!$post) {
            return;
        }

        // Check if API key is configured
        $api_key = get_option('plgt_openai_api_key', '');
        if (empty($api_key)) {
            return;
        }

        // Check if Polylang is active
        if (!function_exists('pll_get_post_language') || !function_exists('pll_default_language')) {
            return;
        }

        // Get current post language
        $current_lang = pll_get_post_language($post->ID);
        if (!$current_lang) {
            return;
        }

        // Get default language
        $default_lang = pll_default_language();
        if (!$default_lang) {
            return;
        }

        // Only show metabox if current post is NOT default language
        if ($current_lang === $default_lang) {
            return;
        }

        // Check if main language post exists
        $main_lang_post_id = $this->get_main_language_post_id($post->ID);
        if (!$main_lang_post_id) {
            return;
        }

        // Add metabox for all post types that support auto-translate
        $post_types = get_option('plgt_auto_translate_post_types', ['post', 'page']);
        foreach ($post_types as $post_type) {
            add_meta_box(
                'plgt_translate_sync',
                __('ChatGPT Translate', 'polylang-gpt-translate'),
                [$this, 'render_translate_sync_metabox'],
                $post_type,
                'side',
                'high'
            );
        }
    }

    /**
     * Render translate sync metabox
     */
    public function render_translate_sync_metabox($post)
    {
        // Get current post language
        $current_lang = pll_get_post_language($post->ID);
        $default_lang = pll_default_language();
        $main_lang_post_id = $this->get_main_language_post_id($post->ID);

        if (!$main_lang_post_id) {
            echo '<p>' . __('Main language post not found.', 'polylang-gpt-translate') . '</p>';
            return;
        }

        $main_lang_post = get_post($main_lang_post_id);
        if (!$main_lang_post) {
            echo '<p>' . __('Main language post not found.', 'polylang-gpt-translate') . '</p>';
            return;
        }

        $current_lang_name = PLGT_Language_Utils::get_language_name($current_lang);
        $default_lang_name = PLGT_Language_Utils::get_language_name($default_lang);

        PLGT_Template_Loader::load('translate-sync.php', [
            'post' => $post,
            'current_lang' => $current_lang,
            'current_lang_name' => $current_lang_name,
            'default_lang' => $default_lang,
            'default_lang_name' => $default_lang_name,
            'main_lang_post' => $main_lang_post,
        ]);
    }

    /**
     * Get main language post ID from Polylang translations
     */
    private function get_main_language_post_id($post_id)
    {
        if (!function_exists('pll_get_post_translations') || !function_exists('pll_default_language')) {
            return false;
        }

        $default_lang = pll_default_language();
        if (!$default_lang) {
            return false;
        }

        $translations = pll_get_post_translations($post_id);
        if (!is_array($translations) || !isset($translations[$default_lang])) {
            return false;
        }

        return $translations[$default_lang];
    }

    /**
     * Add translate sync metabox to taxonomy term editor
     */
    public function add_taxonomy_translate_sync_metabox()
    {
        // Check if API key is configured
        $api_key = get_option('plgt_openai_api_key', '');
        if (empty($api_key)) {
            return;
        }

        // Check if Polylang is active
        if (!function_exists('pll_get_term_language') || !function_exists('pll_default_language')) {
            return;
        }

        // Get taxonomies that support auto-translate
        $taxonomies = get_option('plgt_auto_translate_taxonomies', ['category', 'post_tag']);

        foreach ($taxonomies as $taxonomy) {
            // Add to term edit form
            add_action("{$taxonomy}_edit_form_fields", [$this, 'render_taxonomy_translate_sync_metabox'], 20, 2);
        }
    }

    /**
     * Render translate sync metabox for taxonomy term
     */
    public function render_taxonomy_translate_sync_metabox($term, $taxonomy)
    {
        // Get current term language
        $current_lang = pll_get_term_language($term->term_id);
        if (!$current_lang) {
            return;
        }

        // Get default language
        $default_lang = pll_default_language();
        if (!$default_lang) {
            return;
        }

        // Only show metabox if current term is NOT default language
        if ($current_lang === $default_lang) {
            return;
        }

        // Check if main language term exists
        $main_lang_term_id = $this->get_main_language_term_id($term->term_id);
        if (!$main_lang_term_id) {
            return;
        }

        $main_lang_term = get_term($main_lang_term_id);
        if (!$main_lang_term || is_wp_error($main_lang_term)) {
            return;
        }

        $current_lang_name = PLGT_Language_Utils::get_language_name($current_lang);
        $default_lang_name = PLGT_Language_Utils::get_language_name($default_lang);

        PLGT_Template_Loader::load('translate-sync-taxonomy.php', [
            'term' => $term,
            'taxonomy' => $taxonomy,
            'current_lang' => $current_lang,
            'current_lang_name' => $current_lang_name,
            'default_lang' => $default_lang,
            'default_lang_name' => $default_lang_name,
            'main_lang_term' => $main_lang_term,
        ]);
    }

    /**
     * Get main language term ID from Polylang translations
     */
    private function get_main_language_term_id($term_id)
    {
        if (!function_exists('pll_get_term_translations') || !function_exists('pll_default_language')) {
            return false;
        }

        $default_lang = pll_default_language();
        if (!$default_lang) {
            return false;
        }

        $translations = pll_get_term_translations($term_id);
        if (!is_array($translations) || !isset($translations[$default_lang])) {
            return false;
        }

        return $translations[$default_lang];
    }
}
