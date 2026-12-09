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
        'google_signed_in'    => [ 'ok',  'You are signed in with Google.' ],
        'google_no_account'   => [ 'err', 'No Chore Chart account uses that Google email yet. Create an account with the same email and a password first, then you can use Google next time.' ],
        'google_kid_account'  => [ 'err', 'Google sign-in is for parents. Please log in with your email and password.' ],
        'google_unverified'   => [ 'err', 'Google did not confirm that email address, so it can\'t be used to sign in.' ],
        'google_cancelled'    => [ 'err', 'Google sign-in was cancelled.' ],
        'google_throttled'    => [ 'err', 'Too many attempts. Please wait 15 minutes and try again.' ],
        'google_off'          => [ 'err', 'Google sign-in is turned off on this site.' ],
        'google_failed'       => [ 'err', 'Google sign-in didn\'t work. Please try again, or log in with your email and password.' ],
    ];
    $notice_key = isset( $_GET['sscc_notice'] ) ? sanitize_key( $_GET['sscc_notice'] ) : '';
    $notice     = $notices[ $notice_key ] ?? null;
    // Page to come back to after Google sign-in (keeps ?sscc_view=app for the installed app).
    // sscc_google_start() only accepts it when it points at this site.
    $here       = set_url_scheme( 'http://' . wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) . wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) );
    $return_url = remove_query_arg( [ 'sscc_notice', 'nocache', 'reset', 'magic' ], $here );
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
                    <?php if ( sscc_google_enabled() ): ?>
                        <div class="sscc-auth-divider"><span>Parents</span></div>
                        <a class="sscc-btn sscc-btn-outline sscc-btn-block sscc-btn-google" target="_top" href="<?php echo esc_url( sscc_google_start_url( $return_url ) ); ?>">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 48 48"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
                            Sign in with Google
                        </a>
                    <?php endif; ?>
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
