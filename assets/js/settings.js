jQuery(document).ready(function ($) {
    // Function to update model information
    function updateModelInfo() {
        var selectedOption = $("#plgt-openai-model option:selected");
        var inputCost = selectedOption.data("input-cost");
        var outputCost = selectedOption.data("output-cost");
        var description = selectedOption.data("description");

        $("#plgt-model-description").text(description);
        $("#plgt-input-cost").text(inputCost.toFixed(4));
        $("#plgt-output-cost").text(outputCost.toFixed(4));
        $("#plgt-model-info").show();
    }

    // Update model info when page loads
    updateModelInfo();

    // Update model info when selection changes
    $("#plgt-openai-model").on("change", function () {
        updateModelInfo();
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
