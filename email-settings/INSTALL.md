# KMC Email Settings CMS

A standalone administrator panel built with PHP, HTML and CSS, backed by MySQL. PHPMailer 7.1.1 is bundled; Composer and JavaScript are not required.

## Installation

1. Use supported PHP 8.2+ with PDO MySQL, OpenSSL, sessions, ctype and filter extensions. Create a MySQL database and a dedicated user.
2. Suggested hosting layout:

   /home/ACCOUNT/private/email-cms-config.php
   /home/ACCOUNT/public_html/email-settings/app/
   /home/ACCOUNT/public_html/email-settings/tools/
   /home/ACCOUNT/public_html/email-settings/public/

3. Copy config.example.php to the private config path above, outside public_html. Set the database DSN, user and password. Generate a key using:

   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'

   Paste the 64-character result into the key field. Back up this key securely; changing or losing it makes the saved SMTP password unreadable. Do not commit the private config to Git.

4. The default config lookup matches this layout. For another layout, set EMAIL_CMS_CONFIG to the absolute private config path in your PHP hosting environment. The file must be readable by the PHP user and protected from other accounts.
5. From the email-settings folder, run: php tools/install.php
   Enter an administrator email and a NEW administrator password of at least 12 characters. This is separate from your SMTP password. The terminal input is visible; use a private terminal. Installation creates tables and preserves existing settings on reruns.
6. Open https://YOUR-DOMAIN/email-settings/public/ and sign in. Enter your SMTP password, save settings, then enter a recipient and click Send test email.

### Shared hosting without a terminal

Import tools/schema.sql using phpMyAdmin. Generate an administrator password hash with PHP's password_hash function on a trusted local PHP installation and insert the email and hash into email_cms_admin. Ask your hosting administrator to generate the encryption key and configure the private config file if necessary. No public setup endpoint is included.

## Your default email settings

Host: mail.kmcportal.com.my
Port: 465
Encryption: SSL/TLS (implicit TLS)
Authentication: enabled
Username and sender: yuhanshah@kmcportal.com.my
Sender name: KMC Intern Project
The supplied mailbox password is not included in this download. Enter it in the CMS after installation.

Blank password on save preserves the current encrypted password. The CMS never displays it. Save settings before testing; the test button uses the saved configuration. A successful test means the SMTP server accepted the message; check the inbox and spam folder for delivery.

## Integrate with the intern project

From a server-side handler, adjust the path and use:

```php
require_once '/home/ACCOUNT/public_html/email-settings/app/mailer.php';
try {
    $mail = configuredMailer();
    $mail->addAddress('recipient@example.com');
    $mail->Subject = 'Intern project notification';
    $mail->Body = 'Your notification text.';
    $mail->send();
} catch (Throwable $e) {
    // Handle failure without exposing credentials or SMTP internals.
}
```

The helper loads database and encryption configuration without starting a CMS session. Apply your application's authentication, recipient validation, authorization, CSRF protection and rate limits to notification handlers. The bootstrap installs a generic error handler; adapt it to your application's logging and error handling if integrating into a larger framework.

## Hosting and operational notes

- HTTPS is required by default. For a local development server only, set require_https to false; restore it before hosting. Behind an HTTPS proxy, configure the web server to set HTTPS correctly; do not trust arbitrary client forwarding headers.
- On Apache the included .htaccess files deny direct access to app and tools when AllowOverride allows authorization directives. On Nginx/IIS explicitly block HTTP access to these directories. Prefer serving only the public directory as document root where possible.
- Host choices are limited to allowed_smtp_hosts in the private config, rather than allowing arbitrary connection targets. Add another trusted SMTP host there if needed. Port/encryption pairs are limited to 465/SSL-TLS and 587/STARTTLS. KMC defaults to 465; confirm provider support before switching.
- Login attempts are throttled per source IP; repeated account failures lock the account for 15 minutes. For emergency recovery an authorized database administrator can reset failures and locked_until to zero. Tests are limited globally to one per minute.
- Activity logs record login, settings and test outcomes without credentials, message contents or recipients. This edition has one administrator role and no multi-user management or password reset UI.
- TLS certificate checks remain enabled. Permit outbound SMTP port 465 on the hosting firewall. Use a dedicated mailbox for project notifications when practical.
- Back up the database and private encryption key separately and securely. Restrict database runtime permissions to SELECT, INSERT and UPDATE after installation. Set display_errors=Off on production hosting.

## Verification

See VALIDATION.md for checks actually performed. No live SMTP message has been sent, and the CMS must be tested with your own database and hosting configuration before production use.

Upstream PHPMailer source and license: https://github.com/PHPMailer/PHPMailer/releases/tag/v7.1.1
