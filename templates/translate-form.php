<?php
// Get languages dynamically from Polylang
$languages = [];
if (function_exists('pll_languages_list')) {
    // Get language objects to access both slug and name
    $language_objects = pll_languages_list(['fields' => '']);
    if (is_array($language_objects)) {
        foreach ($language_objects as $lang_obj) {
            if (is_object($lang_obj) && isset($lang_obj->slug) && isset($lang_obj->name)) {
                $languages[] = [
                    'slug' => $lang_obj->slug,
                    'name' => $lang_obj->name
                ];
            }
        }
    }
} else {
    // Fallback to hardcoded languages if Polylang is not available
    $languages = [
        ['slug' => 'en', 'name' => 'English'],
        ['slug' => 'ja', 'name' => 'Japanese'],
        ['slug' => 'vi', 'name' => 'Vietnamese']
    ];
}
?>
<div class="wrap">
    <h1><?php _e('Auto Translate with ChatGPT', 'polylang-gpt-translate'); ?></h1>
    <form id="plgt-translate-form">
        <label for="plgt-text"><?php _e('Source text', 'polylang-gpt-translate'); ?></label>
        <input type="text" id="plgt-text" name="text" value="" class="regular-text" required>
        <br>
        <label><?php _e('Select language to translate', 'polylang-gpt-translate'); ?></label>
        <select id="plgt-target" name="target">
            <?php foreach ($languages as $lang): ?>
                <option value="<?php echo esc_attr($lang['slug']); ?>"><?php echo esc_html($lang['name']); ?></option>
            <?php endforeach; ?>
        </select>
        <br><br>
        <button type="submit" class="button button-primary"><?php _e('Translate', 'polylang-gpt-translate'); ?></button>
    </form>
    <div id="plgt-result"></div>
</div>