<?php
use PHPMailer\PHPMailer\PHPMailer;
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/phpmailer/Exception.php';
require_once __DIR__.'/phpmailer/PHPMailer.php';
require_once __DIR__.'/phpmailer/SMTP.php';
function configuredMailer(): PHPMailer {
    global $config;
    $s = settings();

    if ($s && !empty($s['password_enc'])) {
        try {
            $decryptedPassword = decryptPassword($s['password_enc']);
            if ($decryptedPassword !== '') {
                if (!empty($config['allowed_smtp_hosts']) && !in_array($s['host'], $config['allowed_smtp_hosts'], true)) {
                    throw new RuntimeException('SMTP host not allowed.');
                }
                $m = new PHPMailer(true);
                $m->isSMTP();
                $m->Host = $s['host'];
                $m->Port = (int)$s['port'];
                $m->SMTPAuth = true;
                $m->Username = $s['username'];
                $m->Password = $decryptedPassword;
                $m->SMTPSecure = ($s['encryption'] === 'smtps' || (int)$s['port'] === 465)
                    ? PHPMailer::ENCRYPTION_SMTPS
                    : PHPMailer::ENCRYPTION_STARTTLS;
                $m->SMTPDebug = 0;
                $m->Timeout = 20;
                $m->CharSet = 'UTF-8';
                $fromEmail = !empty($s['from_email']) ? $s['from_email'] : $s['username'];
                $fromName  = !empty($s['from_name']) ? $s['from_name'] : 'KMC Employee System';
                $m->setFrom($fromEmail, $fromName);
                if (!empty($s['reply_to'])) {
                    $m->addReplyTo($s['reply_to']);
                }
                return $m;
            }
        } catch (Throwable $e) {
            error_log('[mailer] configuredMailer failed using DB settings: ' . $e->getMessage() . '. Attempting env fallback.');
        }
    }

    // Fallback to environment variables (.env)
    $envUser = getenv('SMTP_USER') ?: '';
    $envPass = getenv('SMTP_PASS') ?: '';
    if ($envUser !== '' && $envPass !== '') {
        $envHost = getenv('SMTP_HOST') ?: 'smtp.gmail.com';
        $envPort = (int)(getenv('SMTP_PORT') ?: 587);
        $envSec  = getenv('SMTP_SECURITY') ?: 'STARTTLS';
        $envFrom = getenv('MAIL_FROM') ?: $envUser;

        $m = new PHPMailer(true);
        $m->isSMTP();
        $m->Host = $envHost;
        $m->Port = $envPort;
        $m->SMTPAuth = true;
        $m->Username = $envUser;
        $m->Password = $envPass;
        $m->SMTPSecure = (strtolower($envSec) === 'smtps' || $envPort === 465)
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
        $m->SMTPDebug = 0;
        $m->Timeout = 20;
        $m->CharSet = 'UTF-8';
        $m->setFrom($envFrom, 'KMC Employee System');
        return $m;
    }

    throw new RuntimeException('SMTP password has not been configured in Email Settings or .env.');
}
