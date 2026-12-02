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
$stmt = $pdo->prepare('SELECT * FROM employee_education WHERE employee_id = ? ORDER BY id');
$stmt->execute([$employee['id']]);
$education = $stmt->fetchAll();
$educationLevels = ['phd', 'masters', 'degree', 'diploma', 'spm', 'other'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS - Education</title>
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
            <a href="ems_employment.php" class="sticky-tab">Employment</a>
            <a href="ems_family.php" class="sticky-tab">Family</a>
            <a href="ems_education.php" class="sticky-tab active">Education</a>
            <a href="ems_sign.php" class="sticky-tab">eSign & Initial</a>
        </div>
        <div class="panel" style="border-top-left-radius: 0;">
            <div class="panel-header">
                <h2 style="margin: 0;">Education</h2>
            </div>
            <form action="ems_education_action.php" method="POST" style="padding: 30px 24px;">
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
                <div id="educationContainer"></div>
                <button type="button" id="addEducationBtn" class="back-link" style="background: none; border: none; cursor: pointer; font-size: 0.95rem; padding: 0; margin-bottom: 24px;">+ Add Education</button>
                <div>
                    <label class="form-label">Other Qualifications / Certifications</label>
                    <textarea name="other_qualifications" rows="3" class="form-input" placeholder="List any other relevant qualifications..." style="resize: vertical;"><?= htmlspecialchars($employee['other_qualifications'] ?? '') ?></textarea>
                </div>
                <div class="form-footer">
                    <a href="ems_family.php" class="back-link" style="font-size: 1rem;">&larr; Previous</a>
                    <button type="submit" class="action-btn clock-in" style="padding: 12px 28px; border-radius: 8px;">Next: Initial & Sign &rarr;</button>
                </div>
            </form>
        </div>
    </div>
    <script>
        const educationContainer = document.getElementById('educationContainer');
        const addEducationBtn = document.getElementById('addEducationBtn');
        let educationCount = 0;
        const savedEducation = <?= json_encode($education) ?>;
        const educationLevels = <?= json_encode($educationLevels) ?>;
        function addEducationRow(edu = null) {
            educationCount++;
            const box = document.createElement('div');
            box.style.cssText = 'background: var(--surface); border: 1px solid #D3DAE5; border-radius: 8px; padding: 20px; margin-bottom: 20px; position: relative;';
            let levelOptions = '<option value="">Select...</option>';
            educationLevels.forEach(function(level) {
                const labels = {
                    'phd': 'PhD / Doctorate',
                    'masters': 'Master Degree',
                    'degree': 'Bachelor Degree',
                    'diploma': 'Diploma',
                    'spm': 'SPM / O-Level',
                    'other': 'Other'
                };
                const selected = edu && edu.level === level ? 'selected' : '';
                levelOptions += '<option value="' + level + '" ' + selected + '>' + labels[level] + '</option>';
            });
            box.innerHTML =
                '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">' +
                    '<h3 style="margin: 0; font-size: 1.05rem; color: var(--brand);">&#127891; Education Entry</h3>' +
                    '<button type="button" class="removeEducationBtn" title="Remove" style="background: var(--danger-bg); color: var(--danger); border: none; border-radius: 6px; height: 34px; width: 34px; cursor: pointer; font-size: 1.1rem; display: none;">&times;</button>' +
                '</div>' +
                '<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px;">' +
                    '<div>' +
                        '<label class="form-label">Education Level</label>' +
                        '<select name="edu_level[]" class="form-input">' + levelOptions + '</select>' +
                    '</div>' +
                    '<div>' +
                        '<label class="form-label">Field of Study</label>' +
                        '<input type="text" name="field_of_study[]" placeholder="e.g. Computer Science" class="form-input" value="' + (edu ? edu.field_of_study : '') + '">' +
                    '</div>' +
                    '<div>' +
                        '<label class="form-label">Institution / University Name</label>' +
                        '<input type="text" name="institution[]" class="form-input" value="' + (edu ? edu.institution : '') + '">' +
                    '</div>' +
                    '<div>' +
                        '<label class="form-label">Year Graduated</label>' +
                        '<input type="number" name="grad_year[]" min="1970" max="2099" placeholder="e.g. 2022" class="form-input" value="' + (edu ? edu.year_graduated : '') + '">' +
                    '</div>' +
                '</div>';
            box.querySelector('.removeEducationBtn').addEventListener('click', function() {
                box.remove();
                toggleRemoveButtons();
            });
            educationContainer.appendChild(box);
            toggleRemoveButtons();
        }
        function toggleRemoveButtons() {
            const boxes = educationContainer.querySelectorAll('.removeEducationBtn');
            boxes.forEach(function(btn) {
                btn.style.display = boxes.length > 1 ? 'inline-block' : 'none';
            });
        }
        if (savedEducation.length > 0) {
            savedEducation.forEach(function(edu) {
                addEducationRow(edu);
            });
        } else {
            addEducationRow();
        }
        addEducationBtn.addEventListener('click', function() {
            addEducationRow();
        });
    </script>
</body>
</html>


