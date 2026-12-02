<?php
if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $isLocalhost = in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', 'localhost:8080', '127.0.0.1', '127.0.0.1:8080'], true);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => $isLocalhost ? 'Lax' : 'Lax',
    ]);
    session_start();
} elseif (session_status() === PHP_SESSION_NONE) {
    // Headers already sent, skip session operations
}
define('SESSION_INACTIVITY_LIMIT', 30 * 60);
function isLoggedIn() {
    if (empty($_SESSION['logged_in'])) {
        return false;
    }
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_INACTIVITY_LIMIT) {
        forceLogout();
        return false;
    }
    $_SESSION['last_activity'] = time();
    return true;
}
function forceLogout() {
    if (function_exists('logActivity') && !empty($_SESSION['user_id'])) {
        try { logActivity(getDB(), 'logout', 'User logged out'); } catch (Throwable $e) {}
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'] ?? '',
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}
function requireLogin() {
    if (!isLoggedIn()) {
        if (headers_sent()) {
            echo '<script>window.location.href="/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? '/index.php') . '&timeout=1";</script>';
            echo '<meta http-equiv="refresh" content="0;url=/login.php?redirect=' . urlencode($_SERVER['REQUEST_URI'] ?? '/index.php') . '&timeout=1">';
            exit;
        }
        $redirect = $_SERVER['REQUEST_URI'] ?? '/index.php';
        header('Location: /login.php?redirect=' . urlencode($redirect) . '&timeout=1');
        exit;
    }
}
function requireAdmin() {
    requireLogin();
    if (($_SESSION['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Forbidden: administrator access required.');
    }
}
function requireQuickAccess($module) {
    requireLogin();
    $userQuickAccess = $_SESSION['quick_access'] ?? null;
    if ($userQuickAccess !== null && $userQuickAccess !== $module) {
        http_response_code(403);
        $moduleName = ucfirst($module);
        $otherModule = $userQuickAccess === 'attendance' ? 'EMS' : 'Attendance';
        exit("Forbidden: Your quick access is limited to {$otherModule}. You cannot access {$moduleName}.");
    }
}
function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}
function csrfVerify() {
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (empty($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
}
function sanitizeInput($data) {
    return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
}
function getUserDisplayName() {
    return $_SESSION['name'] ?? $_SESSION['username'] ?? 'User';
}
function requireManagerOrAdmin() {
    requireLogin();
    $role = $_SESSION['role'] ?? '';
    if ($role !== 'admin' && $role !== 'manager') {
        http_response_code(403);
        exit('Forbidden: manager or administrator access required.');
    }
}
function requireEmployeeAccess() {
    requireLogin();
    $role = $_SESSION['role'] ?? '';
    if ($role !== 'employee') {
        http_response_code(403);
        exit('Forbidden: employee access required.');
    }
}