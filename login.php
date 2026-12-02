<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/storage.php';
$redirect = safeRedirectTarget(
    $_GET['redirect'] ?? ($_POST['redirect'] ?? '')
);
if (isLoggedIn()) {
    header('Location: ' . $redirect);
    exit;
}
$error = '';
$registered = isset($_GET['registered']);
$timedOut = isset($_GET['timeout']);
$forgot = isset($_GET['forgot']);

$username = trim($_POST['username'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username === '' || $password === '') {
        $error = 'Please enter your username and password.';
    } else {
        $lockout = loginLockoutStatus($username);
        if ($lockout['locked']) {
            $error = 'Too many failed sign-in attempts. Please try again in about '
                . $lockout['minutes'] . ' minute' . ($lockout['minutes'] === 1 ? '' : 's') . '.';
            recordLoginAttempt($username, false);
        } else {
            $result = verifyUserCredentialsByIdentifier($username, $password);
            if ($result === 'no_account') {
                $error = "No account found with that username, email, or Staff ID. Please register first.";
                recordLoginAttempt($username, false);
            } elseif ($result === 'inactive') {
                $error = 'Your account is inactive. Please contact the administrator.';
                recordLoginAttempt($username, false);
            } elseif ($result === 'wrong_password') {
                $error = 'Incorrect password. Please try again.';
                recordLoginAttempt($username, false);
            } else {
                $user = findUserByUsername($username);
                if ($user === null) {
                    $user = findUserByEmail($username);
                }
                if ($user === null) {
                    $user = findUserByStaffId($username);
                }
                establishLoginSession($user);
                recordLoginAttempt($username, true);
                clearLoginFailures($username);
                // Admins go to admin panel by default, but still honour a valid redirect
                // (e.g. when they clicked through to attendance.php first).
                $adminDefault = $redirect === '/index.php' ? '/admin.php' : $redirect;
                header('Location: ' . $adminDefault);
                exit;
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
    <title>Employee Login</title>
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
        }
        .subtitle {
            margin: 0 0 28px;
            text-align: center;
            color: var(--muted);
        }
        .login-field {
            margin-bottom: 18px;
        }
        .login-field label {
            display: block;
            margin-bottom: 6px;
            color: var(--text);
            font-weight: 600;
        }
        .login-field input {
            width: 100%;
            box-sizing: border-box;
            padding: 12px 14px;
            border: 1px solid var(--border);
            border-radius: 6px;
            font-size: 1rem;
        }
        .login-field input:focus {
            outline: none;
            border-color: var(--brand);
            box-shadow: 0 0 0 3px var(--focus-ring);
        }
        .field-hint {
            display: block;
            margin-top: 6px;
            font-size: 0.78rem;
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
        .login-submit:hover {
            background: var(--brand-deep);
        }
        .login-error {
            margin-bottom: 18px;
            padding: 12px;
            border-radius: 8px;
            background: var(--danger-bg);
            color: var(--danger);
            border: 1px solid var(--danger-border);
        }
        .login-success {
            margin-bottom: 18px;
            padding: 12px;
            border-radius: 8px;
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
        .password-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }
        .password-wrapper input {
            padding-right: 44px;
        }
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
        .password-toggle:hover {
            background: var(--border);
            color: var(--text);
        }
        .password-toggle svg {
            width: 20px;
            height: 20px;
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    <div class="login-wrap">
        <div class="login-card">
            <!-- Standard Login Header -->
            <div id="standardHeader">
                <h1>Employee Login</h1>
                <p class="subtitle">
                    Sign in to access Attendance and EMS
                </p>
            </div>

             <?php if ($registered): ?>
                 <div class="login-success">
                     Account created successfully. You can now log in.
                 </div>
             <?php endif; ?>
             <?php if ($forgot): ?>
                 <div class="login-success">
                     Your password has been changed. Please log in with your new password.
                 </div>
             <?php endif; ?>
            <?php if ($timedOut): ?>
                <div class="login-error">
                    You need to sign in to continue. Please log in again.
                </div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div class="login-error">
                    <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>
            <form method="POST" action="login.php">
                <?= csrfField() ?>
                <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="login-field">
                    <label for="username">Username, Email, or Staff ID</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        value="<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>"
                        required
                        autofocus
                        autocomplete="username"
                        spellcheck="false"
                        autocapitalize="none"
                    >
                    <small class="field-hint">Enter your username, email address, or Staff ID.</small>
                </div>
                <div class="login-field">
                    <label for="password">Password</label>
                    <div class="password-wrapper">
                        <input
                            type="password"
                            id="password"
                            name="password"
                            required
                            autocomplete="current-password"
                        >
                        <button type="button" class="password-toggle" id="loginPasswordToggle" aria-label="Show password">
                            <svg id="loginEyeIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="login-submit">
                    Sign In
                </button>
            </form>

            <p style="text-align: center; margin: 18px 0;">
                <a href="forgot_password.php<?php echo $redirect !== '/index.php' ? '?redirect=' . urlencode($redirect) : ''; ?>" style="color: var(--text); font-weight: 600; text-decoration: none;">
                    Forgot your password?
                </a>
            </p>
            <div class="login-links">
                 <p>
                     Don't have an account?
                     <a href="register.php?redirect=<?php echo urlencode($redirect); ?>">
                         Register here
                     </a>
                 </p>
             </div>
        </div>
    </div>
    <script>
        (function () {
            var eyePath = '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"></path><circle cx="12" cy="12" r="3"></circle>';
            var slashPath = '<path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"></path><circle cx="12" cy="12" r="3"></circle><line x1="2" y1="2" x2="22" y2="22"></line>';
            function setupToggle(btnId, inputId, iconId) {
                var btn = document.getElementById(btnId);
                var input = document.getElementById(inputId);
                var icon = document.getElementById(iconId);
                if (!btn || !input || !icon) return;
                btn.addEventListener('click', function () {
                    var isPassword = input.type === 'password';
                    input.type = isPassword ? 'text' : 'password';
                    icon.innerHTML = isPassword ? slashPath : eyePath;
                    btn.setAttribute('aria-label', isPassword ? 'Hide value' : 'Show value');
                });
            }
            setupToggle('loginPasswordToggle', 'password', 'loginEyeIcon');
        })();
    </script>
</body>
</html>

