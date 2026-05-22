<?php

/**
 * ACF Option Page Metabox JavaScript Handler
 * Handles JavaScript injection and AJAX interactions for the option page metabox
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!class_exists('PLGT_ACF_Option_Page_Metabox_JS')) {
    class PLGT_ACF_Option_Page_Metabox_JS
    {
        /**
         * Render JavaScript for metabox injection and AJAX handling
         */
        public function render_metabox_js($metabox_html)
        {
            ?>
            <script type="text/javascript">
            // Ensure ajaxurl is defined for AJAX requests
            if (typeof ajaxurl === 'undefined') {
                var ajaxurl = '<?php echo esc_js(admin_url('admin-ajax.php')); ?>';
            }
            
            jQuery(document).ready(function($) {
                // Check if metabox already exists to prevent duplicates
                if ($('#plgt_option_page_ml_box').length > 0) {
                    return;
                }
                
                // Wait for ACF options page to load
                setTimeout(function() {
                    // Double check to prevent duplicates
                    if ($('#plgt_option_page_ml_box').length > 0) {
                        return;
                    }
                    
                    var metaboxHtml = <?php echo json_encode($metabox_html); ?>;
                    
                    // Find the best container - prioritize #side-sortables (most specific)
                    var $postboxContainer = null;
                    
                    // Try #side-sortables first (most specific, inside postbox-container-1)
                    if ($('#side-sortables').length > 0) {
                        $postboxContainer = $('#side-sortables').first();
                    }
                    // Then try #postbox-container-1
                    else if ($('#postbox-container-1').length > 0) {
                        $postboxContainer = $('#postbox-container-1').first();
                    }
                    // Then try other ACF containers
                    else if ($('.acf-options-page-wrap, .wrap.acf-options-page').length > 0) {
                        $postboxContainer = $('.acf-options-page-wrap, .wrap.acf-options-page').first();
                    }
                    // Then try ACF postbox container
                    else if ($('.acf-postbox-container').length > 0) {
                        $postboxContainer = $('.acf-postbox-container').first();
                    }
                    
                    if ($postboxContainer && $postboxContainer.length > 0) {
                        // Insert metabox into sidebar (only once)
                        $postboxContainer.prepend(metaboxHtml);
                    } else {
                        // Try to find ACF form wrapper
                        var $acfForm = $('.acf-form, .acf-admin-wrap');
                        if ($acfForm.length > 0) {
                            // Create sidebar container
                            var sidebarHtml = '<div id="plgt-option-page-sidebar" style="float: right; width: 300px; margin-left: 20px;">' + metaboxHtml + '</div>';
                            $acfForm.before(sidebarHtml);
                        } else {
                            // Fallback: append to body
                            $('body').append('<div style="position:fixed;top:32px;right:20px;width:300px;z-index:9999;">' + metaboxHtml + '</div>');
                        }
                    }
                    
                    // Handle sync button clicks - use event delegation on document
                    $(document).off('click', '.plgt-sync-option-page').on('click', '.plgt-sync-option-page', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        
                        var $button = $(this);
                        var sourceOption = $button.data('source-option');
                        var targetOption = $button.data('target-option');
                        var sourceLang = $button.data('source-lang');
                        var targetLang = $button.data('target-lang');
                        var nonce = $('#plgt_option_page_nonce').val();
                        
                        if (!sourceOption || !targetOption || !nonce) {
                            alert('Missing required data for translation');
                            return false;
                        }
                        
                        // Store original HTML
                        var originalHtml = $button.html();
                        $button.prop('disabled', true).html('<span class="dashicons dashicons-controls-repeat spin"></span> <span class="screen-reader-text">Translating...</span>');
                        
                        // Ensure ajaxurl is defined
                        var ajaxUrl = typeof ajaxurl !== 'undefined' ? ajaxurl : '<?php echo admin_url('admin-ajax.php'); ?>';
                        
                        $.ajax({
                            url: ajaxUrl,
                            type: 'POST',
                            data: {
                                action: 'plgt_translate_option_page',
                                nonce: nonce,
                                source_option: sourceOption,
                                target_option: targetOption,
                                source_lang: sourceLang,
                                target_lang: targetLang
                            },
                            success: function(response) {
                                if (response.success) {
                                    alert(response.data.msg || 'Translation completed successfully');
                                    // Reload page to show updated content
                                    window.location.reload();
                                } else {
                                    alert(response.data.msg || 'Translation failed: ' + (response.data ? response.data : 'Unknown error'));
                                    $button.prop('disabled', false).html(originalHtml);
                                }
                            },
                            error: function(xhr, status, error) {
                                console.error('AJAX Error:', status, error, xhr.responseText);
                                alert('An error occurred during translation: ' + error);
                                $button.prop('disabled', false).html(originalHtml);
                            }
                        });
                        
                        return false;
                    });
                }, 500);
            });
            </script>
            <?php
        }
    }
}
