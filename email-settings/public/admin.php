<?php
require_once dirname(__DIR__).'/app/web.php';
$message=''; $error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    $action=(string)($_POST['action']??'');
    try {
        if ($action==='login') {
            $ip=hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');
            if (!throttle('login_'.$ip,2)) { throw new RuntimeException('Please wait before trying again.'); }
            $q=$db->prepare('SELECT * FROM email_cms_admin WHERE email=?'); $q->execute([trim((string)($_POST['email']??''))]); $admin=$q->fetch();
            $valid=$admin && password_verify((string)($_POST['password']??''),$admin['password_hash']);
            if (!$valid || (int)$admin['locked_until']>time()) {
                if ($admin) { $q=$db->prepare('UPDATE email_cms_admin SET failures=failures+1, locked_until=CASE WHEN failures>=5 THEN ? ELSE locked_until END WHERE id=?'); $q->execute([time()+900,$admin['id']]); }
                audit('login','failed'); throw new RuntimeException('Login failed. Check credentials or wait 15 minutes after repeated attempts.');
            }
            $q=$db->prepare('UPDATE email_cms_admin SET failures=0,locked_until=0 WHERE id=?'); $q->execute([$admin['id']]);
            session_regenerate_id(true); $_SESSION['admin']=$admin['id']; $_SESSION['csrf']=bin2hex(random_bytes(32));
            audit('login','success'); header('Location: admin.php'); exit;
        } else {
            if (empty($_SESSION['admin'])) { http_response_code(403); throw new RuntimeException('Please sign in.'); }
            if ($action==='logout') { $_SESSION=[]; session_destroy(); header('Location: admin.php'); exit; }
            if ($action==='save') {
                $s=[];
                foreach (['host','username','from_email','from_name','reply_to','encryption'] as $field) { $s[$field]=trim((string)($_POST[$field]??'')); }
                $s['port']=filter_var($_POST['port']??'',FILTER_VALIDATE_INT);
                if (!in_array($s['host'],$config['allowed_smtp_hosts'],true)) { throw new RuntimeException('Choose an approved SMTP host.'); }
                if (!(($s['encryption']==='smtps' && $s['port']===465)||($s['encryption']==='starttls' && $s['port']===587))) { throw new RuntimeException('Use SSL/TLS with 465 or STARTTLS with 587.'); }
                foreach (['username','from_email'] as $field) { if (!filter_var($s[$field],FILTER_VALIDATE_EMAIL)||strlen($s[$field])>254) { throw new RuntimeException('Enter valid email addresses.'); } }
                if ($s['reply_to']!=='' && !filter_var($s['reply_to'],FILTER_VALIDATE_EMAIL)) { throw new RuntimeException('Reply-to must be an email address.'); }
                if ($s['from_name']===''||strlen($s['from_name'])>120||preg_match('/[\r\n]/',$s['from_name'])) { throw new RuntimeException('Enter a sender name of up to 120 characters.'); }
                $old=settings(); $password=(string)($_POST['smtp_password']??'');
                if (strlen($password)>1024) { throw new RuntimeException('Password is too long.'); }
                $encrypted=$password!=='' ? encryptPassword($password) : $old['password_enc'];
                if ($encrypted==='') { throw new RuntimeException('Enter the SMTP password for initial setup.'); }
                $q=$db->prepare('UPDATE email_cms_settings SET host=?,port=?,encryption=?,username=?,password_enc=?,from_email=?,from_name=?,reply_to=? WHERE id=1');
                $q->execute([$s['host'],$s['port'],$s['encryption'],$s['username'],$encrypted,$s['from_email'],$s['from_name'],$s['reply_to']]);
                audit('settings_saved','success'); $_SESSION['flash']='Email settings saved.'; header('Location: admin.php'); exit;
            }
            if ($action==='test') {
                $recipient=trim((string)($_POST['recipient']??''));
                if (!filter_var($recipient,FILTER_VALIDATE_EMAIL)||strlen($recipient)>254) { throw new RuntimeException('Enter a valid test recipient.'); }
                if (!throttle('smtp_test',60)) { throw new RuntimeException('Wait 60 seconds between test emails.'); }
                require_once dirname(__DIR__).'/app/mailer.php';
                try {
                    $mail=configuredMailer(); $mail->addAddress($recipient); $mail->Subject='KMC Intern Project — SMTP test';
                    $mail->Body='Your saved email settings successfully submitted this test email using authenticated SMTP.';
                    $mail->send(); audit('test_email','accepted'); $_SESSION['flash']='Test email accepted by the SMTP server. Check the inbox and spam folder.';
                } catch (Throwable $e) { audit('test_email','failed'); throw new RuntimeException('Test failed. Check the saved password, SMTP service, TLS certificate and outbound port access.'); }
                header('Location: admin.php'); exit;
            }
        }
    } catch (PDOException $e) { $error='Database operation failed. Ask your administrator to check database access.';
    } catch (RuntimeException $e) { $error=$e->getMessage(); }
}
$message=$_SESSION['flash']??''; unset($_SESSION['flash']);
$signedIn=!empty($_SESSION['admin']); $s=$signedIn ? settings() : [];
function csrf(): void { echo '<input type="hidden" name="csrf" value="'.h($_SESSION['csrf']).'">'; }
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>KMC Email Settings</title><link rel="stylesheet" href="assets/email-settings.css"></head><body>
<div class="shell"><aside><div class="brand">K<span>MC</span></div><p>INTERN PROJECT</p><h2>Administration</h2><div class="nav">✉ &nbsp; Email settings</div><div class="aside-note">Manage outgoing email for your project.</div></aside>
<main><header><div><div class="eyebrow">PROJECT ADMINISTRATION</div><h1>Email settings</h1><p>Configure your mail service and verify delivery.</p></div><?php if ($signedIn): ?><form method="post"><?php csrf(); ?><button class="secondary" name="action" value="logout">Sign out</button></form><?php endif; ?></header>
<?php if ($error): ?><div class="notice error" role="alert"><?=h($error)?></div><?php endif; ?>
<?php if ($message): ?><div class="notice" role="status"><?=h($message)?></div><?php endif; ?>
<?php if (!$signedIn): ?>
<section class="card login"><h2>Administrator sign in</h2><p>Sign in to update settings or send a test email.</p><form method="post"><?php csrf(); ?><input type="hidden" name="action" value="login"><label>Email address<input type="email" name="email" required autocomplete="username" maxlength="254"></label><label>Password<input type="password" name="password" required autocomplete="current-password"></label><button>Sign in</button></form></section>
<?php else: ?>
<div class="summary"><div><span>MAIL SERVICE</span><strong><?=h($s['host'])?></strong></div><div><span>SECURITY</span><strong><?= $s['encryption']==='smtps'?'SSL/TLS · 465':'STARTTLS · 587' ?></strong></div><div><span>SMTP PASSWORD</span><strong><?=$s['password_enc']?'Configured':'Setup required'?></strong></div></div>
<div class="columns"><section class="card"><div class="card-head"><h2>SMTP configuration</h2><span class="badge">Authentication enabled</span></div><p>Save changes before sending a test email.</p>
<form method="post"><?php csrf(); ?><input type="hidden" name="action" value="save"><div class="grid">
<label>SMTP server<select name="host"><?php foreach ($config['allowed_smtp_hosts'] as $host): ?><option value="<?=h($host)?>" <?=$host===$s['host']?'selected':''?>><?=h($host)?></option><?php endforeach; ?></select></label>
<label>SMTP port<input type="number" name="port" value="<?=h($s['port'])?>" required min="1" max="65535"></label>
<label>Encryption<select name="encryption"><option value="smtps" <?=$s['encryption']==='smtps'?'selected':''?>>SSL/TLS (port 465)</option><option value="starttls" <?=$s['encryption']==='starttls'?'selected':''?>>STARTTLS (port 587)</option></select></label>
<label>SMTP username<input type="email" name="username" value="<?=h($s['username'])?>" required maxlength="254" autocomplete="off"></label>
<label class="wide">SMTP password<input type="password" name="smtp_password" autocomplete="new-password" maxlength="1024" placeholder="<?=$s['password_enc']?'Leave blank to keep the saved password':'Enter your mailbox password'?>"><small>The saved password is never displayed.</small></label>
<label>Sender email<input type="email" name="from_email" value="<?=h($s['from_email'])?>" required maxlength="254"></label>
<label>Sender name<input name="from_name" value="<?=h($s['from_name'])?>" required maxlength="120"></label>
<label class="wide">Reply-to email<input type="email" name="reply_to" value="<?=h($s['reply_to'])?>" maxlength="254"></label></div><div class="form-footer"><small>Last saved: <?=h($s['updated_at'])?></small><button>Save settings</button></div></form></section>
<div><section class="card"><div class="icon">✉</div><h2>Send a test email</h2><p>Use the saved settings to send a real test message.</p><form method="post"><?php csrf(); ?><input type="hidden" name="action" value="test"><label>Recipient email<input type="email" name="recipient" placeholder="recipient@example.com" maxlength="254" required></label><button class="full">Send test email</button></form><small>One test per minute. Server acceptance does not guarantee inbox delivery.</small></section><section class="card guide"><h3>Your KMC settings</h3><p>Use SSL/TLS with port <strong>465</strong>. Incoming IMAP and POP3 ports are not needed for sending.</p><p>Keep the sender address aligned with the authenticated mailbox.</p></section></div></div>
<section class="card activity"><h2>Recent activity</h2><div class="table-wrap"><table><thead><tr><th>Time (server timezone)</th><th>Action</th><th>Result</th></tr></thead><tbody><?php foreach ($db->query('SELECT event,result,created_at FROM email_cms_audit ORDER BY id DESC LIMIT 10') as $row): ?><tr><td><?=h($row['created_at'])?></td><td><?=h(str_replace('_',' ',$row['event']))?></td><td><?=h($row['result'])?></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php endif; ?><footer>KMC Intern Project · Email administration</footer></main></div></body></html>
