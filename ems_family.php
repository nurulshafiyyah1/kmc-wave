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
$stmt = $pdo->prepare('SELECT * FROM employee_family WHERE employee_id = ?');
$stmt->execute([$employee['id']]);
$family = $stmt->fetch();
$stmt = $pdo->prepare('SELECT * FROM employee_children WHERE employee_id = ? ORDER BY id');
$stmt->execute([$employee['id']]);
$children = $stmt->fetchAll();
$maritalStatuses = ['single', 'married', 'divorced', 'widowed'];
$relationships = ['brother', 'cousin', 'father', 'mother', 'sister', 'spouse', 'uncle_aunt'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS - Family</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <link rel="stylesheet" href="css/ems.css?v=2">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>

        .row { margin-left: 0; margin-right: 0; }
        .col-md-3 { padding-left: 12px; padding-right: 12px; }
        .mb-3 { margin-bottom: 1rem; }
        .form-input { width: 100%; }
    </style>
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
            <a href="ems_employment.php" class="sticky-tab">Employment</a>
            <a href="ems_family.php" class="sticky-tab active">Family</a>
            <a href="ems_education.php" class="sticky-tab">Education</a>
            <a href="ems_sign.php" class="sticky-tab">eSign & Initial</a>
        </div>
        <div class="panel" style="border-top-left-radius: 0;">
            <div class="panel-header">
                <h2 style="margin: 0;">Family</h2>
            </div>
            <form action="ems_family_action.php" method="POST" style="padding: 30px 24px;">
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
                <div style="margin-bottom: 24px;">
                    <label class="form-label">Marital Status</label>
                    <select name="marital_status" class="form-input" style="max-width: 300px;">
                        <option value="">Select...</option>
                        <?php foreach ($maritalStatuses as $status): ?>
                        <option value="<?= $status ?>" <?= ($family['marital_status'] ?? '') === $status ? 'selected' : '' ?>><?= ucfirst($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="background: var(--surface); border: 1px solid var(--border); border-radius: 8px; padding: 20px; margin-bottom: 24px;">
                    <h3 style="margin: 0 0 16px; font-size: 1.05rem; color: var(--text);">&#128141; Spouse Information <span style="font-weight: 400; font-size: 0.8rem; color: var(--muted);">(leave blank if N/A)</span></h3>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px;">
                        <div>
                            <label class="form-label">Spouse Name</label>
                            <input type="text" name="spouse_name" class="form-input" value="<?= htmlspecialchars($family['spouse_name'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Spouse IC Number</label>
                            <input type="text" name="spouse_ic" class="form-input" value="<?= htmlspecialchars($family['spouse_ic'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Spouse Occupation</label>
                            <input type="text" name="spouse_occupation" class="form-input" value="<?= htmlspecialchars($family['spouse_occupation'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Spouse Workplace Name</label>
                            <input type="text" name="spouse_workplace" class="form-input" value="<?= htmlspecialchars($family['spouse_workplace'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Spouse Contact Number</label>
                            <input type="tel" name="spouse_phone" class="form-input" value="<?= htmlspecialchars($family['spouse_phone'] ?? '') ?>">
                        </div>
                    </div>
                </div>
                <div style="background: var(--ok-bg); border: 1px solid var(--ok-border); border-radius: 8px; padding: 20px; margin-bottom: 24px;">
                    <h3 style="margin: 0 0 16px; font-size: 1.05rem; color: var(--ok-hover);">&#128118; Children Information</h3>
                    <div id="childrenContainer"></div>
                    <button type="button" id="addChildBtn" class="back-link" style="background: none; border: none; cursor: pointer; font-size: 0.95rem; padding: 0; margin-top: 4px;">+ Add Child</button>
                </div>
<div style="background: var(--surface); border: 1px solid var(--border); border-radius: 8px; padding: 20px; margin-bottom: 24px;">
    <h3 style="margin: 0 0 16px; font-size: 1.05rem; color: var(--brand);">&#128106; Parents Information</h3>
    <div class="row mb-3">
        <div class="col-md-3">
            <label class="form-label">Father Name</label>
            <input type="text" name="father_name" class="form-input" value="<?= htmlspecialchars($family['father_name'] ?? '') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">Father's IC Number</label>
            <input type="text" name="father_ic" class="form-input" value="<?= htmlspecialchars($family['father_ic'] ?? '') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">Father's Contact Number</label>
            <input type="tel" name="father_phone" class="form-input" value="<?= htmlspecialchars($family['father_phone'] ?? '') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">Father Status</label>
            <select name="father_status" class="form-input">
                <option value="">Select...</option>
                <option value="alive" <?= ($family['father_status'] ?? '') === 'alive' ? 'selected' : '' ?>>Alive</option>
                <option value="deceased" <?= ($family['father_status'] ?? '') === 'deceased' ? 'selected' : '' ?>>Deceased</option>
            </select>
        </div>
    </div>
    
    <div class="row mb-3">
        <div class="col-md-3">
            <label class="form-label">Mother Name</label>
            <input type="text" name="mother_name" class="form-input" value="<?= htmlspecialchars($family['mother_name'] ?? '') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">Mother's IC Number</label>
            <input type="text" name="mother_ic" class="form-input" value="<?= htmlspecialchars($family['mother_ic'] ?? '') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">Mother's Contact Number</label>
            <input type="tel" name="mother_phone" class="form-input" value="<?= htmlspecialchars($family['mother_phone'] ?? '') ?>">
        </div>
        <div class="col-md-3">
            <label class="form-label">Mother Status</label>
            <select name="mother_status" class="form-input">
                <option value="">Select...</option>
                <option value="alive" <?= ($family['mother_status'] ?? '') === 'alive' ? 'selected' : '' ?>>Alive</option>
                <option value="deceased" <?= ($family['mother_status'] ?? '') === 'deceased' ? 'selected' : '' ?>>Deceased</option>
            </select>
        </div>
    </div>
</div>
                <div style="background: var(--warn-bg); border: 1px solid var(--warn-border); border-radius: 8px; padding: 20px; margin-bottom: 8px;">
                    <h3 style="margin: 0 0 16px; font-size: 1.05rem; color: var(--warn);">&#9742;&#65039; Emergency Contact</h3>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px;">
                        <div>
                            <label class="form-label">Emergency Contact Name</label>
                            <input type="text" name="emergency_name" class="form-input" value="<?= htmlspecialchars($family['emergency_contact_name'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Emergency Contact Number</label>
                            <input type="tel" name="emergency_phone" class="form-input" value="<?= htmlspecialchars($family['emergency_contact_phone'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Relationship</label>
                            <select name="relationship" class="form-input">
                                <option value="">Select...</option>
                                <?php foreach ($relationships as $rel): ?>
                                <option value="<?= $rel ?>" <?= ($family['emergency_contact_relationship'] ?? '') === $rel ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $rel)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-footer">
                    <a href="ems_employment.php" class="back-link" style="font-size: 1rem;">&larr; Previous</a>
                    <button type="submit" class="action-btn clock-in" style="padding: 12px 28px; border-radius: 8px;">Next &rarr;</button>
                </div>
            </form>
        </div>
    </div>
    <script>
        let childIndex = 0;
        const childrenContainer = document.getElementById('childrenContainer');
        const addChildBtn = document.getElementById('addChildBtn');
        const savedChildren = <?= json_encode($children) ?>;
        function addChildRow(child = null) {
            const row = document.createElement('div');
            row.style.cssText = 'display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) 40px; gap: 20px; align-items: end; margin-bottom: 16px;';
            row.innerHTML =
                '<div>' +
                    '<label class="form-label">Child Name</label>' +
                    '<input type="text" name="child_name[]" class="form-input" value="' + (child ? child.child_name : '') + '">' +
                '</div>' +
                '<div>' +
                    '<label class="form-label">IC / Birth Cert No.</label>' +
                    '<input type="text" name="child_ic[]" class="form-input" value="' + (child ? child.child_ic : '') + '">' +
                '</div>' +
                '<div>' +
                    '<label class="form-label">Date of Birth</label>' +
                    '<input type="date" name="child_dob[]" class="form-input" value="' + (child ? child.child_dob : '') + '">' +
                '</div>' +
                '<button type="button" class="removeChildBtn" title="Remove" style="background: var(--danger-bg); color: var(--danger); border: none; border-radius: 6px; height: 46px; width: 40px; cursor: pointer; font-size: 1.1rem;">&times;</button>';
            row.querySelector('.removeChildBtn').addEventListener('click', function() {
                row.remove();
            });
            childrenContainer.appendChild(row);
            childIndex++;
        }
        if (savedChildren.length > 0) {
            savedChildren.forEach(function(child) {
                addChildRow(child);
            });
        } else {
            addChildRow();
        }
        addChildBtn.addEventListener('click', function() {
            addChildRow();
        });
    </script>
</body>
</html>