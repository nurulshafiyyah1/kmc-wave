<?php
ob_start();
require_once 'auth.php';
require_once 'db.php';
require_once 'ems_status.php';
require_once 'security.php';
requireLogin();
requireQuickAccess('ems');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ems_personal.php');
    exit;
}
requireCsrf();
$pdo = getDB();
$userId = $_SESSION['user_id'];

$tempPic = trim($_POST['temp_profile_picture'] ?? '');
$employeeId = null;
if ($tempPic !== '' && preg_match('/^temp_\d+_[0-9a-f]{16}\.(?:jpg|jpeg|png|gif|webp)$/', $tempPic)) {
    $tempDir = __DIR__ . '/uploads/profile_pictures/temp';
    $tempPath = $tempDir . '/' . $tempPic;
    if (is_file($tempPath)) {
        $stmt = $pdo->prepare('SELECT id, profile_picture FROM employees WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $employee = $stmt->fetch();
        if ($employee) {
            $employeeId = (int) $employee['id'];
            $oldPicture = (string) ($employee['profile_picture'] ?? '');
            $permDir = __DIR__ . '/uploads/profile_pictures';
            $extension = pathinfo($tempPic, PATHINFO_EXTENSION);
            $permFilename = 'emp_' . $employeeId . '_' . bin2hex(random_bytes(8)) . '.' . $extension;
            $permPath = $permDir . '/' . $permFilename;
            if (rename($tempPath, $permPath)) {
                $stmt = $pdo->prepare('UPDATE employees SET profile_picture = ?, updated_at = NOW() WHERE id = ?');
                $stmt->execute([$permFilename, $employeeId]);
                if ($oldPicture !== '' && preg_match('/^emp_\d+_[0-9a-f]{16}\.(?:jpg|jpeg|png|gif|webp)$/', $oldPicture)) {
                    $oldPath = $permDir . '/' . $oldPicture;
                    if (is_file($oldPath)) unlink($oldPath);
                }
            }
        }
    }
}

$photoAction = $_POST['action'] ?? '';
$hasPhotoFile = !empty($_FILES['profile_picture']['tmp_name'])
    && is_uploaded_file($_FILES['profile_picture']['tmp_name']);
if ($photoAction === 'upload' || $photoAction === 'remove' || $hasPhotoFile) {
    require_once __DIR__ . '/profile_picture_action.php';
}

try {
    $stmt = $pdo->prepare('SELECT id FROM employees WHERE user_id = ?');
    $stmt->execute([$userId]);
    $employee = $stmt->fetch();
    if ($employee) {
        emsRedirectIfSubmitted($employee);
    }

    $name = trim($_POST['name'] ?? '');
    $staffId = trim($_POST['staff_id'] ?? '');
    $icNumber = trim($_POST['ic_number'] ?? '');
    $dob = !empty($_POST['dob']) ? $_POST['dob'] : null;
    $gender = emsGenderValue($_POST['gender'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $citizenship = !empty($_POST['citizenship']) ? $_POST['citizenship'] : null;
    $nationality = trim($_POST['nationality'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $negeri = trim($_POST['negeri'] ?? '');
    $daerah = trim($_POST['daerah'] ?? '');
    $postcode = trim($_POST['postcode'] ?? '');

    if ($employee) {
        $name = (string) ($employee['full_name'] ?? '') !== '' ? $employee['full_name'] : $name;
        $staffId = (string) ($employee['staff_id'] ?? '') !== '' ? $employee['staff_id'] : $staffId;
        $email = (string) ($employee['email'] ?? '') !== '' ? $employee['email'] : $email;
        if ($icNumber === '' && !empty($employee['ic_number'])) { $icNumber = $employee['ic_number']; }
    }

    if ($name === '' || $icNumber === '' || $staffId === '') {
        $_SESSION['ems_errors'] = ['Full Name, IC Number, and Staff ID are required.'];
        header('Location: ems_personal.php');
        exit;
    }

    if (!$employee) {
        $stmt = $pdo->prepare(
            'INSERT INTO employees (user_id, staff_id, full_name, ic_number, dob, gender, phone, email, citizenship, nationality, address, negeri, daerah, postcode)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $staffId,
            $name,
            $icNumber,
            $dob,
            $gender,
            $phone,
            $email,
            $citizenship,
            $nationality,
            $address,
            $negeri,
            $daerah,
            $postcode
        ]);
    } else {
        $employeeId = $employee['id'];
        $stmt = $pdo->prepare(
            'UPDATE employees SET
                full_name = ?, ic_number = ?, dob = ?, gender = ?, phone = ?, email = ?,
                citizenship = ?, nationality = ?, address = ?, negeri = ?, daerah = ?, postcode = ?,
                updated_at = NOW()
             WHERE id = ?'
        );
        $stmt->execute([
            $name,
            $icNumber,
            $dob,
            $gender,
            $phone,
            $email,
            $citizenship,
            $nationality,
            $address,
            $negeri,
            $daerah,
            $postcode,
            $employeeId
        ]);
    }
    header('Location: ems_employment.php');
    exit;
} catch (Throwable $e) {
    error_log('[ems_personal_action] error: ' . $e->getMessage());
    $_SESSION['ems_errors'] = ['Failed to save personal information. Please check your inputs and try again.'];
    header('Location: ems_personal.php');
    exit;
}
