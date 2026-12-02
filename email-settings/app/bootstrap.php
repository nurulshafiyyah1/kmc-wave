<?php
declare(strict_types=1);
set_exception_handler(function (Throwable $e): void {
    if (PHP_SAPI === 'cli') { fwrite(STDERR, "Configuration or database error. Check installation.\n"); exit(1); }
    http_response_code(500);
    exit('Service unavailable. Ask your administrator to check configuration and database access.');
});
$path = getenv('EMAIL_CMS_CONFIG') ?: dirname(__DIR__, 2) . '/private/email-cms-config.php';
if (!is_file($path)) { throw new RuntimeException('Missing config'); }
$config = require $path;
if (!is_array($config) || !preg_match('/^[a-f0-9]{64}$/i', $config['key'] ?? '')) {
    throw new RuntimeException('Invalid encryption key');
}
if (function_exists('getDB')) {
    // Running inside the FYP — reuse its existing database connection.
    $db = getDB();
} else {
    $db = new PDO($config['dsn'], $config['db_user'], $config['db_password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
if (!function_exists('h')) {
    function h($value): string { 
        if (function_exists('htmlspecialchars')) { 
            return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); 
        } 
        return (string)$value; 
    }
} elseif (!function_exists('h_mailer_safe')) {
    // existing h found
}
function cms_db(): \PDO {
    // When running inside the FYP, getDB() is already loaded — prefer it so we
    // don't need a second connection. Fall back to the $db global otherwise
    // (standalone CMS context or CLI install).
    if (function_exists('getDB')) { return getDB(); }
    global $db; return $db;
}
function encryptPassword(string $password): string {
    global $config;
    $iv = random_bytes(12);
    $cipher = openssl_encrypt($password, 'aes-256-gcm', hex2bin($config['key']), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) { throw new RuntimeException('Encryption failed'); }
    return base64_encode($iv . $tag . $cipher);
}
function decryptPassword(string $encrypted): string {
    global $config;
    $raw = base64_decode($encrypted, true);
    if ($raw === false || strlen($raw) < 28) { throw new RuntimeException('Invalid ciphertext'); }
    $plain = openssl_decrypt(substr($raw,28), 'aes-256-gcm', hex2bin($config['key']), OPENSSL_RAW_DATA, substr($raw,0,12), substr($raw,12,16));
    if ($plain === false) { throw new RuntimeException('Decryption failed'); }
    return $plain;
}
function settings(): array {
    return cms_db()->query('SELECT * FROM email_cms_settings WHERE id=1')->fetch() ?: [];
}
function audit(string $event, string $result): void {
    $q=cms_db()->prepare('INSERT INTO email_cms_audit (event,result) VALUES (?,?)');
    $q->execute([$event,$result]);
}
// Atomic database throttle works across browser sessions and concurrent requests.
function throttle(string $name, int $seconds): bool {
    $db=cms_db();
    $db->beginTransaction();
    try {
        $q=$db->prepare('INSERT IGNORE INTO email_cms_limits (name,next_allowed) VALUES (?,0)'); $q->execute([$name]);
        $q=$db->prepare('SELECT next_allowed FROM email_cms_limits WHERE name=? FOR UPDATE'); $q->execute([$name]);
        if ((int)$q->fetchColumn()>time()) { $db->commit(); return false; }
        $q=$db->prepare('UPDATE email_cms_limits SET next_allowed=? WHERE name=?'); $q->execute([time()+$seconds,$name]);
        $db->commit(); return true;
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
}
