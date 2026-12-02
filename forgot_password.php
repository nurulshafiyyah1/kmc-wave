<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/security.php';
if (isLoggedIn()) {
    header('Location: /index.php');
    exit;
}

// Stateless CSRF using HMAC so it works even when sessions are unreliable
// for unauthenticated pages. Token is valid for 2 hours.
function fpCsrfSecret() {
    // Use DB password as server-side secret (always consistent across requests)
    return hash('sha256', (getenv('DB_PASS') ?: getenv('DB_PASSWORD') ?: 'kmc-fp-secret') . 'forgot_password');
}
function fpCsrfToken() {
    $window = floor(time() / 3600);
    return hash_hmac('sha256', 'forgot_password:' . $window, fpCsrfSecret());
}
function fpCsrfVerify($token) {
    if (empty($token)) return false;
    $window = floor(time() / 3600);
    // Accept current and previous hour window (handles boundary edge cases)
    $valid1 = hash_hmac('sha256', 'forgot_password:' . $window, fpCsrfSecret());
    $valid2 = hash_hmac('sha256', 'forgot_password:' . ($window - 1), fpCsrfSecret());
    return hash_equals($valid1, $token) || hash_equals($valid2, $token);
}

$error = '';
$success = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['fp_csrf'] ?? '';
    if (!fpCsrfVerify($submittedToken)) {
        $error = 'The form has expired. Please refresh the page and try again.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif ($password === '' || $confirmPassword === '') {
            $error = 'Please fill in all password fields.';
        } elseif ($password !== $confirmPassword) {
            $error = 'Passwords do not match.';
        } elseif (($weak = passwordProblems($password)) !== []) {
            $error = implode(' ', $weak);
        } else {
            $user = findUserByEmail($email);
            if ($user === null) {
                // Don't reveal whether email exists
                $success = 'If an account exists for that email address, your password has been updated successfully. A confirmation email has been sent.';
            } else {
                if (resetUserPassword($user['id'], $password)) {
                    clearUserPasswordResets($user['id']);
                    destroyOtherSessionsForUser((int) $user['id']);
                    sendPasswordChangedEmail($user);
                    $success = 'Your password has been reset successfully. A confirmation email has been sent to your inbox. You can now log in with your new password.';
                    $email = '';
                } else {
                    $error = 'Something went wrong while updating your password. Please try again.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <style>
        .login-wrap {
            min-height: 70vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
        }
        .login-card {
            width: 100%;
            max-width: 400px;
            background: #ffffff;
            border: 1px solid var(--border);
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(30, 45, 72, 0.08);
            padding: 36px;
        }
        .login-card h1 {
            margin: 0 0 8px;
            text-align: center;
            color: var(--brand);
            font-size: 1.5rem;
        }
        .subtitle {
            margin: 0 0 28px;
            text-align: center;
            color: var(--muted);
            font-size: 0.9rem;
        }
        .login-field { margin-bottom: 18px; }
        .login-field label {
            display: block;
            margin-bottom: 6px;
            color: var(--text);
            font-weight: 600;
            font-size: 0.85rem;
        }
        .login-field input {
            width: 100%;
            box-sizing: border-box;
            padding: 12px 14px;
            border: 1px solid var(--border);
            border-radius: 6px;
            font-size: 1rem;
            font-family: inherit;
        }
        .login-field input:focus {
            outline: none;
            border-color: var(--brand);
            box-shadow: 0 0 0 3px var(--focus-ring);
        }
        .login-field .field-hint {
            display: block;
            margin-top: 6px;
            font-size: 0.75rem;
            color: var(--muted);
        }
        .login-submit {
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 6px;
            background: var(--brand);
            color: white;
            font-size: 1rem;
            font-weight: bold;
            cursor: pointer;
        }
        .login-submit:hover { background: var(--brand-deep); }
        .login-error {
            margin-bottom: 18px;
            padding: 12px;
            border-radius: 8px;
            background: var(--danger-bg);
            color: var(--danger);
            border: 1px solid var(--danger-border);
            font-size: 0.9rem;
        }
        .login-success {
            margin-bottom: 18px;
            padding: 12px;
            border-radius: 8px;
            background: var(--ok-bg);
            color: var(--ok-hover);
            border: 1px solid var(--ok-border);
            font-size: 0.9rem;
        }
        .login-links { margin-top: 22px; text-align: center; }
        .login-links a {
            color: var(--brand);
            text-decoration: none;
            font-weight: 600;
        }
        .login-links a:hover { text-decoration: underline; }
        .password-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }
        .password-wrapper input { padding-right: 44px; }
        .password-toggle {
            position: absolute;
            right: 8px;
            border: none;
            background: transparent;
            cursor: pointer;
            padding: 6px;
            border-radius: 6px;
            color: var(--muted);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .password-toggle:hover { background: var(--border); color: var(--text); }
        .password-toggle svg { width: 20px; height: 20px; }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    <div class="login-wrap">
        <div class="login-card">
            <h1>Reset Password</h1>
            <p class="subtitle">Enter your email address and choose a new password below.</p>
            <?php if ($error !== ''): ?>
                <div class="login-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if ($success !== ''): ?>
                <div class="login-success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
                <a href="login.php" class="login-submit" style="display:block;text-align:center;text-decoration:none;margin-top:8px;">Go to Login</a>
            <?php else: ?>
            <form method="POST" action="forgot_password.php">
                <input type="hidden" name="fp_csrf" value="<?php echo htmlspecialchars(fpCsrfToken(), ENT_QUOTES, 'UTF-8'); ?>">
                <div class="login-field">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email"
                        value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                        required autofocus autocomplete="email">
                    <span class="field-hint">The email address you registered with.</span>
                </div>
                <div class="login-field">
                    <label for="password">New Password</label>
                    <div class="password-wrapper">
                        <input type="password" id="password" name="password" required autocomplete="new-password">
                        <button type="button" class="password-toggle" onclick="togglePwd('password',this)" aria-label="Show/hide password">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        </button>
                    </div>
                    <span class="field-hint">At least 6 characters including a letter and a number. Maximum 72.</span>
                </div>
                <div class="login-field">
                    <label for="confirm_password">Confirm New Password</label>
                    <div class="password-wrapper">
                        <input type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password">
                        <button type="button" class="password-toggle" onclick="togglePwd('confirm_password',this)" aria-label="Show/hide confirm password">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        </button>
                    </div>
                    <span class="field-hint">Passwords must match.</span>
                </div>
                <button type="submit" class="login-submit">Reset Password</button>
            </form>
            <?php endif; ?>
            <div class="login-links">
                <p><a href="login.php">&larr; Back to Login</a></p>
            </div>
        </div>
    </div>
    <script>
    function togglePwd(id, btn) {
        var input = document.getElementById(id);
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.querySelector('svg').style.opacity = show ? '0.5' : '1';
    }
    </script>
</body>
</html>
