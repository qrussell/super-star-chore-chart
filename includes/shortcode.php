<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * [chore_chart]: the login / password-reset screens, or the app container once
 * logged in. Styles live in assets/app.css (.sscc-auth-*), so dark mode applies.
 */
function sscc_render_shortcode() {
    ob_start();
    $user = sscc_get_auth_user();

    $notices = [
        'invite_joined'       => [ 'ok',  'You have joined the family chart.' ],
        'invite_invalid'      => [ 'err', 'That invite link is invalid, expired or already used. Ask a parent for a new one.' ],
        'invite_other_family' => [ 'err', 'You are already in a different family. Leave it first, then open the invite link again.' ],
    ];
    $notice_key = isset( $_GET['sscc_notice'] ) ? sanitize_key( $_GET['sscc_notice'] ) : '';
    $notice     = $notices[ $notice_key ] ?? null;
    $display    = $user ? ( sscc_is_guest_email( $user['email'] ) ? 'a guest account' : $user['email'] ) : '';
    ?>
    <div class="sscc-app-container">

        <input type="hidden" id="sscc_security_nonce" value="<?php echo esc_attr( wp_create_nonce( 'sscc_auth_nonce' ) ); ?>">
        <?php if ( $notice ): ?>
            <div class="sscc-notice sscc-notice-<?php echo esc_attr( $notice[0] ); ?>" role="status"><?php echo esc_html( $notice[1] ); ?></div>
        <?php endif; ?>

        <form id="ssc-reset-ui" class="sscc-auth-card" hidden>
            <h2>Set New Password</h2>
            <p class="sscc-auth-sub">Enter a new password for your account.</p>
            <div id="ssc-reset-msg" class="sscc-auth-msg" role="alert"></div>
            <label class="sscc-auth-field">New Password
                <input type="password" id="ssc-new-password" placeholder="Min 6 characters" autocomplete="new-password" minlength="6" required>
            </label>
            <button id="ssc-save-pw-btn" type="submit" class="sscc-btn sscc-btn-block">Save &amp; Log In</button>
        </form>

        <div id="ssc-standard-ui">
            <?php if ( ! $user ): ?>
                <form id="ssc-login-form" class="sscc-auth-card">
                    <h2>⭐ Chore Chart</h2>
                    <p class="sscc-auth-sub">Log in or create a free account with your email to access your family chart.</p>
                    <div id="ssc-auth-msg" class="sscc-auth-msg" role="alert"></div>
                    <label class="sscc-auth-field">Email Address
                        <input type="email" id="ssc-email" placeholder="you@email.com" autocomplete="email" required>
                    </label>
                    <label class="sscc-auth-field">Password
                        <input type="password" id="ssc-password" placeholder="Min 6 characters" autocomplete="current-password">
                    </label>
                    <div class="sscc-auth-actions">
                        <button id="ssc-login-btn" type="submit" class="sscc-btn">Log In</button>
                        <button id="ssc-register-btn" type="button" class="sscc-btn sscc-btn-outline">Create Account</button>
                    </div>
                    <button type="button" id="ssc-forgot-btn" class="sscc-auth-link">Forgot Password?</button>
                </form>
            <?php else: ?>
                <div class="sscc-userbar">
                    Logged in as <strong><?php echo esc_html( $display ); ?></strong>.
                    <a href="#" id="ssc-logout-btn">Sign Out</a>
                </div>
                <div id="sscc-app"></div>
            <?php endif; ?>
        </div>

        <script>
        (function() {
            var ajaxUrl = "<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>";
            var nonceEl = document.getElementById('sscc_security_nonce');
            var authNonce = nonceEl ? nonceEl.value : '';
            function $(id) { return document.getElementById(id); }
            function authBody(action, fields) {
                var parts = ['action=' + encodeURIComponent(action), 'security=' + encodeURIComponent(authNonce)];
                for (var k in fields) parts.push(k + '=' + encodeURIComponent(fields[k]));
                return parts.join('&');
            }
            function say(id, text, ok) {
                var m = $(id); if (!m) return;
                m.textContent = text;
                m.className = 'sscc-auth-msg' + (ok ? ' sscc-auth-msg-ok' : '');
            }
            function send(action, fields, msgId, onOk) {
                var xhr = new XMLHttpRequest();
                xhr.open('POST', ajaxUrl, true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
                xhr.onload = function() {
                    try {
                        var res = JSON.parse(xhr.responseText);
                        if (res.success) onOk(res); else say(msgId, res.data && res.data.message ? res.data.message : 'Something went wrong.');
                    } catch (e) { say(msgId, 'Server error.'); }
                };
                xhr.onerror = function() { say(msgId, 'No connection. Please try again.'); };
                xhr.send(authBody(action, fields));
            }
            // Cache-busting reload that keeps ?sscc_view=app for the installed app.
            function reloadClean(drop) {
                var u = new URL(window.location.href);
                (drop || []).forEach(function(k) { u.searchParams.delete(k); });
                u.searchParams.delete('sscc_notice');
                u.searchParams.set('nocache', Date.now());
                window.location.href = u.toString();
            }

            var resetToken = new URLSearchParams(window.location.search).get('reset');

            if (resetToken) {
                $('ssc-standard-ui').hidden = true;
                $('ssc-reset-ui').hidden = false;
                $('ssc-reset-ui').onsubmit = function(e) {
                    e.preventDefault();
                    var pass = $('ssc-new-password').value;
                    if (pass.length < 6) return say('ssc-reset-msg', 'Password must be at least 6 characters.');
                    send('sscc_save_new_password', { token: resetToken, password: pass }, 'ssc-reset-msg', function() { reloadClean(['reset']); });
                };
                return;
            }

            var form = $('ssc-login-form');
            if (form) {
                function postAuth(action) {
                    var email = $('ssc-email').value.trim(), pass = $('ssc-password').value;
                    if (!email || !pass) return say('ssc-auth-msg', 'Email and password required.');
                    send(action, { email: email, password: pass }, 'ssc-auth-msg', function() { reloadClean(); });
                }
                form.onsubmit = function(e) { e.preventDefault(); postAuth('sscc_user_login'); };
                $('ssc-register-btn').onclick = function() { postAuth('sscc_user_register'); };
                $('ssc-forgot-btn').onclick = function() {
                    var email = $('ssc-email').value.trim();
                    if (!email) { $('ssc-email').focus(); return say('ssc-auth-msg', 'Type your email address above, then tap "Forgot Password?" again.'); }
                    send('sscc_forgot_password', { email: email }, 'ssc-auth-msg', function() {
                        say('ssc-auth-msg', 'If that email has an account, a reset link is on its way. It works for 1 hour.', true);
                    });
                };
            }

            var logout = $('ssc-logout-btn');
            if (logout) logout.onclick = function(e) {
                e.preventDefault();
                send('sscc_user_logout', {}, 'ssc-auth-msg', function() { reloadClean(); });
            };
        })();
        </script>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'chore_chart', 'sscc_render_shortcode' );
