<?php
ob_start();
require_once 'auth.php';
require_once 'db.php';
require_once 'ems_status.php';
requireLogin();
requireQuickAccess('ems');
$pdo = getDB();
$userId = $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT * FROM employees WHERE user_id = ?');
$stmt->execute([$userId]);
$employee = $stmt->fetch();
if (!$employee) {
    header('Location: ems_personal.php');
    exit;
}
emsRedirectIfSubmitted($employee);
$employmentTypes = ['fulltime' => 'Full-Time', 'contract' => 'Contract', 'intern' => 'Intern'];
$employmentTypeValue = strtolower(str_replace([' ', '-'], '', trim((string) ($employee['employment_type'] ?? ''))));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS - Employment Details</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <link rel="stylesheet" href="css/ems.css?v=2">
</head>
<body>
    <?php include 'header.php'; ?>
    <div class="page">
        <div class="topbar">
            <h1>Employee Management</h1>
            <div class="topbar-right">
                <a href="index.php" class="back-link">&larr; Back to Dashboard</a>
            </div>
        </div>
        <div class="ems-tabs">
            <a href="ems_personal.php" class="sticky-tab">Personal Information</a>
            <a href="ems_employment.php" class="sticky-tab active">Employment</a>
            <a href="ems_family.php" class="sticky-tab">Family</a>
            <a href="ems_education.php" class="sticky-tab">Education</a>
            <a href="ems_sign.php" class="sticky-tab">eSign & Initial</a>
        </div>
        <div class="panel" style="border-top-left-radius: 0;">
            <div class="panel-header">
                <h2 style="margin: 0;">Employment Details</h2>
            </div>
            <form action="ems_employment_action.php" method="POST" style="padding: 30px 24px;">
                <?= csrfField() ?>
                <?php if (!empty($_SESSION['ems_errors'])): ?>
                    <div style="margin-bottom: 24px; padding: 16px 20px; background: var(--danger-bg); border: 1px solid var(--danger-border); border-radius: 8px; color: var(--danger);">
                        <strong>Notice:</strong>
                        <ul style="margin: 6px 0 0; padding-left: 20px;">
                            <?php foreach ($_SESSION['ems_errors'] as $err): ?>
                                <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php unset($_SESSION['ems_errors']); ?>
                <?php endif; ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                    <div>
                        <label class="form-label">Entry Number (Staff ID)</label>
                        <input type="text" name="entry_number" required class="form-input" value="<?= htmlspecialchars($employee['staff_id'] ?? '') ?>" readonly style="background:#e9ecef; color:#6c757d;">
                    </div>
                    <div>
                        <label class="form-label">Department</label>
                        <input type="text" name="department" required class="form-input" value="<?= htmlspecialchars($employee['department'] ?? '') ?>">
                    </div>
                    <div>
                        <label class="form-label">Job Position</label>
                        <input type="text" name="position" class="form-input" value="<?= htmlspecialchars($employee['position'] ?? '') ?>">
                    </div>
                    <div>
                        <label class="form-label">Start Date Working</label>
                        <input type="date" name="start_date" required class="form-input" value="<?= htmlspecialchars($employee['start_date'] ?? '') ?>">
                    </div>
                    <div>
                        <label class="form-label">Employment Type</label>
                        <select name="employment_type" class="form-input">
                            <option value="">Select...</option>
                            <option value="fulltime" <?= $employmentTypeValue === 'fulltime' ? 'selected' : '' ?>>Full-Time</option>
                            <option value="contract" <?= $employmentTypeValue === 'contract' ? 'selected' : '' ?>>Contract</option>
                            <option value="intern" <?= $employmentTypeValue === 'intern' ? 'selected' : '' ?>>Intern</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">Work Location</label>
                        <input type="text" name="work_location" class="form-input" value="<?= htmlspecialchars($employee['work_location'] ?? '') ?>">
                    </div>
                </div>
                <div class="form-footer">
                    <a href="ems_personal.php" class="back-link" style="font-size: 1rem;">&larr; Previous</a>
                    <button type="submit" class="action-btn clock-in" style="padding: 12px 28px; border-radius: 8px;">Next &rarr;</button>
                </div>
            </form>
        </div>
    </div>
</body>
</html>


