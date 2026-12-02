<?php
ob_start();
require_once 'auth.php';
require_once 'db.php';
require_once 'ems_status.php';
requireLogin();
requireQuickAccess('ems');
$pdo = getDB();
$userId = $_SESSION['user_id'];
$loaded = emsLoadStatus($pdo, $userId);
$employee = $loaded['employee'];
if ($employee && !empty($employee['submitted_at'])) {
    header('Location: ems_view.php');
    exit;
}
header('Location: ems_personal.php');
exit;
