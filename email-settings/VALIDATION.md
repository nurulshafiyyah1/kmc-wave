# Validation

- Bundled PHPMailer files match the previously downloaded upstream 7.1.1 files.
- Static review confirmed encrypted password storage, CSRF checks, authenticated settings/test actions, session protections and database-backed throttles.
- All first-party PHP files start with PHP opening tags; dependency paths exist.

PHP syntax/runtime, browser rendering, database integration and live SMTP delivery have NOT been verified. PHP is not installed in this workspace. Before deployment: run php -l on the PHP files; install against a test MySQL database; check incorrect login and CSRF rejection; save/reload settings; confirm blank password preservation; send one test email; verify the 60-second limit and generic failure message. Verify HTTPS and direct-access deny rules on your host.
