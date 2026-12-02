<?php
/**
 * KMC Email CMS — Private Configuration
 *
 * IMPORTANT: This file must NOT be web-accessible.
 * It is stored in fyp/private/ which is blocked from HTTP access via .htaccess.
 *
 * The 'key' is a 64-character hex string used to encrypt the SMTP password.
 * Keep a secure backup — losing it makes the saved SMTP password unreadable.
 */
return [
    'dsn'                => 'mysql:host=host.docker.internal;dbname=kmc;charset=utf8mb4',
    'db_user'            => 'kmc_app',
    'db_password'        => 'Kmc-c5db98821ddd794b1dc437ce-9x',
    'key'                => 'd2677349cbece62d3b6923649d76702f65ebb2a94f6d1714eb2716fe70e1bba8',
    'require_https'      => false,   // Set to true in production
    'allowed_smtp_hosts' => ['mail.kmcportal.com.my', 'smtp.gmail.com'],
];

