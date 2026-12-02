<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/storage.php';
$redirect = safeRedirectTarget($_GET['redirect'] ?? ($_POST['redirect'] ?? ''));
if (isLoggedIn()) {
    header('Location: ' . $redirect);
    exit;
}
$error = '';
$success = '';
$welcomeEmailSent = false;
$registeredEmail = '';
$username = '';
$fullName = '';
$staffId = '';
$email = '';
$adminCode = '';
$role = 'staff';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();
    $username = trim($_POST['username'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');
    $staffId = trim($_POST['staff_id'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';
    $adminCode = trim($_POST['admin_code'] ?? '');
    $adminRegistrationCode = trim((string) (getenv('ADMIN_REGISTRATION_CODE') ?: ''));
    $role = ($adminRegistrationCode !== '' && $adminCode !== ''
        && hash_equals($adminRegistrationCode, $adminCode)) ? 'admin' : 'staff';
    if ($username === '' || $fullName === '' || $staffId === '' || $email === '' || $password === '' || $confirmPassword === '') {
        $error = 'Please fill in all fields.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
        $error = 'Username must be 3-20 characters and can only contain letters, numbers, and underscores.';
    } elseif (!preg_match('/^[a-zA-Z0-9\s\'.-]{2,255}$/', $fullName)) {
        $error = 'Please enter a valid full name.';
    } elseif (!preg_match('/^[a-zA-Z0-9\/-]{1,50}$/', $staffId)) {
        $error = 'Staff ID can only contain letters, numbers, hyphens and slashes.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Passwords do not match.';
    } elseif (($weak = passwordProblems($password)) !== []) {
        $error = implode(' ', $weak);
    } elseif (usernameTaken($username)) {
        $error = 'That username is already taken. Please choose another, or log in instead.';
    } elseif (staffIdTaken($staffId)) {
        $error = 'That Staff ID is already registered. Please log in instead, or contact the administrator.';
    } elseif (emailTaken($email)) {
        $error = 'That email is already registered. Please log in instead.';
    } else {
        $userId = createUserAccount($username, $fullName, $staffId, $email, $password, $role);
        if ($userId === false) {
            $error = 'We could not create your account. Please try again.';
        } else {
            $newUser = findUserById($userId);
            $newUser = $newUser ?: [
                'id'         => $userId,
                'username'   => $username,
                'full_name'  => $fullName,
                'staff_id'   => $staffId,
                'email'      => $email,
                'role'       => $role
            ];
            try {
                $welcomeEmailSent = sendRegistrationWelcomeEmail($newUser);
            } catch (Throwable $e) {
                $welcomeEmailSent = false;
                error_log('[register] unexpected error sending welcome email: ' . $e->getMessage());
            }
            $success = 'Your account has been created successfully.';
            $registeredEmail = $email;
            $username = '';
            $fullName = '';
            $staffId = '';
            $email = '';
            $adminCode = '';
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
    <title>Register</title>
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
            background: #ffffff;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(30, 45, 72, 0.08);
            border: 1px solid var(--border);
            padding: 40px 36px;
            width: 100%;
            max-width: 380px;
        }
        .login-card h1 {
            font-size: 1.5rem;
            margin: 0 0 6px;
            text-align: center;
            color: var(--brand);
        }
        .login-card p.subtitle {
            margin: 0 0 28px;
            text-align: center;
            color: var(--muted);
            font-size: 0.9rem;
        }
        .login-field {
            margin-bottom: 18px;
        }
        .login-field label {
            display: block;
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text);
            margin-bottom: 6px;
        }
        .login-field input {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid var(--border);
            border-radius: 6px;
            font-size: 1rem;
            font-family: inherit;
            box-sizing: border-box;
            transition: border-color 0.2s;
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
            border: none;
            border-radius: 8px;
            padding: 13px 20px;
            font-size: 1rem;
            font-weight: 700;
            color: #fff;
            background: var(--brand);
            cursor: pointer;
            margin-top: 6px;
            transition: background 0.15s ease;
        }
        .login-submit:hover {
            background: var(--brand-deep);
        }
        .login-success {
            background: var(--ok-bg);
            color: var(--ok-hover);
            border: 1px solid var(--ok-border);
            padding: 16px;
            border-radius: 6px;
            font-size: 0.9rem;
            margin-bottom: 18px;
        }
        .login-success h2 {
            margin: 0 0 6px;
            font-size: 1.1rem;
        }
        .login-success p {
            margin: 0 0 8px;
            line-height: 1.5;
        }
        .login-success .login-warning {
            color: var(--warn);
            background: var(--warn-bg);
            border: 1px solid var(--warn-border);
            border-radius: 8px;
            padding: 10px 12px;
        }
        .login-error {
            background: var(--danger-bg);
            color: var(--danger);
            border: 1px solid var(--danger-border);
            padding: 10px 14px;
            border-radius: 6px;
            font-size: 0.85rem;
            margin-bottom: 18px;
        }
        .login-register-hint {
            text-align: center;
            margin-top: 18px;
            font-size: 0.88rem;
            color: var(--muted);
        }
        .login-register-hint a {
            color: var(--brand);
            font-weight: 700;
            text-decoration: none;
        }
        .login-register-hint a:hover {
            text-decoration: underline;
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
    <script>
    </script>
</head>
<body>
    <?php include 'header.php'; ?>
    <div class="login-wrap">
        <div class="login-card">
            <h1><?php echo $success ? 'Registration Complete' : 'Create Account'; ?></h1>
            <p class="subtitle">Register to access Attendance &amp; EMS</p>
            <?php if ($success): ?>
                <div class="login-success">
                    <h2><?php echo htmlspecialchars($success); ?></h2>
                    <?php if ($welcomeEmailSent): ?>
                        <p>A confirmation email has been sent to <strong><?php echo htmlspecialchars($registeredEmail); ?></strong>. Please check your inbox (and spam folder) to confirm your address.</p>
                    <?php else: ?>
                        <p>Your account was created, but we could not send the confirmation email to <strong><?php echo htmlspecialchars($registeredEmail); ?></strong> just now.</p>
                        <p class="login-warning">The failure has been logged. You can still log in now, and you can use "Forgot password" later to receive an email at this address.</p>
                    <?php endif; ?>
                </div>
                <a href="login.php?redirect=<?php echo urlencode($redirect); ?>" class="login-submit" style="display: block; text-align: center; text-decoration: none;">Continue to Log In</a>
            <?php else: ?>
            <?php if ($error): ?>
                <div class="login-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <form method="POST" action="register.php">
                <?= csrfField() ?>
                <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($redirect); ?>">
                <div class="login-field">
                    <label for="full_name">Full Name</label>
                    <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($fullName); ?>" required autofocus autocomplete="name">
                </div>
                <div class="login-field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" value="<?php echo htmlspecialchars($username); ?>" required autocomplete="username">
                    <span class="field-hint">3-20 characters: letters, numbers, underscores only.</span>
                </div>
                <div class="login-field">
                    <label for="staff_id">Staff ID</label>
                    <input type="text" id="staff_id" name="staff_id" value="<?php echo htmlspecialchars($staffId); ?>" required autocomplete="off">
                    <span class="field-hint">Your assigned KMC staff ID.</span>
                </div>
                <div class="login-field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required autocomplete="email">
                </div>
                <div class="login-field">
                    <label for="password">Password</label>
                    <div class="password-wrapper">
                        <input type="password" id="password" name="password" required autocomplete="new-password">
                        <button type="button" class="password-toggle" id="regPasswordToggle" aria-label="Show password">
                            <svg id="regEyeIcon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        </button>
                    </div>
                    <span class="field-hint">At least 6 characters including a letter and a number. Maximum 72.</span>
                </div>
                <div class="login-field">
                    <label for="confirm_password">Confirm Password</label>
                    <div class="password-wrapper">
                        <input type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password">
                        <button type="button" class="password-toggle" id="regConfirmToggle" aria-label="Show password">
                            <svg id="regConfirmEye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        </button>
                    </div>
                    <span class="field-hint">Password must match</span>
                </div>
                <div class="login-field">
                    <label for="admin_code">Admin Registration Code</label>
                    <div class="password-wrapper">
                        <input type="password" id="admin_code" name="admin_code" value="<?= htmlspecialchars($adminCode); ?>" autocomplete="off">
                        <button type="button" class="password-toggle" id="regAdminToggle" aria-label="Show password">
                            <svg id="regAdminEye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="login-submit">Create Account</button>
            </form>
            <p class="login-register-hint">
                Already have an account?
                <a href="login.php?redirect=<?php echo urlencode($redirect); ?>">Log in here</a>
            </p>
        </div>
            <?php endif; ?>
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
                    btn.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
                });
            }
            setupToggle('regPasswordToggle', 'password', 'regEyeIcon');
            setupToggle('regConfirmToggle', 'confirm_password', 'regConfirmEye');
            setupToggle('regAdminToggle', 'admin_code', 'regAdminEye');
        })();
    </script>
</body>
</html>


