<?php
require_once __DIR__.'/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    $https=isset($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off';
    if ($config['require_https'] && !$https) { http_response_code(403); exit('HTTPS is required.'); }
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; style-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    ini_set('session.use_strict_mode','1');
    session_name('email_cms');
    session_set_cookie_params(['secure'=>$https,'httponly'=>true,'samesite'=>'Strict','path'=>'/']);
    session_start();
    if (isset($_SESSION['last']) && time()-$_SESSION['last']>1800) { $_SESSION=[]; session_regenerate_id(true); }
    $_SESSION['last']=time();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    if ($_SERVER['REQUEST_METHOD']==='POST' && !hash_equals($_SESSION['csrf'], (string)($_POST['csrf']??''))) {
        http_response_code(403); exit('Invalid request. Reload the page.');
    }
}
