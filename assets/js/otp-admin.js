/**
 * Shared OTP admin script for UPI gateways.
 *
 * Replaces the 4 near-identical per-gateway admin.js files (BharatPe, PhonePe,
 * HDFC SmartHubVyapar, Freecharge). Configuration is passed via the
 * `knit_pay_upi_otp_admin` object, localized by each gateway's Integration class.
 *
 * Expected config properties:
 *   - phoneInputId:   HTML id of the phone number input field
 *   - otpInputId:     HTML id of the OTP input field
 *   - sendOtpBtnId:   HTML id of the Send OTP button
 *   - submitOtpBtnId: HTML id of the Submit OTP button
 *   - phoneMaxLength: Maximum number of digits for phone number (10)
 *   - otpMaxLength:   Maximum number of digits for OTP (4, 5, or 6)
 *   - otpLength:      Required OTP length for validation (4, 5, or 6)
 *   - phoneAlertMsg:  Alert message for invalid phone number
 *   - otpAlertMsg:    Alert message for invalid OTP
 */
(function () {
    var config = window.knit_pay_upi_otp_admin;
    if (!config) {
        return;
    }

    // Function to sanitize and limit input to a specified number of digits
    function sanitizeNumber(event, maxLength) {
        var value = event.target.value;

        // Remove all non-digit characters
        value = value.replace(/[^0-9]/g, '');

        // Limit the length to the specified number of digits
        if (value.length > maxLength) {
            value = value.substring(0, maxLength);
        }

        // Set the sanitized and truncated value back to the input field
        event.target.value = value;
    }

    // Add event listeners to both input fields with their respective length limits
    var phoneInput = document.getElementById(config.phoneInputId);
    var otpInput = document.getElementById(config.otpInputId);

    if (phoneInput) {
        phoneInput.addEventListener('input', function (event) {
            sanitizeNumber(event, config.phoneMaxLength);
        });
    }

    if (otpInput) {
        otpInput.addEventListener('input', function (event) {
            sanitizeNumber(event, config.otpMaxLength);
        });
    }

    // Send Phone OTP
    var sendOtpBtn = document.getElementById(config.sendOtpBtnId);
    if (sendOtpBtn) {
        sendOtpBtn.addEventListener("click", function (event) {
            event.preventDefault();

            var phone = document.getElementById(config.phoneInputId).value.trim();

            if (phone.length !== 10) {
                alert(config.phoneAlertMsg);
                return;
            }

            document.getElementById("publish").click();
        });
    }

    // Submit OTP
    var submitOtpBtn = document.getElementById(config.submitOtpBtnId);
    if (submitOtpBtn) {
        submitOtpBtn.addEventListener("click", function (event) {
            event.preventDefault();

            var phone = document.getElementById(config.phoneInputId).value.trim();
            var otp = document.getElementById(config.otpInputId).value.trim();

            if (phone.length !== 10) {
                alert(config.phoneAlertMsg);
                return;
            }
            if (otp.length !== config.otpLength) {
                alert(config.otpAlertMsg);
                return;
            }

            document.getElementById("publish").click();
        });
    }
})();