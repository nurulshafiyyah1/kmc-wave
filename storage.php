<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/email-settings/app/mailer.php';

function safeRedirectTarget($target) {
    if (!is_string($target) || trim($target) === '') {
        return '/index.php';
    }
    $target = trim($target);
    if (
        $target[0] !== '/' ||
        str_starts_with($target, '//') ||
        preg_match('/[\r\n]/', $target)
    ) {
        return '/index.php';
    }
    $parts = parse_url($target);
    if (
        $parts === false ||
        isset($parts['scheme']) ||
        isset($parts['host'])
    ) {
        return '/index.php';
    }
    return $target;
}

function normalizeUsername($username) {
    return trim((string) $username);
}
function normalizeEmail($email) {
    return trim($email);
}

function findUserByUsername($username) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT * FROM users WHERE BINARY username = ? LIMIT 1'
    );
    $stmt->execute([
        normalizeUsername($username)
    ]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function findUserByUsernameAnyCase($username) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT * FROM users WHERE username = ? LIMIT 1'
    );
    $stmt->execute([
        normalizeUsername($username)
    ]);
    $user = $stmt->fetch();
    return $user ?: null;
}
function findUserByEmail($email) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT * FROM users WHERE email = ? LIMIT 1'
    );
    $stmt->execute([
        normalizeEmail($email)
    ]);
    $user = $stmt->fetch();
    return $user ?: null;
}
function findUserByStaffId($staffId) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT * FROM users WHERE staff_id = ? LIMIT 1'
    );
    $stmt->execute([
        trim($staffId)
    ]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function usernameTaken($username) {
    return findUserByUsernameAnyCase($username) !== null;
}
function emailTaken($email) {
    return findUserByEmail($email) !== null;
}
function staffIdTaken($staffId) {
    return findUserByStaffId($staffId) !== null;
}
function verifyUserCredentialsByStaffId($staffId, $password) {
    $user = findUserByStaffId($staffId);
    if ($user === null) {
        return 'no_account';
    }
    if ($user['status'] !== 'active') {
        return 'inactive';
    }
    if (!password_verify($password, $user['password'])) {
        return 'wrong_password';
    }
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'UPDATE users SET last_login = NOW() WHERE id = ?'
    );
    $stmt->execute([
        $user['id']
    ]);
    return 'ok';
}
function getUserQuickAccess($staffId) {
    $user = findUserByStaffId($staffId);
    if ($user === null) {
        return null;
    }
    return $user['quick_access'] ?? null;
}
function createUserAccount($username, $fullName, $staffId, $email, $password, $role = 'staff', $quickAccess = null) {
    $pdo = getDB();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, full_name, staff_id, email, password, role, status, quick_access)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ok = $stmt->execute([
            normalizeUsername($username),
            trim($fullName),
            trim($staffId),
            normalizeEmail($email),
            password_hash($password, PASSWORD_DEFAULT),
            $role === 'admin' ? 'admin' : 'staff',
            'active',
            $quickAccess
        ]);
        if (!$ok) {
            $pdo->rollBack();
            return false;
        }
        $userId = (int) $pdo->lastInsertId();
        $stmt = $pdo->prepare(
            'INSERT INTO employees (user_id, staff_id, full_name, email, ic_number, status)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $ok = $stmt->execute([
            $userId,
            trim($staffId),
            trim($fullName),
            normalizeEmail($email),
            '',  
            'draft'
        ]);
        if (!$ok) {
            $pdo->rollBack();
            return false;
        }
        $pdo->commit();
        return $userId;
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('[storage] createUserAccount failed: ' . $e->getMessage());
        return false;
    }
}
function verifyUserCredentials($username, $password) {
    $user = findUserByUsername($username);
    if ($user === null) {
        return findUserByUsernameAnyCase($username) !== null
            ? 'wrong_case'
            : 'no_account';
    }
    if ($user['status'] !== 'active') {
        return 'inactive';
    }
    if (!password_verify($password, $user['password'])) {
        return 'wrong_password';
    }
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'UPDATE users SET last_login = NOW() WHERE id = ?'
    );
    $stmt->execute([
        $user['id']
    ]);
    return 'ok';
}
function verifyUserCredentialsByIdentifier($identifier, $password) {
    $identifier = trim((string) $identifier);
    if ($identifier === '') {
        return 'no_account';
    }
    $user = findUserByUsername($identifier);
    if ($user === null) {
        $user = findUserByEmail($identifier);
    }
    if ($user === null) {
        $user = findUserByStaffId($identifier);
    }
    if ($user === null) {
        return 'no_account';
    }
    if ($user['status'] !== 'active') {
        return 'inactive';
    }
    if (!password_verify($password, $user['password'])) {
        return 'wrong_password';
    }
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'UPDATE users SET last_login = NOW() WHERE id = ?'
    );
    $stmt->execute([
        $user['id']
    ]);
    return 'ok';
}

