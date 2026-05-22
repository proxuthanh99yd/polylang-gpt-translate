jQuery(document).ready(function ($) {
    // ============================================
    // Translation Loading Modal - Prevent browser close
    // ============================================
    var plgtIsTranslating = false;
    var plgtModalCreated = false;

    // Create modal HTML dynamically
    function createTranslationModal() {
        if (plgtModalCreated) return;
        plgtModalCreated = true;

        // Check if modal already exists
        if ($("#plgt-translation-modal").length > 0) {
            return;
        }

        var translatingText =
            typeof plgt_ajax !== "undefined" && plgt_ajax.translating_text
                ? plgt_ajax.translating_text
                : "Translating with GPT...";

        var modalHTML =
            '<div id="plgt-translation-modal" style="display:none;">' +
            '<div class="plgt-modal-backdrop"></div>' +
            '<div class="plgt-modal-wrapper">' +
            '<div class="plgt-modal-content">' +
            '<div class="plgt-modal-icon">' +
            '<span class="dashicons dashicons-translation"></span>' +
            "</div>" +
            '<h3 class="plgt-modal-title">' +
            translatingText +
            "</h3>" +
            '<p class="plgt-modal-message">Please do not close this window until the process is complete.</p>' +
            '<div class="plgt-modal-progress">' +
            '<div class="plgt-progress-bar"><div class="plgt-progress-bar-fill"></div></div>' +
            "</div>" +
            '<div class="plgt-modal-warning">' +
            "<strong>&#9888;&#65039; Important Warning</strong>" +
            "If you close the browser or switch tabs, the translation process will be interrupted and may not complete!" +
            "</div>" +
            "</div>" +
            "</div>" +
            "</div>";

        $("body").append(modalHTML);
        console.log("PLGT: Translation modal created");
    }

    // Show modal and prevent browser close
    function showTranslationModal() {
        console.log("PLGT: Showing translation modal");
        plgtIsTranslating = true;

        // Create modal if not exists
        createTranslationModal();

        // Show modal
        $("#plgt-translation-modal").addClass("show");
        $("#plgt-translation-modal").css("visibility", "visible");

        // Add beforeunload event to warn user
        $(window).on("beforeunload.plgtTranslate", function (e) {
            e.preventDefault();
            return "Translation is in progress. If you close the tab/browser, the translation will be interrupted!";
        });
    }

    // Hide modal and remove warning
    function hideTranslationModal() {
        console.log("PLGT: Hiding translation modal");
        plgtIsTranslating = false;

        $("#plgt-translation-modal").removeClass("show");
        $("#plgt-translation-modal").css("visibility", "hidden");

        // Remove beforeunload event
        $(window).off("beforeunload.plgtTranslate");
    }

    // Debug function - call in console to test
    window.plgtTestModal = function () {
        createTranslationModal();
        showTranslationModal();
        setTimeout(function () {
            hideTranslationModal();
        }, 3000);
    };

    // Reset button state
    function resetButtonState($button, $btnText, $btnSpinner) {
        $button.prop("disabled", false);
        $btnText.show();
        $btnSpinner.hide();
    }

    // ============================================
    // Translation form functionality
    // ============================================
    $("#plgt-translate-form").on("submit", function (e) {
        e.preventDefault();
        var text = $("#plgt-text").val();
        var target = $("#plgt-target").val();
        var nonce = PLGT_Ajax.nonce;
        $("#plgt-result").html("Translating...");
        $.post(
            PLGT_Ajax.ajax_url,
            {
                action: "plgt_translate",
                text: text,
                target: target,
                nonce: nonce,
            },
            function (res) {
                if (res.success) {
                    $("#plgt-result").html(
                        "<strong>Result:</strong> " + res.data.translated
                    );
                } else {
                    $("#plgt-result").html(
                        '<span style="color:red;">Translation failed!</span>'
                    );
                }
            }
        );
    });

    // Taxonomy translation dropdown functionality
    $(document).on("change", ".plgt-translation-select", function () {
        var $select = $(this);
        var $status = $select.siblings(".plgt-translation-status");
        var selectedOption = $select.find("option:selected");
        var termId = $select.data("term-id");
        var targetLang = selectedOption.data("lang");
        var isTranslated = selectedOption.data("translated");

        // Reset status
        $status.hide();

        // If no option selected or already translated, do nothing
        if (!targetLang || isTranslated === "true") {
            return;
        }

        // Show loading status
        $status
            .html(
                '<span style="color: #0073aa;">🔄 ' +
                    plgt_ajax.translating_text +
                    "</span>"
            )
            .show();
        $select.prop("disabled", true);

        // Show modal and prevent browser close
        showTranslationModal();

        // Make AJAX request
        $.post(
            plgt_ajax.ajax_url,
            {
                action: "plgt_translate_taxonomy",
                term_id: termId,
                target_lang: targetLang,
                nonce: plgt_ajax.nonce,
            },
            function (response) {
                // Hide modal first
                hideTranslationModal();

                if (response.success) {
                    // Update the option to show it's translated
                    selectedOption.attr("data-translated", "true");
                    selectedOption.val(response.data.edit_link);
                    selectedOption.text(
                        selectedOption
                            .text()
                            .replace("(Translate with GPT)", "(Translated)")
                    );

                    // Show success message
                    $status
                        .html(
                            '<span style="color: #46b450;">✅ ' +
                                response.data.msg +
                                "</span>"
                        )
                        .show();

                    // Redirect to edit page after 2 seconds
                    setTimeout(function () {
                        window.location.href = response.data.edit_link;
                    }, 2000);
                } else {
                    // Show error message
                    $status
                        .html(
                            '<span style="color: #dc3232;">❌ ' +
                                response.data.msg +
                                "</span>"
                        )
                        .show();
                    $select.prop("disabled", false);
                }
            }
        ).fail(function () {
            // Hide modal on error
            hideTranslationModal();

            // Show error message for network issues
            $status
                .html(
                    '<span style="color: #dc3232;">❌ ' +
                        plgt_ajax.network_error +
                        "</span>"
                )
                .show();
            $select.prop("disabled", false);
        });
    });

    // Show/hide API key toggle
    $("#plgt-openai-api-key").after(
        '<button type="button" id="toggle-api-key" class="button button-secondary" style="margin-left: 10px;">' +
            '<span class="dashicons dashicons-visibility"></span> Show</button>'
    );

    $("#toggle-api-key").on("click", function () {
        var $input = $("#plgt-openai-api-key");
        var $icon = $(this).find(".dashicons");
        var $text = $(this)
            .contents()
            .filter(function () {
                return this.nodeType === 3;
            });

        if ($input.attr("type") === "password") {
            $input.attr("type", "text");
            $icon
                .removeClass("dashicons-visibility")
                .addClass("dashicons-hidden");
            $text[0].textContent = " Hide";
        } else {
            $input.attr("type", "password");
            $icon
                .removeClass("dashicons-hidden")
                .addClass("dashicons-visibility");
            $text[0].textContent = " Show";
        }
    });

    // Translate Sync functionality
    $(document).on("click", "#plgt-translate-sync-btn", function (e) {
        e.preventDefault();

        var $button = $(this);
        var $btnText = $button.find(".plgt-btn-text");
        var $btnSpinner = $button.find(".plgt-btn-spinner");
        var $message = $("#plgt-translate-sync-message");

        var postId = $button.data("post-id");
        var mainPostId = $button.data("main-post-id");
        var fromLang = $button.data("from-lang");
        var toLang = $button.data("to-lang");

        // Disable button and show loading
        $button.prop("disabled", true);
        $btnText.hide();
        $btnSpinner.show();
        $message.hide();

        // Show modal and prevent browser close
        showTranslationModal();

        // Make AJAX request
        $.post(
            plgt_ajax.ajax_url,
            {
                action: "plgt_translate_sync",
                post_id: postId,
                main_post_id: mainPostId,
                from_lang: fromLang,
                to_lang: toLang,
                nonce: plgt_ajax.translate_sync_nonce,
            },
            function (response) {
                // Hide modal first
                hideTranslationModal();

                if (response.success) {
                    // Show success message
                    $message
                        .html(
                            '<div class="notice notice-success is-dismissible"><p>' +
                                response.data.msg +
                                "</p></div>"
                        )
                        .show();

                    // Reload page after 1 second to show updated content
                    setTimeout(function () {
                        if (response.data.edit_url) {
                            window.location.href = response.data.edit_url;
                        } else {
                            window.location.reload();
                        }
                    }, 1000);
                } else {
                    // Show error message
                    $message
                        .html(
                            '<div class="notice notice-error is-dismissible"><p>' +
                                response.data.msg +
                                "</p></div>"
                        )
                        .show();

                    // Re-enable button
                    resetButtonState($button, $btnText, $btnSpinner);
                }
            }
        ).fail(function () {
            // Hide modal on error
            hideTranslationModal();

            // Show network error
            $message
                .html(
                    '<div class="notice notice-error is-dismissible"><p>' +
                        plgt_ajax.network_error +
                        "</p></div>"
                )
                .show();

            // Re-enable button
            resetButtonState($button, $btnText, $btnSpinner);
        });
    });

    // Translate Sync Taxonomy functionality
    $(document).on("click", "#plgt-translate-sync-taxonomy-btn", function (e) {
        e.preventDefault();

        var $button = $(this);
        var $btnText = $button.find(".plgt-btn-text");
        var $btnSpinner = $button.find(".plgt-btn-spinner");
        var $message = $("#plgt-translate-sync-taxonomy-message");

        var termId = $button.data("term-id");
        var mainTermId = $button.data("main-term-id");
        var fromLang = $button.data("from-lang");
        var toLang = $button.data("to-lang");

        // Disable button and show loading
        $button.prop("disabled", true);
        $btnText.hide();
        $btnSpinner.show();
        $message.hide();

        // Show modal and prevent browser close
        showTranslationModal();

        // Make AJAX request
        $.post(
            plgt_ajax.ajax_url,
            {
                action: "plgt_translate_sync_taxonomy",
                term_id: termId,
                main_term_id: mainTermId,
                from_lang: fromLang,
                to_lang: toLang,
                nonce: plgt_ajax.translate_sync_nonce,
            },
            function (response) {
                // Hide modal first
                hideTranslationModal();

                if (response.success) {
                    // Show success message
                    $message
                        .html(
                            '<div class="notice notice-success is-dismissible"><p>' +
                                response.data.msg +
                                "</p></div>"
                        )
                        .show();

                    // Reload page after 1 second to show updated content
                    setTimeout(function () {
                        if (response.data.edit_url) {
                            window.location.href = response.data.edit_url;
                        } else {
                            window.location.reload();
                        }
                    }, 1000);
                } else {
                    // Show error message
                    $message
                        .html(
                            '<div class="notice notice-error is-dismissible"><p>' +
                                response.data.msg +
                                "</p></div>"
                        )
                        .show();

                    // Re-enable button
                    resetButtonState($button, $btnText, $btnSpinner);
                }
            }
        ).fail(function () {
            // Hide modal on error
            hideTranslationModal();

            // Show network error
            $message
                .html(
                    '<div class="notice notice-error is-dismissible"><p>' +
                        plgt_ajax.network_error +
                        "</p></div>"
                )
                .show();

            // Re-enable button
            resetButtonState($button, $btnText, $btnSpinner);
        });
    });

    // ============================================
    // Polylang "+" Button & Translation Handler
    // ============================================

    // Flag to track if we're in a Polylang translation workflow
    var plltIsTranslating = false;

    $(document).ready(function ($) {
        // ============================================
        // Add plgt_translate=1 parameter to Polylang translation links
        // This ensures the modal shows on the translation page
        // Skip on taxonomy pages (edit-tags.php) since no auto-translate there
        // ============================================
        function addGPTTranslateParamToLinks() {
            var currentPath = window.location.pathname;

            // Skip on taxonomy pages
            var isTaxonomyPage =
                currentPath.indexOf("edit-tags.php") !== -1 ||
                currentPath.indexOf("term.php") !== -1;

            if (isTaxonomyPage) {
                return; // Don't modify links on taxonomy pages
            }

            $(
                'a[href*="post-new.php"][href*="from_post"][href*="new_lang"]'
            ).each(function () {
                var href = $(this).attr("href");
                var url = new URL(href, window.location.origin);

                // Only add if not already present
                if (!url.searchParams.get("plgt_translate")) {
                    url.searchParams.set("plgt_translate", "1");
                    $(this).attr("href", url.toString());
                    console.log(
                        "PLGT: Added plgt_translate=1 to Polylang translation link"
                    );
                }
            });
        }

        // Run on page load
        addGPTTranslateParamToLinks();

        // Also run after any AJAX completions (in case links are added dynamically)
        $(document).ajaxComplete(function () {
            addGPTTranslateParamToLinks();
        });

        // 0. Intercept Polylang "+" icon add translation links
        // These links go directly to post-new.php?from_post=xxx&new_lang=xxx
        // Only on post/page admin screens, NOT on taxonomy pages
        $(document).on(
            "click",
            'a[href*="post-new.php"][href*="from_post"][href*="new_lang"], a.pll_icon_add, a[title*="Add a translation"]',
            function (e) {
                var href = $(this).attr("href");
                var currentPath = window.location.pathname;

                // Check if we're on a taxonomy page (edit-tags.php)
                // If so, skip the modal - this is not an auto-translate workflow
                var isTaxonomyPage =
                    currentPath.indexOf("edit-tags.php") !== -1 ||
                    currentPath.indexOf("term.php") !== -1;

                if (isTaxonomyPage) {
                    // On taxonomy pages, just let the normal Polylang behavior happen
                    console.log(
                        "PLGT: Polylang + button on taxonomy page, skipping modal"
                    );
                    return; // Don't intercept
                }

                // Check if this is a Polylang translation link
                if (
                    href &&
                    (href.indexOf("from_post") !== -1 ||
                        href.indexOf("new_lang") !== -1)
                ) {
                    // Show modal immediately
                    plltIsTranslating = true;
                    showTranslationModal();

                    console.log(
                        "PLGT: Intercepted Polylang + button click, showing modal"
                    );

                    // Add unloading flag to trigger beforeunload warning
                    $(window).trigger("plltTranslationStart");

                    // Allow the navigation to proceed after a brief delay
                    // The browser will show the beforeunload dialog
                    var $link = $(this);

                    // Prevent immediate navigation, show warning first
                    e.preventDefault();
                    e.stopPropagation();

                    // Show confirmation dialog
                    var proceed = confirm(
                        "You are creating a new translation.\n\n" +
                            "The translation will start on a new page.\n" +
                            "Please do not close the browser until completed.\n\n" +
                            "Click OK to continue, or Cancel to cancel."
                    );

                    if (proceed) {
                        // User CONFIRMED - navigate to translation page
                        // Reset flags to prevent beforeunload warning
                        plltIsTranslating = false;
                        plgtIsTranslating = false;

                        // Reset cursor
                        $("body").css("cursor", "");

                        console.log("PLGT: Proceeding to translation page...");

                        // Navigate using setTimeout to allow flags to reset first
                        setTimeout(function () {
                            // Remove any remaining beforeunload handlers
                            $(window).off("beforeunload.plltTranslate");
                            $(window).off("beforeunload.plgtTranslate");

                            // Navigate
                            window.location.href = href;
                        }, 100);
                    } else {
                        // User cancelled - hide modal
                        $("body").css("cursor", "");
                        hideTranslationModal();
                        plltIsTranslating = false;
                    }
                }
            }
        );

        // 1. Intercept Polylang metabox "Add new translation" button
        $(document).on(
            "click",
            '.post-php [name="submit[pll_duplicate]"], .post-php [name="submit[add_new_lang]"]',
            function (e) {
                var $btn = $(this);
                var langChoice = $(
                    'input[name="post_lang_choice"]:checked'
                ).val();

                if (langChoice) {
                    // User is about to create a translation
                    plltIsTranslating = true;
                    showTranslationModal();

                    // Disable the button temporarily to prevent double clicks
                    $btn.prop("disabled", true).data(
                        "original-text",
                        $btn.val()
                    );

                    // Add warning message to button
                    $btn.after(
                        '<span class="pllt-translating-badge" style="display:none;color:#dc3232;font-size:11px;">(Translating...)</span>'
                    );
                    $(".pllt-translating-badge").fadeIn();
                }
            }
        );

        // 2. Intercept Post form submission for Polylang
        $(document).on("submit", "#post", function (e) {
            var $form = $(this);
            var pllPostLang = $('input[name="post_lang_choice"]:checked').val();
            var pllDuplicate =
                $('input[name="_pll_duplicate_post"]:checked').length > 0;

            // Check if this is a translation creation
            if (pllPostLang && pllDuplicate) {
                plltIsTranslating = true;
                showTranslationModal();
            }
        });

        // 3. Intercept AJAX requests for Polylang
        $(document).ajaxSend(function (event, xhr, settings) {
            if (!plgtIsTranslating && !plltIsTranslating) return;

            var data = settings.data || "";

            // Check for Polylang-related AJAX calls
            var isPolylangRequest =
                data.indexOf("pll_ajax") !== -1 ||
                data.indexOf("pll_sync") !== -1 ||
                data.indexOf("pll_duplicate") !== -1 ||
                (settings.url && settings.url.indexOf("pll") !== -1);

            // Also check for post save during translation
            var isPostSave =
                data.indexOf("action=editpost") !== -1 ||
                data.indexOf("action=post") !== -1;

            if (
                (isPolylangRequest || isPostSave) &&
                (plgtIsTranslating || plltIsTranslating)
            ) {
                showTranslationModal();
            }
        });

        // 4. Listen for AJAX completion
        $(document).ajaxComplete(function (event, xhr, settings) {
            if (!plgtIsTranslating && !plltIsTranslating) return;

            // Check if request was successful
            if (xhr.status === 200) {
                var data = xhr.responseText || "";

                // If this is a redirect or success response during translation
                if (
                    data.indexOf("success") !== -1 ||
                    data.indexOf("post_id") !== -1
                ) {
                    // Delay to allow page navigation
                    setTimeout(function () {
                        hideTranslationModal();
                        plltIsTranslating = false;
                    }, 1000);
                }
            }
        });

        // 5. Handle page unload during translation
        $(window).on("beforeunload.plltTranslate", function (e) {
            if (plgtIsTranslating || plltIsTranslating) {
                var message =
                    "Translation is in progress.\n\n" +
                    "If you close the tab/browser now:\n" +
                    "- The translation may not complete\n" +
                    "- Data may be lost or incomplete\n\n" +
                    "Are you sure you want to continue?";

                e.preventDefault();
                e.returnValue = message;
                return message;
            }
        });

        // 6. Reset flags when page actually unloads
        $(window).on("pagehide unload", function () {
            // Page is unloading, clean up
            // The warning above will show first if needed
        });

        // Listen for translation start event
        $(window).on("plltTranslationStart", function () {
            // Ensure beforeunload warning is active
            $(window).on("beforeunload.plltTranslate", function (e) {
                if (plgtIsTranslating || plltIsTranslating) {
                    var message =
                        "Translation is in progress.\n\n" +
                        "If you close the tab/browser now:\n" +
                        "- The translation may not complete\n" +
                        "- Data may be lost or incomplete\n\n" +
                        "Are you sure you want to continue?";

                    e.preventDefault();
                    e.returnValue = message;
                    return message;
                }
            });
        });

        // 7. Check for WPML/Polylang AJAX response handler
        if (typeof icl_ajx_resp !== "undefined") {
            var originalicl_ajx_resp = icl_ajx_resp;
            icl_ajx_resp = function (resp) {
                hideTranslationModal();
                plltIsTranslating = false;
                return originalicl_ajx_resp.apply(this, arguments);
            };
        }

        // 8. Override Polylang JS functions if they exist
        if (typeof pll_save_post === "function") {
            window.pll_save_post = (function (original) {
                return function (postId, post, translations) {
                    showTranslationModal();
                    try {
                        var result = original.apply(this, arguments);
                        hideTranslationModal();
                        plltIsTranslating = false;
                        return result;
                    } catch (e) {
                        hideTranslationModal();
                        throw e;
                    }
                };
            })(pll_save_post);
        }
    });

    // ============================================
    // Helper function to detect Polylang translation state
    // ============================================
    window.plltCheckTranslationState = function () {
        return {
            isTranslating: plgtIsTranslating || plltIsTranslating,
            showModal: showTranslationModal,
            hideModal: hideTranslationModal,
        };
    };

    // Debug: Log when modal functions are loaded
    console.log("PLGT: Translation modal handlers loaded successfully");
    console.log("PLGT: Use window.plltCheckTranslationState() to check status");
    console.log("PLGT: Use window.plgtTestModal() to test modal display");

    // ============================================
    // Check if this is a Polylang translation page
    // Only show modal if plgt_translate=1 is present
    // This ensures taxonomy pages don't trigger the modal
    // ============================================
    (function checkPolylangTranslationPage() {
        var urlParams = new URLSearchParams(window.location.search);
        var fromPost = urlParams.get("from_post");
        var newLang = urlParams.get("new_lang");
        var isGPTTranslation = urlParams.get("plgt_translate") === "1";

        // Only proceed if:
        // 1. We have from_post and new_lang params
        // 2. We're on post-new.php or post.php
        // 3. AND plgt_translate=1 is present (meaning we came from a managed workflow)
        if (
            fromPost &&
            newLang &&
            (window.location.pathname.indexOf("post-new.php") !== -1 ||
                window.location.pathname.indexOf("post.php") !== -1) &&
            isGPTTranslation
        ) {
            // GPT translation mode - show modal
            console.log("PLGT: Detected GPT translation page, showing modal");
            // Set flag so beforeunload will trigger if user tries to close tab
            plgtIsTranslating = true;
            showTranslationModal();
        }
        // Note: If plgt_translate=1 is NOT present, this means the user
        // either came from a taxonomy page or used manual Polylang workflow
        // In that case, we do NOTHING - let Polylang handle it normally
    })();
});
