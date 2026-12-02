<?php
require_once __DIR__ . '/db.php';
define('LOGIN_MAX_FAILURES', 5);
define('LOGIN_LOCK_MINUTES', 15);
define('LOGIN_MAX_FAILURES_PER_IP', 20);
define('LOGIN_WINDOW_MINUTES', 15);
define('PASSWORD_RESET_COOLDOWN_SECONDS', 60);
define('PASSWORD_MAX_LENGTH', 72);

function loginAttemptKey($username)
{
    return mb_strtolower(trim((string) $username));
}
function clientIp()
{
    if (!empty($_SERVER['REMOTE_ADDR'])) {
        return $_SERVER['REMOTE_ADDR'];
    }
    return '0.0.0.0';
}
function isRequestSecure()
{
    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}
function ensureSecurityTables($pdo)
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS login_attempts (
            id BIGINT NOT NULL AUTO_INCREMENT,
            username VARCHAR(191) NOT NULL,
            ip VARCHAR(45) NOT NULL,
            success TINYINT NOT NULL DEFAULT 0,
            attempted_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_username_time (username, attempted_at),
            KEY idx_ip_time (ip, attempted_at),
            KEY idx_time (attempted_at)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
}
function recordLoginAttempt($username, $success)
{
    try {
        $pdo = getDB();
        ensureSecurityTables($pdo);
        $stmt = $pdo->prepare(
            'INSERT INTO login_attempts (username, ip, success) VALUES (?, ?, ?)'
        );
        $stmt->execute([
            mb_substr(loginAttemptKey($username), 0, 191),
            clientIp(),
            $success ? 1 : 0
        ]);
    } catch (Throwable $e) {
        error_log('[security] could not record login attempt: ' . $e->getMessage());
    }
}
function clearLoginFailures($username)
{
    try {
        $pdo = getDB();
        ensureSecurityTables($pdo);
        $stmt = $pdo->prepare(
            'DELETE FROM login_attempts WHERE username = ? AND success = 0'
        );
        $stmt->execute([mb_substr(loginAttemptKey($username), 0, 191)]);
    } catch (Throwable $e) {
        error_log('[security] could not clear login failures: ' . $e->getMessage());
    }
}
function loginLockoutStatus($username)
{
    $status = ['locked' => false, 'minutes' => 0, 'reason' => ''];
    $username = mb_substr(loginAttemptKey($username), 0, 191);
    $ip = clientIp();
    try {
        $pdo = getDB();
        ensureSecurityTables($pdo);
        $since = date('Y-m-d H:i:s', time() - (LOGIN_WINDOW_MINUTES * 60));
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS failures, MAX(attempted_at) AS last_attempt
             FROM login_attempts
             WHERE username = ? AND success = 0 AND attempted_at >= ?'
        );
        $stmt->execute([$username, $since]);
        $row = $stmt->fetch();
        if ((int) ($row['failures'] ?? 0) >= LOGIN_MAX_FAILURES) {
            $last = strtotime($row['last_attempt'] ?? 'now') ?: time();
            $unlocksAt = $last + (LOGIN_LOCK_MINUTES * 60);
            if ($unlocksAt > time()) {
                $status['locked'] = true;
                $status['minutes'] = (int) ceil(($unlocksAt - time()) / 60);
                $status['reason'] = 'account';
                return $status;
            }
        }
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) AS failures, MAX(attempted_at) AS last_attempt
             FROM login_attempts
             WHERE ip = ? AND success = 0 AND attempted_at >= ?'
        );
        $stmt->execute([$ip, $since]);
        $row = $stmt->fetch();
        if ((int) ($row['failures'] ?? 0) >= LOGIN_MAX_FAILURES_PER_IP) {
            $last = strtotime($row['last_attempt'] ?? 'now') ?: time();
            $unlocksAt = $last + (LOGIN_LOCK_MINUTES * 60);
            if ($unlocksAt > time()) {
                $status['locked'] = true;
                $status['minutes'] = (int) ceil(($unlocksAt - time()) / 60);
                $status['reason'] = 'network';
                return $status;
            }
        }
    } catch (Throwable $e) {
        error_log('[security] lockout check failed: ' . $e->getMessage());
    }
    return $status;
}
function purgeOldLoginAttempts()
{
    try {
        $pdo = getDB();
        ensureSecurityTables($pdo);
        $stmt = $pdo->prepare(
            'DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 30 DAY)'
        );
        return $stmt->execute([]);
    } catch (Throwable $e) {
        error_log('[security] could not purge login attempts: ' . $e->getMessage());
        return false;
    }
}
function destroyOtherSessionsForUser($userId)
{
    try {
        $pdo = getDB();
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS user_sessions (
                session_id VARCHAR(128) NOT NULL,
                user_id INT NOT NULL,
                last_seen TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (session_id),
                KEY idx_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $stmt = $pdo->prepare('DELETE FROM user_sessions WHERE user_id = ? AND session_id <> ?');
        $stmt->execute([(int) $userId, session_id()]);
    } catch (Throwable $e) {
        error_log('[security] could not clear other sessions: ' . $e->getMessage());
    }
}
function rememberCurrentSession($userId)
{
    try {
        $pdo = getDB();
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS user_sessions (
                session_id VARCHAR(128) NOT NULL,
                user_id INT NOT NULL,
                last_seen TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (session_id),
                KEY idx_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $stmt = $pdo->prepare(
            'INSERT INTO user_sessions (session_id, user_id) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE last_seen = CURRENT_TIMESTAMP'
        );
        $stmt->execute([session_id(), (int) $userId]);
    } catch (Throwable $e) {
        error_log('[security] could not record session: ' . $e->getMessage());
    }
}
function passwordProblems($password)
{
    $problems = [];
    if (!is_string($password)) {
        return ['Please enter a password.'];
    }
    $length = strlen($password);
    if ($length < 6) {
        $problems[] = 'Password must be at least 6 characters long.';
    }
    if ($length > PASSWORD_MAX_LENGTH) {
        $problems[] = 'Password must be ' . PASSWORD_MAX_LENGTH . ' characters or fewer.';
    }
    if (!preg_match('/[A-Za-z]/', $password)) {
        $problems[] = 'Password must contain at least one letter.';
    }
    if (!preg_match('/\d/', $password)) {
        $problems[] = 'Password must contain at least one number.';
    }
    $weak = [
        'password', 'passw0rd', '123456', '1234567', '12345678', '123456789', '1234567890',
        'qwertyui', 'qwerty123', 'letmein1', 'iloveyou', 'welcome1',
        'admin123', 'administrator', 'kmc12345', 'kmcadmin', 'kmcadmin123',
        'abc123', 'password1', 'admin1234', 'test123', '123abc'
    ];
    $needle = strtolower($password);
    if (in_array($needle, $weak, true)) {
        $problems[] = 'Password is too common. Please choose something less predictable.';
    }
    if (preg_match('/^(.)\1+$/', $password)) {
        $problems[] = 'Password cannot be a single repeated character.';
    }
    return $problems;
}
function passwordIsAcceptable($password)
{
    return passwordProblems($password) === [];
}
function requirePasswordPolicy($password)
{
    $problems = passwordProblems($password);
    if ($problems === []) {
        return;
    }
    error_log('[security] rejected a weak password');
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => implode(' ', $problems)
    ]);
    exit;
}
function logActivity($pdo, $action, $details = '') {
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS activity_logs (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL, action VARCHAR(100), details TEXT, ip VARCHAR(45), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
        $uid = $_SESSION['user_id'] ?? null;
        $stmt = $pdo->prepare('INSERT INTO activity_logs (user_id, action, details, ip) VALUES (?, ?, ?, ?)');
        $stmt->execute([$uid, $action, $details, $_SERVER['REMOTE_ADDR'] ?? '']);
    } catch (Throwable $e) {}
}
function requireCsrf($ajax = false)
{
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        if ($ajax) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
            exit;
        }
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
}