function establishLoginSession(array $user)
{
    destroyOtherSessionsForUser((int) $user['id']);
    session_regenerate_id(true);
    $_SESSION['logged_in'] = true;
    $_SESSION['username'] = $user['username'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['staff_id'] = $user['staff_id'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['last_activity'] = time();
    rememberCurrentSession((int) $user['id']);
    $action = 'login';
    if (!empty($user['is_quick_access'])) {
        $qa = strtolower(trim((string)($user['quick_access'] ?? '')));
        $action = $qa === 'attendance' ? 'login_quick_access_attendance' : ($qa === 'ems' ? 'login_quick_access_ems' : 'login_quick_access');
    }
    if (function_exists('logActivity')) { try { logActivity(getDB(), $action, ''); } catch (Throwable $e) {} }
}


define('ADMIN_ACCESS_ATTEMPT_KEY', 'admin-access-code');

function adminAccessCode()
{
    return trim((string) (getenv('ADMIN_ACCESS_CODE') ?: ''));
}
function adminAccessEnabled()
{
    return adminAccessCode() !== '';
}
function verifyAdminAccessCode($code)
{
    $configured = adminAccessCode();
    $given = is_string($code) ? trim($code) : '';
    if ($configured === '' || $given === '') {
        return false;
    }
    return hash_equals($configured, $given);
}

function findAdminAccount()
{
    $pdo = getDB();
    $pinned = trim((string) (getenv('ADMIN_ACCESS_USERNAME') ?: ''));
    if ($pinned !== '') {
        $stmt = $pdo->prepare(
            "SELECT * FROM users
              WHERE BINARY username = ?
                AND role = 'admin' AND status = 'active'
              LIMIT 1"
        );
        $stmt->execute([$pinned]);
        $user = $stmt->fetch();
        return $user ?: null;
    }
    $stmt = $pdo->prepare(
        "SELECT * FROM users
          WHERE role = 'admin' AND status = 'active'
          ORDER BY id
          LIMIT 1"
    );
    $stmt->execute();
    $user = $stmt->fetch();
    return $user ?: null;
}
function createPasswordReset($email) {
    $pdo = getDB();
    $user = findUserByEmail($email);
    if ($user === null) {
        return false;
    }
    ensurePasswordResetsTable($pdo);
    $email = normalizeEmail($email);
    $stmt = $pdo->prepare(
        'SELECT created_at FROM password_resets WHERE email = ? ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    if ($row && $row['created_at']) {
        $lastRequest = strtotime($row['created_at']) ?: 0;
        if ((time() - $lastRequest) < PASSWORD_RESET_COOLDOWN_SECONDS) {
            return false;
        }
    }
    $stmt = $pdo->prepare(
        'UPDATE password_resets SET used = 1 WHERE email = ? AND used = 0'
    );
    $stmt->execute([$email]);
    $token = bin2hex(random_bytes(32));
    $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));
    $stmt = $pdo->prepare(
        'INSERT INTO password_resets (user_id, email, token, expires_at) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([
        (int) $user['id'],
        $email,
        $token,
        $expiresAt
    ]);
    return $token;
}
function findValidPasswordReset($token) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT * FROM password_resets WHERE token = ? LIMIT 1'
    );
    $stmt->execute([$token]);
    $reset = $stmt->fetch();
    if ($reset === null) {
        return null;
    }
    if ((int) $reset['used'] !== 0) {
        return null;
    }
    if (strtotime($reset['expires_at']) < time()) {
        return null;
    }
    return $reset;
}
function consumePasswordReset($token) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'UPDATE password_resets SET used = 1 WHERE token = ?'
    );
    return $stmt->execute([$token]);
}
function resetUserPassword($userId, $newPassword) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'UPDATE users SET password = ? WHERE id = ?'
    );
    return $stmt->execute([
        password_hash($newPassword, PASSWORD_DEFAULT),
        (int) $userId
    ]);
}
function purgeExpiredPasswordResets() {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'DELETE FROM password_resets WHERE expires_at < NOW()'
    );
    return $stmt->execute([]);
}
function ensurePasswordResetsTable($pdo)
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS password_resets (
            id INT NOT NULL AUTO_INCREMENT,
            user_id INT NOT NULL,
            email VARCHAR(191) NOT NULL,
            token VARCHAR(128) NOT NULL,
            expires_at DATETIME NOT NULL,
            used TINYINT NOT NULL DEFAULT 0,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_token (token),
            KEY idx_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}
