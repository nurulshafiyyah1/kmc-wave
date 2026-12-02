<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/storage.php';
if (isLoggedIn()) {
    header('Location: /index.php');
    exit;
}
$error = '';
$success = '';
$token = trim($_POST['token'] ?? ($_GET['token'] ?? ''));
$reset = null;
if ($token !== '') {
    $reset = findValidPasswordReset($token);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token !== '') {
    requireCsrf();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token !== '' && $reset === null) {
    $error = 'This reset link is no longer valid. It may have expired or already been used. Please request a new one.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $token !== '' && $reset !== null) {
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    if ($password === '' || $confirmPassword === '') {
        $error = 'Please fill in all password fields.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } elseif (($weak = passwordProblems($password)) !== []) {
        $error = implode(' ', $weak);
    } else {
        if (resetUserPassword($reset['user_id'], $password)) {
            clearUserPasswordResets($reset['user_id']);
            destroyOtherSessionsForUser((int) $reset['user_id']);
            $success = 'Your password has been changed. You can now log in with your new password.';
            $token = '';
            $reset = null;
        } else {
            $error = 'Something went wrong while updating your password. Please try again.';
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
    <title>Set New Password</title>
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
            font-size: 1.5rem;
            margin: 0 0 8px;
            text-align: center;
            color: var(--brand);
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
        .field-hint {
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
        .login-error, .login-success {
            margin-bottom: 18px;
            padding: 12px;
            border-radius: 8px;
            font-size: 0.9rem;
            line-height: 1.5;
        }
        .login-error {
            background: var(--danger-bg);
            color: var(--danger);
            border: 1px solid var(--danger-border);
        }
        .login-success {
            background: var(--ok-bg);
            color: var(--ok-hover);
            border: 1px solid var(--ok-border);
        }
        .login-links {
            margin-top: 22px;
            text-align: center;
        }
        .login-links a {
            color: var(--brand);
            text-decoration: none;
            font-weight: 600;
        }
        .login-links a:hover { text-decoration: underline; }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    <div class="login-wrap">
        <div class="login-card">
            <?php if ($success !== ''): ?>
                <h1>Password Changed</h1>
                <div class="login-success"><?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?></div>
                <a href="login.php" class="login-submit" style="display: block; text-align: center; text-decoration: none;">Go to Login</a>
            <?php elseif ($reset === null): ?>
                <h1>Link Not Valid</h1>
                <p class="subtitle">This password reset link is missing, expired, or has already been used.</p>
                <?php if ($error !== ''): ?>
                    <div class="login-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <a href="forgot_password.php" class="login-submit" style="display: block; text-align: center; text-decoration: none;">Request a New Link</a>
            <?php else: ?>
                <h1>Set New Password</h1>
                <p class="subtitle">Choose a new password for your account.</p>
                <?php if ($error !== ''): ?>
                    <div class="login-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
                <?php endif; ?>
                <form method="POST" action="reset_password.php">
                <?= csrfField() ?>
                    <input type="hidden" name="token" value="<?php echo htmlspecialchars($token, ENT_QUOTES, 'UTF-8'); ?>">
                    <div class="login-field">
                        <label for="password">New Password</label>
                        <input type="password" id="password" name="password" required autocomplete="new-password">
                        <span class="field-hint">At least 6 characters including a letter and a number. Maximum 72.</span>
                    </div>
                    <div class="login-field">
                        <label for="confirm_password">Confirm New Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password">
                        <span class="field-hint">Password must match</span>
                    </div>
                    <button type="submit" class="login-submit">Change Password</button>
                </form>
            <?php endif; ?>
            <div class="login-links">
                <p><a href="login.php">&larr; Back to Login</a></p>
            </div>
        </div>
    </div>
</body>
</html>