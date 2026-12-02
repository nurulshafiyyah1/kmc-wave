<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/app/bootstrap.php';
foreach (explode(';',file_get_contents(__DIR__.'/schema.sql')) as $sql) { if (trim($sql)!=='') { $db->exec($sql); } }
if ($db->query('SELECT COUNT(*) FROM email_cms_admin')->fetchColumn()) { exit("Administrator already exists. Installation left existing data unchanged.\n"); }
echo "Administrator email: "; $email=trim(fgets(STDIN));
echo "New administrator password (minimum 12 characters; input is visible): "; $password=rtrim(fgets(STDIN),"\r\n");
if (!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<12) { exit("Invalid email or short password. Run again.\n"); }
$q=$db->prepare('INSERT INTO email_cms_admin (email,password_hash) VALUES (?,?)');
$q->execute([$email,password_hash($password,PASSWORD_DEFAULT)]);
echo "Administrator created. Open the CMS and enter your SMTP password.\n";