function sendPasswordResetEmail($user, $token)
{
    $to = normalizeEmail($user['email'] ?? '');
    $name = trim($user['full_name'] ?? '') ?: $user['username'] ?? 'Employee';
    $link = passwordResetLink($token);
    $subject = 'Reset your KMC Employee System password';
    $body = implode("\n", [
        "Dear {$name},",
        '',
        'We received a request to reset the password for your KMC Employee',
        'System account. Use the link below to choose a new one.',
        '',
        $link,
        '',
        'This link expires in 1 hour and can only be used once.',
        '',
        'If you did not request this, you can safely ignore this email:',
        'your password will not change.',
        '',
        'Thank you.',
        'Employee Management System',
        'Kedah Medical Centre (KMC)'
    ]);
    $html = emailBodyTemplate(
        'Reset Your Password',
        $body,
        $link,
        'Choose a New Password'
    );
    $queued = false;
    try {
        $queued = queueEmail($to, $subject, $body, $name);
    } catch (Throwable $e) {
        error_log('[reset] could not queue reset email: ' . $e->getMessage());
    }
    try {
        $sent = sendHtmlEmail($to, $subject, $html, 'KMC Employee System');
    } catch (Throwable $e) {
        $sent = false;
        error_log('[reset] transport error to=' . $to . ': ' . $e->getMessage());
    }
    if ($queued) {
        try {
            getDB()->prepare(
                "UPDATE email_notifications
                    SET status = ?, error_message = ?, sent_at = NOW()
                  WHERE recipient_email = ? AND subject = ?
                  ORDER BY id DESC LIMIT 1"
            )->execute([
                $sent ? 'sent' : 'failed',
                $sent ? null : 'mail() returned false',
                $to,
                $subject
            ]);
        } catch (Throwable $e) {
            error_log('[reset] could not update email_notifications: ' . $e->getMessage());
        }
    }
    if (!$sent) {
        error_log('[reset] FAILED to=' . $to);
    }
    return $sent;
}
function passwordResetLink($token)
{
    $base = getenv('APP_BASE_URL') ?: 'http://localhost';
    return rtrim($base, '/') . '/reset_password.php?token=' . urlencode($token);
}
function clearUserPasswordResets($userId)
{
    $pdo = getDB();
    return $pdo->prepare(
        'DELETE FROM password_resets WHERE user_id = ?'
    )->execute([(int) $userId]);
}
function sendPasswordChangedEmail($user)
{
    $to = normalizeEmail($user['email'] ?? '');
    $name = trim($user['full_name'] ?? '') ?: $user['username'] ?? 'Employee';
    $subject = 'Your KMC Employee System password has been reset';
    $body = implode("\n", [
        "Dear {$name},",
        '',
        'This is a confirmation that your password for the KMC Employee System',
        'has been successfully reset.',
        '',
        'You can now log in using your new password.',
        '',
        'If you did not make this change, please contact the administrator',
        'immediately as your account may be at risk.',
        '',
        'Thank you.',
        'Employee Management System',
        'Kedah Medical Centre (KMC)'
    ]);
    $html = emailBodyTemplate(
        'Password Reset Successfully',
        $body
    );
    $queued = false;
    try {
        $queued = queueEmail($to, $subject, $body, $name);
    } catch (Throwable $e) {
        error_log('[pwd-changed] could not queue email: ' . $e->getMessage());
    }
    try {
        $sent = sendHtmlEmail($to, $subject, $html, 'KMC Employee System');
    } catch (Throwable $e) {
        $sent = false;
        error_log('[pwd-changed] transport error to=' . $to . ': ' . $e->getMessage());
    }
    if ($queued) {
        try {
            getDB()->prepare(
                "UPDATE email_notifications
                    SET status = ?, error_message = ?, sent_at = NOW()
                  WHERE recipient_email = ? AND subject = ?
                  ORDER BY id DESC LIMIT 1"
            )->execute([
                $sent ? 'sent' : 'failed',
                $sent ? null : 'mail() returned false',
                $to,
                $subject
            ]);
        } catch (Throwable $e) {
            error_log('[pwd-changed] could not update email_notifications: ' . $e->getMessage());
        }
    }
    if (!$sent) {
        error_log('[pwd-changed] FAILED to=' . $to);
    }
    return $sent;
}
function findUserById($id) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT * FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([(int) $id]);
    $user = $stmt->fetch();
    return $user ?: null;
}
function updateUserQuickAccess($userId, $quickAccess) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'UPDATE users SET quick_access = ? WHERE id = ?'
    );
    return $stmt->execute([
        $quickAccess,
        (int) $userId
    ]);
}
function queueEmail($recipientEmail, $subject, $body, $recipientName = null) {
    $pdo = getDB();
    $stmt = $pdo->prepare(
        'INSERT INTO email_notifications (recipient_email, recipient_name, subject, body) VALUES (?, ?, ?, ?)'
    );
    return $stmt->execute([
        normalizeEmail($recipientEmail),
        $recipientName ? trim($recipientName) : null,
        trim($subject),
        $body
    ]);
}
function sendMail($to, $subject, $body, $fromName = null) {
    
    return sendHtmlEmail($to, $subject, nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')), $fromName);
}
function sendHtmlEmail($to, $subject, $htmlBody, $fromName = null) {
    try {
        $mail = kmc_configuredMailer();
        if ($fromName) {
            $mail->FromName = $fromName;
        }
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->isHTML(true);
        $mail->Body    = $htmlBody;
        $mail->AltBody = strip_tags($htmlBody);
        $mail->send();
        return true;
    } catch (Throwable $e) {
        error_log(sprintf('[mail] PHPMailer FAILED to=%s subject=%s error=%s', $to, $subject, $e->getMessage()));
        return false;
    }
}

function kmc_configuredMailer(): \PHPMailer\PHPMailer\PHPMailer {
    return configuredMailer();
}
function emailBodyTemplate($title, $message, $link = null, $linkText = null) {
    $html = '<html><body style="font-family: \'Segoe UI\', Arial, sans-serif; color: #22303F; max-width: 600px; margin: 0 auto; padding: 20px;">';
    $html .= '<div style="background: #2E4468; color: #fff; padding: 20px 28px; border-radius: 4px 4px 0 0;">';
    $html .= '<h1 style="margin: 0; font-size: 1.2rem; font-weight: 700; letter-spacing: 0.02em;">' . htmlspecialchars($title) . '</h1>';
    $html .= '</div>';
    $html .= '<div style="padding: 28px; background: #fff; border: 1px solid #D3DAE5; border-top: none; border-radius: 0 0 4px 4px;">';
    $html .= '<p style="font-size: 0.95rem; line-height: 1.7; color: #22303F;">' . nl2br(htmlspecialchars($message)) . '</p>';
    if ($link && $linkText) {
        $html .= '<p style="margin-top: 24px;"><a href="' . htmlspecialchars($link) . '" style="display: inline-block; padding: 10px 22px; background: #33629B; color: #fff; text-decoration: none; border-radius: 4px; font-weight: 600; font-size: 0.92rem;">' . htmlspecialchars($linkText) . '</a></p>';
    }
    $html .= '<p style="margin-top: 28px; font-size: 0.78rem; color: #5C6B7A; border-top: 1px solid #E5EAF1; padding-top: 14px;">This is an automated message from Kedah Medical Centre (KMC). Please do not reply to this email.</p>';
    $html .= '</div></body></html>';
    return $html;
}
function sendRegistrationWelcomeEmail($user, $fromName = 'KMC Employee System')
{
    $to = normalizeEmail($user['email'] ?? '');
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log('[register] welcome email skipped: invalid address ' . $to);
        return false;
    }
    $name = trim($user['full_name'] ?? '') ?: $user['username'] ?? 'Employee';
    $subject = 'Welcome to KMC Employee System, ' . $name;
    $body = registrationWelcomeMessage(
        $name,
        $user['username'] ?? '',
        $user['staff_id'] ?? '',
        $user['role'] ?? 'staff',
        $to
    );
    $html = emailBodyTemplate(
        'Welcome to KMC Employee System',
        $body,
        appLoginLink(),
        'Log In to My Account'
    );
    $queued = false;
    try {
        $queued = queueEmail($to, $subject, $body, $name);
    } catch (Throwable $e) {
        error_log('[register] welcome email queue failed: ' . $e->getMessage());
    }
    try {
        $sent = sendHtmlEmail($to, $subject, $html, $fromName);
    } catch (Throwable $e) {
        $sent = false;
        error_log('[register] welcome email transport error to=' . $to . ': ' . $e->getMessage());
    }
    if ($queued) {
        try {
            getDB()->prepare(
                "UPDATE email_notifications
                    SET status = ?, error_message = ?, sent_at = NOW()
                  WHERE recipient_email = ? AND subject = ?
                  ORDER BY id DESC LIMIT 1"
            )->execute([
                $sent ? 'sent' : 'failed',
                $sent ? null : 'mail() returned false',
                $to,
                $subject
            ]);
        } catch (Throwable $e) {
            error_log('[register] could not update email_notifications: ' . $e->getMessage());
        }
    }
    if (!$sent) {
        error_log(sprintf(
            '[register] welcome email FAILED to=%s (account still created, user id=%s)',
            $to,
            $user['id'] ?? '?'
        ));
    }
    return $sent;
}
function registrationWelcomeMessage($name, $username, $staffId, $role, $email)
{
    $roleLabel = ($role === 'admin') ? 'Administrator' : 'Staff';
    return implode("\n", [
        "Dear {$name},",
        '',
        'Welcome to the KMC Employee Management System. Your account has',
        'been created successfully and is ready to use.',
        '',
        'Your account details:',
        "Full Name   : {$name}",
        "Username    : {$username}",
        "Staff ID    : {$staffId}",
        "Email       : {$email}",
        "Role        : {$roleLabel}",
        '',
        'You can now sign in and start using the system.',
        '',
        'For your security, this confirmation was sent to the email address',
        'you provided during registration. If you did not create this account,',
        'please contact the KMC administrator immediately.',
        '',
        'Thank you.',
        'Employee Management System',
        'Kedah Medical Centre (KMC)'
    ]);
}
function appLoginLink()
{
    $base = getenv('APP_BASE_URL') ?: 'http://localhost';
    return rtrim($base, '/') . '/login.php';
}