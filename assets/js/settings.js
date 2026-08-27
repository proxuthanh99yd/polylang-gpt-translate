jQuery(document).ready(function ($) {
    function escapeHtml(value) {
        return String(value).replace(/[&<>'"]/g, function (char) {
            return {
                "&": "&amp;",
                "<": "&lt;",
                ">": "&gt;",
                "'": "&#039;",
                '"': "&quot;",
            }[char];
        });
    }

    function selectModel($card) {
        if (!$card.length || $card.hasClass("plgt-add-model-card")) {
            return;
        }

        var modelId = $card.data("model-id");
        $(".plgt-model-card").removeClass("is-selected");
        $card.addClass("is-selected");
        $("#plgt-openai-model").val(modelId);
    }

    function showModelMessage($target, message, type) {
        $target.removeClass("is-success is-error").addClass(type === "success" ? "is-success" : "is-error").text(message);
    }

    function testModel(modelId, $button, $messageTarget) {
        var originalText = $button.text();

        if (!modelId) {
            showModelMessage($messageTarget, "Model ID is required.", "error");
            return;
        }

        $button.prop("disabled", true).text("Testing...");
        showModelMessage($messageTarget, "Testing model...", "success");

        $.ajax({
            url: PLGT_Ajax.ajax_url,
            type: "POST",
            data: {
                action: "plgt_test_model",
                model: modelId,
                nonce: PLGT_Ajax.nonce,
            },
            success: function (response) {
                var message = response.data && response.data.message ? response.data.message : "Model test failed.";
                showModelMessage($messageTarget, message, response.success ? "success" : "error");
            },
            error: function () {
                showModelMessage($messageTarget, "Network error occurred.", "error");
            },
            complete: function () {
                $button.prop("disabled", false).text(originalText);
            },
        });
    }

    function openModelModal() {
        $("#plgt-model-modal").addClass("is-open").attr("aria-hidden", "false");
        $("#plgt-custom-model-id").val("").trigger("input").trigger("focus");
        $("#plgt-custom-model-message").text("");
    }

    function closeModelModal() {
        $("#plgt-model-modal").removeClass("is-open").attr("aria-hidden", "true");
    }

    function getModelCard(modelId) {
        return $(".plgt-model-card").filter(function () {
            return $(this).data("model-id") === modelId;
        });
    }

    function modelExists(modelId) {
        return getModelCard(modelId).length > 0;
    }

    function addCustomModel(modelId) {
        var escapedModelId = escapeHtml(modelId);
        var cardHtml =
            '<div class="plgt-model-card" role="button" tabindex="0" data-model-id="' + escapedModelId + '" data-model-name="' + escapedModelId + '" data-input-cost="0" data-output-cost="0" data-description="Custom model" data-custom-model="1">' +
            '<span class="dashicons dashicons-superhero-alt plgt-model-icon"></span>' +
            '<span class="plgt-model-card-body">' +
            '<span class="plgt-model-id">' + escapedModelId + '</span>' +
            '<span class="plgt-model-name">Custom model</span>' +
            '<span class="plgt-model-actions"><button type="button" class="button button-small plgt-test-model">Test</button> <button type="button" class="button-link-delete plgt-delete-model">Delete</button></span>' +
            '<span class="plgt-model-card-message" aria-live="polite"></span>' +
            '</span>' +
            '</div>';

        $("#plgt-add-model-open").before(cardHtml);
        $("#plgt-custom-model-inputs").append(
            '<input type="hidden" name="plgt_custom_models[]" value="' + escapedModelId + '" data-model-id="' + escapedModelId + '" />'
        );
        selectModel(getModelCard(modelId).last());
    }

    selectModel($(".plgt-model-card.is-selected").first());

    $(document).on("click", ".plgt-model-card:not(.plgt-add-model-card)", function () {
        selectModel($(this));
    });

    $(document).on("keydown", ".plgt-model-card:not(.plgt-add-model-card)", function (event) {
        if (event.key === "Enter" || event.key === " ") {
            event.preventDefault();
            selectModel($(this));
        }
    });

    $(document).on("click", ".plgt-test-model", function (event) {
        event.preventDefault();
        event.stopPropagation();

        var $card = $(this).closest(".plgt-model-card");
        testModel($card.data("model-id"), $(this), $card.find(".plgt-model-card-message"));
    });

    $(document).on("click", ".plgt-delete-model", function (event) {
        event.preventDefault();
        event.stopPropagation();

        var $card = $(this).closest(".plgt-model-card");
        var modelId = $card.data("model-id");

        $("#plgt-custom-model-inputs input").filter(function () {
            return $(this).data("model-id") === modelId;
        }).remove();
        $card.remove();

        if ($("#plgt-openai-model").val() === modelId) {
            selectModel($(".plgt-model-card:not(.plgt-add-model-card)").first());
        }
    });

    $("#plgt-add-model-open").on("click", function () {
        openModelModal();
    });

    $(document).on("click", "[data-plgt-model-close]", function () {
        closeModelModal();
    });

    $(document).on("keydown", function (event) {
        if (event.key === "Escape") {
            closeModelModal();
        }
    });

    $("#plgt-custom-model-id").on("input", function () {
        var modelId = $(this).val().trim();
        $("#plgt-add-custom-model, .plgt-modal-test-model").prop("disabled", modelId === "");
        $("#plgt-custom-model-message").text("");
    });

    $(".plgt-modal-test-model").on("click", function () {
        testModel($("#plgt-custom-model-id").val().trim(), $(this), $("#plgt-custom-model-message"));
    });

    $("#plgt-add-custom-model").on("click", function () {
        var modelId = $("#plgt-custom-model-id").val().trim();
        if (!modelId) {
            return;
        }

        if (modelExists(modelId)) {
            $("#plgt-custom-model-message").text("Model already exists.");
            return;
        }

        addCustomModel(modelId);
        closeModelModal();
    });

    $("#plgt-refresh-models").on("click", function () {
        var $button = $(this);
        var originalText = $button.text();

        $button.prop("disabled", true).text("Refreshing...");

        $.ajax({
            url: PLGT_Ajax.ajax_url,
            type: "POST",
            data: {
                action: "plgt_refresh_models",
                nonce: PLGT_Ajax.nonce,
            },
            success: function (response) {
                if (response.success) {
                    location.reload();
                    return;
                }

                alert(response.data.message || "Failed to refresh models");
                $button.prop("disabled", false).text(originalText);
            },
            error: function () {
                alert("Network error occurred");
                $button.prop("disabled", false).text(originalText);
            },
        });
    });

    // Check API key functionality
    $("#plgt-check-api-key").on("click", function (e) {
        e.preventDefault();

        var apiKey = $("#plgt-openai-api-key").val().trim();
        var $msg = $("#plgt-api-key-message");
        $msg.removeClass("notice-success notice-error")
            .text("Đang kiểm tra...")
            .show();

        $.ajax({
            url: PLGT_Ajax.ajax_url,
            type: "POST",
            data: {
                action: "plgt_check_openai_key",
                api_key: apiKey,
                nonce: PLGT_Ajax.nonce,
            },
            success: function (response) {
                if (response.success) {
                    $msg.removeClass("notice-error")
                        .addClass("notice notice-success")
                        .text(response.data.message)
                        .show();
                } else {
                    $msg.removeClass("notice-success")
                        .addClass("notice notice-error")
                        .text(response.data.message)
                        .show();
                }
            },
            error: function (xhr, status, error) {
                console.error("AJAX Error:", status, error);
                $msg.removeClass("notice-success")
                    .addClass("notice notice-error")
                    .text("Lỗi không xác định: " + error)
                    .show();
            },
        });
    });

    // Check quota functionality
    $("#plgt-check-quota").on("click", function (e) {
        e.preventDefault();

        var apiKey = $("#plgt-openai-api-key").val().trim();
        var $msg = $("#plgt-quota-message");
        var $quotaInfo = $("#plgt-quota-info");

        if (!apiKey) {
            $msg.removeClass("notice-success")
                .addClass("notice notice-error")
                .text("Vui lòng nhập API key trước")
                .show();
            return;
        }

        $msg.removeClass("notice-success notice-error")
            .text("Đang kiểm tra quota...")
            .show();
        $quotaInfo.hide();

        $.ajax({
            url: PLGT_Ajax.ajax_url,
            type: "POST",
            data: {
                action: "plgt_check_quota",
                api_key: apiKey,
                nonce: PLGT_Ajax.nonce,
            },
            success: function (response) {
                if (response.success) {
                    $msg.removeClass("notice-error")
                        .addClass("notice notice-success")
                        .text("Lấy thông tin quota thành công!")
                        .show();

                    displayQuotaInfo(response.data);
                } else {
                    $msg.removeClass("notice-success")
                        .addClass("notice notice-error")
                        .text(response.data.message)
                        .show();
                }
            },
            error: function (xhr, status, error) {
                console.error("AJAX Error:", status, error);
                $msg.removeClass("notice-success")
                    .addClass("notice notice-error")
                    .text("Lỗi không xác định khi kiểm tra quota: " + error)
                    .show();
            },
        });
    });

    // Refresh quota functionality
    $("#plgt-refresh-quota").on("click", function (e) {
        e.preventDefault();

        var apiKey = $("#plgt-openai-api-key").val().trim();
        var $msg = $("#plgt-quota-message");
        var $quotaInfo = $("#plgt-quota-info");

        if (!apiKey) {
            $msg.removeClass("notice-success")
                .addClass("notice notice-error")
                .text("Vui lòng nhập API key trước")
                .show();
            return;
        }

        $msg.removeClass("notice-success notice-error")
            .text("Đang refresh quota...")
            .show();
        $quotaInfo.hide();

        $.ajax({
            url: PLGT_Ajax.ajax_url,
            type: "POST",
            data: {
                action: "plgt_refresh_quota",
                api_key: apiKey,
                nonce: PLGT_Ajax.nonce,
            },
            success: function (response) {
                if (response.success) {
                    $msg.removeClass("notice-error")
                        .addClass("notice notice-success")
                        .text("Refresh quota thành công!")
                        .show();

                    displayQuotaInfo(response.data);
                } else {
                    $msg.removeClass("notice-success")
                        .addClass("notice notice-error")
                        .text(response.data.message)
                        .show();
                }
            },
            error: function (xhr, status, error) {
                console.error("AJAX Error:", status, error);
                $msg.removeClass("notice-success")
                    .addClass("notice notice-error")
                    .text("Lỗi không xác định khi refresh quota: " + error)
                    .show();
            },
        });
    });

    // Function to display quota information
    function displayQuotaInfo(data) {
        $("#plgt-total-usage").text(data.total_usage.toFixed(2));
        $("#plgt-billing-period").text(
            data.billing_period.start + " to " + data.billing_period.end
        );

        // Clear previous breakdown and add new one
        $("#plgt-usage-details").find(".daily-breakdown").remove();
        $("#plgt-usage-details").find(".credit-grants").remove();

        // Add daily breakdown if available
        if (
            data.daily_breakdown &&
            Object.keys(data.daily_breakdown).length > 0
        ) {
            var breakdownHtml =
                '<div class="daily-breakdown" style="margin-top: 10px;"><strong>Daily Breakdown:</strong><ul>';
            for (var date in data.daily_breakdown) {
                var daily = data.daily_breakdown[date];
                breakdownHtml +=
                    "<li>" + date + ": $" + daily.cost.toFixed(4) + "</li>";
            }
            breakdownHtml += "</ul></div>";
            $("#plgt-usage-details").append(breakdownHtml);
        }

        // Display credit grants if available
        if (
            data.credit_grants &&
            data.credit_grants.data &&
            data.credit_grants.data.length > 0
        ) {
            var creditHtml =
                '<div class="credit-grants" style="margin-top: 10px;"><strong>Credit Grants:</strong><ul>';
            data.credit_grants.data.forEach(function (grant) {
                var status = grant.status || "Unknown";
                var amount = grant.grant_amount || 0;
                var used = grant.used_amount || 0;
                var remaining = amount - used;
                var expiry = grant.expires_at
                    ? new Date(grant.expires_at).toLocaleDateString()
                    : "No expiry";

                creditHtml +=
                    "<li><strong>" +
                    status +
                    "</strong>: $" +
                    remaining.toFixed(2) +
                    " remaining of $" +
                    amount.toFixed(2) +
                    " (expires: " +
                    expiry +
                    ")</li>";
            });
            creditHtml += "</ul></div>";
            $("#plgt-usage-details").append(creditHtml);
        }

        // Display subscription details if available
        var subscriptionHtml = "";
        if (data.billing_data) {
            var billing = data.billing_data;
            subscriptionHtml +=
                "<p><strong>Plan:</strong> " + (billing.plan || "N/A") + "</p>";
            subscriptionHtml +=
                "<p><strong>Status:</strong> " +
                (billing.status || "N/A") +
                "</p>";
            if (billing.hard_limit_usd) {
                subscriptionHtml +=
                    "<p><strong>Hard Limit:</strong> $" +
                    billing.hard_limit_usd +
                    "</p>";
            }
            if (billing.soft_limit_usd) {
                subscriptionHtml +=
                    "<p><strong>Soft Limit:</strong> $" +
                    billing.soft_limit_usd +
                    "</p>";
            }
            if (billing.system_hard_limit_usd) {
                subscriptionHtml +=
                    "<p><strong>System Limit:</strong> $" +
                    billing.system_hard_limit_usd +
                    "</p>";
            }
        } else {
            subscriptionHtml = "<p>Không thể lấy thông tin subscription</p>";
        }
        $("#plgt-subscription-info").html(subscriptionHtml);

        $("#plgt-quota-info").show();
    }

    // Form submit handler - show spinner when submitting
    $("#plgt-api-key-form").on("submit", function (e) {
        // Show spinner and disable submit button
        $(this).find('button[type="submit"]').prop("disabled", true);
        $(this).find(".spinner").addClass("is-active");
    });
});
