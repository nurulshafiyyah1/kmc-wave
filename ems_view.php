<?php
ob_start();
require_once 'auth.php';
require_once 'db.php';
require_once 'ems_status.php';
requireLogin();
requireQuickAccess('ems');
date_default_timezone_set('Asia/Kuala_Lumpur');
$pdo = getDB();
$userId = $_SESSION['user_id'];
$stmt = $pdo->prepare('SELECT * FROM employees WHERE user_id = ?');
$stmt->execute([$userId]);
$employee = $stmt->fetch();
error_log('[EMS_VIEW_DEBUG] employee array: ' . print_r($employee, true));
if (!$employee) {
    header('Location: ems_personal.php');
    exit;
}
if (!emsIsSubmitted($employee)) {
    header('Location: ems_personal.php');
    exit;
}

$savedSection = (string) ($_GET['saved'] ?? '');
if ($savedSection !== '' && in_array($savedSection, ['personal', 'employment', 'family', 'education', 'esign'], true)) {
    $stmt = $pdo->prepare('SELECT * FROM employees WHERE user_id = ?');
    $stmt->execute([$userId]);
    $employee = $stmt->fetch();
}
$employeeId = (int) $employee['id'];

$submittedAt = $employee['submitted_at'] ?? null;
$updatedAt = $employee['updated_at'] ?? null;
$isEdited = $submittedAt && $updatedAt && strtotime($updatedAt) > strtotime($submittedAt);
$bannerTimestamp = $isEdited ? $updatedAt : $submittedAt;
$bannerLabel = $isEdited ? 'Form Edited' : 'Form Submitted';
$bannerVerb = $isEdited ? 'Edited' : 'Submitted';

$stmt = $pdo->prepare('SELECT * FROM employee_family WHERE employee_id = ?');
$stmt->execute([$employeeId]);
$family = $stmt->fetch() ?: [];
$stmt = $pdo->prepare('SELECT * FROM employee_children WHERE employee_id = ? ORDER BY id');
$stmt->execute([$employeeId]);
$children = $stmt->fetchAll();
$stmt = $pdo->prepare('SELECT * FROM employee_education WHERE employee_id = ? ORDER BY id');
$stmt->execute([$employeeId]);
$education = $stmt->fetchAll();

$editableSections = ['personal', 'employment', 'family', 'education', 'esign'];
$editParam = (string) ($_GET['edit'] ?? '');
$editSection = in_array($editParam, $editableSections, true) ? $editParam : '';
function sectionIsEditing(string $section, string $editSection): bool
{
    return $editSection === $section;
}
$savedNotice = '';
if (!empty($_SESSION['ems_view_saved'])) {
    $savedNotice = (string) $_SESSION['ems_view_saved'];
    unset($_SESSION['ems_view_saved']);
}
$errorNotice = '';
if (!empty($_SESSION['ems_view_error'])) {
    $errorNotice = (string) $_SESSION['ems_view_error'];
    unset($_SESSION['ems_view_error']);
}
$profilePicSrc = employeeProfilePictureSrc($employee, true);
$hasProfilePic = $profilePicSrc !== '';
$picNotice = $_SESSION['profile_pic_notice'] ?? [];
if ($picNotice) {
    unset($_SESSION['profile_pic_notice']);
}
$genderLabels = ['male' => 'Male', 'female' => 'Female', 'Male' => 'Male', 'Female' => 'Female'];
$citizenshipLabels = ['citizen' => 'Citizen', 'non_citizen' => 'Non-Citizen', 'Citizen' => 'Citizen', 'Non-Citizen' => 'Non-Citizen'];
$employmentTypes = [
    'fulltime' => 'Full-Time',
    'contract' => 'Contract',
    'intern' => 'Intern',
    'Full-Time' => 'Full-Time',
    'Contract' => 'Contract',
    'Intern' => 'Intern'
];
$genderValue = strtolower(trim((string) ($employee['gender'] ?? '')));
$citizenshipValue = strtolower(trim((string) ($employee['citizenship'] ?? '')));
$employmentTypeValue = strtolower(str_replace([' ', '-'], '', trim((string) ($employee['employment_type'] ?? ''))));
$negeriList = [
    'Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Perak', 'Perlis',
    'Pulau Pinang', 'Sabah', 'Sarawak', 'Selangor', 'Terengganu', 'Kuala Lumpur', 'Putrajaya', 'W.P. Labuan'
];
$daerahByNegeri = [
    "Johor" => ["Johor Bahru", "Batu Pahat", "Kluang", "Kota Tinggi", "Kulai", "Mersing", "Muar", "Pontian", "Segamat", "Tangkak"],
    "Kedah" => ["Kota Setar", "Kuala Muda", "Kubang Pasu", "Kulim", "Langkawi", "Pokok Sena", "Pendang", "Yan", "Padang Terap", "Baling", "Sik", "Bandar Baharu"],
    "Kelantan" => ["Kota Bharu", "Pasir Mas", "Tumpat", "Pasir Puteh", "Bachok", "Kuala Krai", "Machang", "Tanah Merah", "Jeli", "Gua Musang", "Lojing"],
    "Melaka" => ["Alor Gajah", "Jasin", "Melaka Tengah"],
    "Negeri Sembilan" => ["Jelebu", "Jempol", "Kuala Pilah", "Port Dickson", "Rembau", "Seremban", "Tampin"],
    "Pahang" => ["Bentong", "Bera", "Cameron Highlands", "Jerantut", "Kuantan", "Lipis", "Maran", "Pekan", "Raub", "Rompin", "Temerloh"],
    "Perak" => ["Bagan Datuk", "Batang Padang", "Hilir Perak", "Kerian", "Kinta", "Kuala Kangsar", "Larut, Matang dan Selama", "Manjung", "Muallim", "Perak Tengah", "Hulu Perak"],
    "Perlis" => ["Arau", "Kangar", "Padang Besar"],
    "Pulau Pinang" => ["Barat Daya", "Seberang Perai Selatan", "Seberang Perai Tengah", "Seberang Perai Utara", "Timur Laut"],
    "Sabah" => ["Beaufort", "Keningau", "Kota Belud", "Kota Kinabalu", "Kudat", "Lahad Datu", "Papar", "Penampang", "Ranau", "Sandakan", "Semporna", "Tawau", "Tuaran"],
    "Sarawak" => ["Bintulu", "Kapit", "Kuching", "Limbang", "Miri", "Mukah", "Sarikei", "Sibu", "Sri Aman", "Samarahan", "Betong"],
    "Selangor" => ["Gombak", "Hulu Langat", "Hulu Selangor", "Klang", "Kuala Langat", "Kuala Selangor", "Petaling", "Sabak Bernam", "Sepang"],
    "Terengganu" => ["Besut", "Dungun", "Hulu Terengganu", "Kemaman", "Kuala Nerus", "Kuala Terengganu", "Marang", "Setiu"],
    "Kuala Lumpur" => ["Kuala Lumpur"],
    "W.P. Labuan" => ["Labuan"],
    "Putrajaya" => ["Putrajaya"]
];
$maritalStatuses = ['single', 'married', 'divorced', 'widowed'];
$parentStatuses = ['alive', 'deceased'];
$relationships = ['brother', 'cousin', 'father', 'mother', 'sister', 'spouse', 'uncle_aunt'];
$educationLevels = [
    'phd' => 'PhD / Doctorate',
    'masters' => 'Master Degree',
    'degree' => 'Bachelor Degree',
    'diploma' => 'Diploma',
    'spm' => 'SPM / O-Level',
    'other' => 'Other'
];
function v($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}
function displayValue($value, $excludeTitleCase = false): string
{
    if ($value === null || $value === '') {
        return '—';
    }
    $str = (string) $value;
    if ($excludeTitleCase) {
        return v(strtolower($str));
    }
    return v(ucwords(strtolower($str)));
}
function previewValue($value, $excludeTitleCase = false): string
{
    return displayValue($value, $excludeTitleCase);
}

function fontFamilyStyle($value): string
{
    $clean = preg_replace('/[^A-Za-z0-9 ,\'_-]/', '', (string) ($value ?? ''));
    return trim($clean) === '' ? '' : 'font-family: ' . htmlspecialchars(trim($clean), ENT_NOQUOTES, 'UTF-8');
}
function renderPreviewRows(array $rows): void
{
    ?>
    <div class="preview-grid">
        <?php foreach ($rows as $row): ?>
            <div class="preview-field<?= !empty($row['full']) ? ' full-width' : '' ?>">
                <span class="preview-label"><?= v($row['label']) ?></span>
                <span class="preview-value<?= empty($row['value']) ? ' empty' : '' ?>"><?= previewValue($row['value'], !empty($row['excludeTitleCase'])) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}
function sectionHeader(string $key, string $icon, string $title, bool $isEditing, bool $editable): void
{
    ?>
    <div class="section-header">
        <h3><?= $icon ?> <?= v($title) ?></h3>
        <div class="section-actions">
            <?php if ($editable): ?>
                <?php if ($isEditing): ?>
                    <a class="edit-link" href="ems_view.php#<?= $key ?>">View</a>
                <?php else: ?>
                    <a class="edit-link" href="ems_view.php?edit=<?= $key ?>#<?= $key ?>">Edit</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
function editFooter(string $key, string $label): void
{
    ?>
    <div class="form-footer">
        <a href="ems_view.php#<?= $key ?>" class="back-link">Cancel</a>
        <button type="submit" class="action-btn" style="padding: 12px 28px; border-radius: 8px;">Save <?= v($label) ?></button>
    </div>
    <?php
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS - View &amp; Edit</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <link rel="stylesheet" href="css/ems.css?v=<?= time() ?>">
    <style>
        .submitted-banner {
            background: var(--ok-bg);
            border: 1px solid var(--ok-border);
            border-radius: 8px;
            padding: 16px 24px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 16px;
            color: var(--ok-hover);
        }
        .submitted-banner .icon { font-size: 1.5rem; }
        .submitted-banner .text { flex: 1; }
        .submitted-banner .text strong { font-size: 1.1rem; display: block; margin-bottom: 4px; }
        .submitted-banner .text small { opacity: 0.8; }
        .preview-section {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 24px;
            margin-bottom: 24px;
        }
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin: 0 0 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid var(--border);
        }
        .section-header h3 { margin: 0; font-size: 1.1rem; color: var(--text); }
        .section-actions { display: flex; gap: 14px; align-items: center; }
        .edit-link { font-size: 0.85rem; color: var(--primary); text-decoration: none; font-weight: 600; }
        .edit-link:hover { text-decoration: underline; }
        .preview-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; }
        .preview-field { display: flex; flex-direction: column; gap: 4px; }
        .preview-field.full-width { grid-column: 1 / -1; }
        .preview-label {
            font-size: 0.75rem; font-weight: 600; color: var(--muted);
            text-transform: uppercase; letter-spacing: 0.5px;
        }
        .preview-value {
            font-size: 0.95rem; color: var(--text); background: #fff;
            border: 1px solid var(--border); border-radius: 8px; padding: 10px 12px;
            min-height: 44px; display: flex; align-items: center; overflow-wrap: anywhere;
        }
        .preview-value.empty { color: var(--muted); font-style: italic; }
        .edit-form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 18px; }
        .edit-form-grid .span-all { grid-column: 1 / -1; }
        .children-list, .education-list { display: flex; flex-direction: column; gap: 12px; }
        .child-card, .edu-card { background: #fff; border: 1px solid var(--border); border-radius: 8px; padding: 16px; }
        .card-header { font-weight: 600; color: var(--text); margin-bottom: 12px; font-size: 0.9rem; }
        .signature-box { display: flex; flex-wrap: wrap; align-items: center; gap: 30px; }
        .signature {
            min-width: 280px; min-height: 130px; display: grid; place-items: center;
            background: #fff; border: 2px solid var(--brand-accent); border-radius: 6px; padding: 12px;
        }
        .signature img { max-width: 100%; max-height: 100px; }
        .initials-preview {
            font-family: 'Brush Script MT', 'Segoe Script', cursive;
            font-size: 2rem; color: var(--text); border: 2px solid var(--brand-accent);
            border-radius: 6px; padding: 12px 24px; background: #fff; display: inline-block;
        }
        .empty { color: var(--muted); font-style: italic; }
        .terms-box {
            margin-top: 24px; padding: 20px; background: var(--surface);
            border: 1px solid var(--border); border-radius: 8px;
        }
        .terms-box.invalid { border-color: var(--danger); background: var(--danger-bg); }
        .terms-heading { font-weight: 700; color: var(--text); margin-bottom: 6px; }
        .terms-intro { margin: 0 0 12px; font-size: 0.88rem; color: var(--muted); }
        .terms-list { margin: 0 0 16px; padding-left: 20px; font-size: 0.88rem; color: var(--text); }
        .terms-list li { margin-bottom: 8px; }
        .terms-check { display: flex; gap: 10px; align-items: flex-start; font-size: 0.9rem; color: var(--text); cursor: pointer; }
        .terms-check input { width: 18px; height: 18px; margin-top: 2px; flex-shrink: 0; cursor: pointer; }
        .terms-error { margin: 10px 0 0; font-size: 0.85rem; color: var(--danger); font-weight: 600; }
        .form-footer {
            display: flex; justify-content: space-between; align-items: center;
            margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border);
        }
        .action-btn {
            padding: 12px 28px; border-radius: 8px; font-weight: 600;
            text-decoration: none; display: inline-block; border: none; cursor: pointer; font-size: 1rem;
        }
        .back-link { color: var(--muted); text-decoration: none; font-weight: 500; }
        .back-link:hover { color: var(--text); }
        .notice {
            margin-bottom: 20px; padding: 14px 20px; border-radius: 8px; font-weight: 500;
        }
        .notice-ok { background: var(--ok-bg); border: 1px solid var(--ok-border); color: var(--ok-hover); }
        .notice-err { background: var(--danger-bg); border: 1px solid var(--danger-border); color: var(--danger); }
        @media print {
            .form-footer, .topbar, .edit-link, .submitted-banner, .notice, .profile-pic-actions, .profile-photo-card, .photo-hint { display: none !important; }
            .page { max-width: 100% !important; }
            .preview-section { break-inside: avoid; }
        }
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
        <div class="submitted-banner">
            <span class="icon">✓</span>
            <div class="text">
                <strong><?= v($bannerLabel) ?></strong>
                <small><?= $bannerVerb ?> on <?= $bannerTimestamp ? date('d M Y, h:i A', strtotime($bannerTimestamp)) : 'Unknown' ?>. This form is closed &mdash; you can view your information, or edit a section and save your changes straight away.</small>
            </div>
        </div>
        <?php if ($savedNotice !== ''): ?>
            <div class="notice notice-ok"><?= v($savedNotice) ?> updated successfully.</div>
        <?php endif; ?>
        <?php if ($errorNotice !== ''): ?>
            <div class="notice notice-err"><?= v($errorNotice) ?></div>
        <?php endif; ?>

        <div class="preview-section" id="personal">
            <?php sectionHeader('personal', '&#128100;', 'Personal Information', sectionIsEditing('personal', $editSection), true); ?>
            <?php if (sectionIsEditing('personal', $editSection)): ?>
                <!-- Profile Photo -->
                <div class="profile-photo-card">
                    <?php if (!empty($picNotice) && is_array($picNotice)): ?>
                        <div class="pic-notice pic-notice-<?= $picNotice['type'] ?>">
                            <?= v($picNotice['message'] ?? '') ?>
                        </div>
                    <?php endif; ?>
                    <div class="profile-pic-row">
                        <div class="profile-pic-frame" id="profilePicFrame">
                            <img id="profilePicImg" src="<?= $hasProfilePic ? $profilePicSrc : '' ?>" alt="Profile photo" class="profile-pic-img" style="<?= $hasProfilePic ? '' : 'display:none;' ?>">
                            <span id="profilePicPlaceholder" class="profile-pic-placeholder" style="<?= $hasProfilePic ? 'display:none;' : '' ?>">No photo</span>
                        </div>
                        <div class="profile-pic-controls">
                            <form id="profilePictureForm" action="profile_picture_action.php" method="POST" enctype="multipart/form-data">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="upload">
                                <input type="hidden" name="return" value="ems_view.php">
                                <input type="file" id="profilePictureInput" name="profile_picture" accept="image/*" style="display:none;">
                            </form>
                            <div class="profile-pic-actions">
                                <button type="button" id="choosePhotoBtn" class="action-btn" style="font-size:0.85rem; padding:8px 18px; border-radius:6px;"><?= $hasProfilePic ? 'Change Photo' : 'Choose Photo' ?></button>
                                <?php if ($hasProfilePic): ?>
                                    <form id="removePhotoForm" action="profile_picture_action.php" method="POST" style="display:inline;">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="remove">
                                        <input type="hidden" name="return" value="ems_view.php">
                                        <button type="submit" class="remove-pic-btn" onclick="return confirm('Remove this photo?');">Remove</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                            <div class="photo-hint">JPG, PNG, GIF, WebP or HEIC. Maximum file size: 2&nbsp;MB.</div>
                        </div>
                    </div>
                    <form action="ems_view_action.php" method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="section" value="personal">
                    <div class="edit-form-grid">
                        <div>
                            <label class="form-label">Full Name</label>
                            <input type="text" name="name" required class="form-input" value="<?= v($employee['full_name'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">IC Number</label>
                            <input type="text" name="ic_number" required class="form-input" value="<?= v($employee['ic_number'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Date of Birth</label>
                            <input type="date" name="dob" class="form-input" value="<?= v($employee['dob'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Gender</label>
                            <select name="gender" class="form-input">
                                <option value="">Select...</option>
                                <option value="male" <?= $genderValue === 'male' ? 'selected' : '' ?>>Male</option>
                                <option value="female" <?= $genderValue === 'female' ? 'selected' : '' ?>>Female</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Phone Number</label>
                            <input type="tel" name="phone" class="form-input" value="<?= v($employee['phone'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Email Address</label>
                            <input type="email" name="email" class="form-input" value="<?= v($employee['email'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Citizenship</label>
                            <select name="citizenship" class="form-input">
                                <option value="">Select...</option>
                                <option value="citizen" <?= $citizenshipValue === 'citizen' ? 'selected' : '' ?>>Citizen</option>
                                <option value="non_citizen" <?= $citizenshipValue === 'non_citizen' ? 'selected' : '' ?>>Non-Citizen</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Nationality</label>
                            <input type="text" name="nationality" placeholder="e.g. Malaysian" class="form-input" value="<?= v($employee['nationality'] ?? '') ?>">
                        </div>
                        <div class="span-all">
                            <label class="form-label">Home Address</label>
                            <textarea name="address" rows="3" class="form-input" style="resize: vertical;"><?= v($employee['address'] ?? '') ?></textarea>
                        </div>
                        <div>
                            <label class="form-label">Postcode</label>
                            <input type="text" name="postcode" inputmode="numeric" pattern="[0-9]{5}" maxlength="5" placeholder="e.g. 05100" class="form-input" value="<?= v($employee['postcode'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">State</label>
                            <select name="negeri" id="negeriSelect" class="form-input">
                                <option value="">Select...</option>
                                <?php foreach ($negeriList as $state): ?>
                                    <option value="<?= v($state) ?>" <?= ($employee['negeri'] ?? '') === $state ? 'selected' : '' ?>><?= v($state) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">District</label>
                            <select name="daerah" id="daerahSelect" class="form-input">
                                <option value="">Select state first...</option>
                            </select>
                        </div>
                    </div>
                    <?php editFooter('personal', 'Personal Information'); ?>
                </form>
            <?php else: ?>
                <?php if ($hasProfilePic): ?>
                    <div class="profile-pic-row" style="margin-bottom: 20px;">
                        <div class="profile-pic-frame">
                            <img src="<?= $profilePicSrc ?>" alt="Profile photo" class="profile-pic-img">
                        </div>
                    </div>
                <?php endif; ?>
                <?php renderPreviewRows([
                    ['label' => 'Full Name', 'value' => $employee['full_name'] ?? ''],
                    ['label' => 'IC Number', 'value' => $employee['ic_number'] ?? ''],
                    ['label' => 'Date of Birth', 'value' => ($employee['dob'] ?? '') ? date('d M Y', strtotime($employee['dob'] ?? '')) : ''],
                    ['label' => 'Gender', 'value' => ($employee['gender'] ?? '') ? ($genderLabels[$employee['gender']] ?? $employee['gender']) : ''],
                    ['label' => 'Phone Number', 'value' => $employee['phone'] ?? ''],
                    ['label' => 'Email Address', 'value' => $employee['email'] ?? '', 'excludeTitleCase' => true],
                    ['label' => 'Citizenship', 'value' => ($employee['citizenship'] ?? '') ? ($citizenshipLabels[$employee['citizenship']] ?? $employee['citizenship']) : ''],
                    ['label' => 'Nationality', 'value' => $employee['nationality'] ?? ''],
                    ['label' => 'Home Address', 'value' => $employee['address'] ?? '', 'full' => true],
                    ['label' => 'Postcode', 'value' => $employee['postcode'] ?? ''],
                    ['label' => 'State', 'value' => $employee['negeri'] ?? ''],
                    ['label' => 'District', 'value' => $employee['daerah'] ?? '']
                ]); ?>
            <?php endif; ?>
        </div>

        <div class="preview-section" id="employment">
            <?php sectionHeader('employment', '&#128188;', 'Employment Details', sectionIsEditing('employment', $editSection), true); ?>
            <?php if (sectionIsEditing('employment', $editSection)): ?>
                <form action="ems_view_action.php" method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="section" value="employment">
                    <div class="edit-form-grid">
                        <div>
                            <label class="form-label">Entry Number (Staff ID)</label>
                            <input type="text" name="entry_number" required class="form-input" value="<?= v($employee['staff_id'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Department</label>
                            <input type="text" name="department" required class="form-input" value="<?= v($employee['department'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Job Position</label>
                            <input type="text" name="position" class="form-input" value="<?= v($employee['position'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Start Date Working</label>
                            <input type="date" name="start_date" class="form-input" value="<?= v($employee['start_date'] ?? '') ?>">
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
                            <input type="text" name="work_location" class="form-input" value="<?= v($employee['work_location'] ?? '') ?>">
                        </div>
                    </div>
                    <?php editFooter('employment', 'Employment Details'); ?>
                </form>
            <?php else: ?>
                <?php renderPreviewRows([
                    ['label' => 'Entry Number (Staff ID)', 'value' => $employee['staff_id'] ?? ''],
                    ['label' => 'Department', 'value' => $employee['department'] ?? ''],
                    ['label' => 'Job Position', 'value' => $employee['position'] ?? ''],
                    ['label' => 'Start Date Working', 'value' => ($employee['start_date'] ?? '') ? date('d M Y', strtotime($employee['start_date'] ?? '')) : ''],
                    ['label' => 'Employment Type', 'value' => ($employee['employment_type'] ?? '') ? ($employmentTypes[$employee['employment_type']] ?? $employee['employment_type']) : ''],
                    ['label' => 'Work Location', 'value' => $employee['work_location'] ?? '']
                ]); ?>
            <?php endif; ?>
        </div>

        <div class="preview-section" id="family">
            <?php sectionHeader('family', '&#128106;', 'Family Information', sectionIsEditing('family', $editSection), true); ?>
            <?php if (sectionIsEditing('family', $editSection)): ?>
                <form action="ems_view_action.php" method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="section" value="family">
                    <div class="edit-form-grid">
                        <div>
                            <label class="form-label">Marital Status</label>
                            <select name="marital_status" class="form-input">
                                <option value="">Select...</option>
                                <?php foreach ($maritalStatuses as $status): ?>
                                    <option value="<?= v($status) ?>" <?= ($family['marital_status'] ?? '') === $status ? 'selected' : '' ?>><?= ucfirst($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <h4 style="margin: 22px 0 14px; color: var(--text);">&#128141; Spouse Information <span style="font-weight: 400; font-size: 0.8rem; color: var(--muted);">(leave blank if N/A)</span></h4>
                    <div class="edit-form-grid">
                        <div>
                            <label class="form-label">Spouse Name</label>
                            <input type="text" name="spouse_name" class="form-input" value="<?= v($family['spouse_name'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Spouse IC Number</label>
                            <input type="text" name="spouse_ic" class="form-input" value="<?= v($family['spouse_ic'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Spouse Occupation</label>
                            <input type="text" name="spouse_occupation" class="form-input" value="<?= v($family['spouse_occupation'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Spouse Workplace Name</label>
                            <input type="text" name="spouse_workplace" class="form-input" value="<?= v($family['spouse_workplace'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Spouse Contact Number</label>
                            <input type="tel" name="spouse_phone" class="form-input" value="<?= v($family['spouse_phone'] ?? '') ?>">
                        </div>
                    </div>
                    <h4 style="margin: 22px 0 14px; color: var(--text);">&#128118; Children Information</h4>
                    <div id="childrenContainer" class="children-list"></div>
                    <button type="button" id="addChildBtn" class="back-link" style="background: none; border: none; cursor: pointer; font-size: 0.95rem; padding: 0; margin-top: 10px;">+ Add Child</button>
                    <h4 style="margin: 22px 0 14px; color: var(--text);">&#128106; Parents Information</h4>
                    <div class="edit-form-grid">
                        <div>
                            <label class="form-label">Father's Name</label>
                            <input type="text" name="father_name" class="form-input" value="<?= v($family['father_name'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Father's IC Number</label>
                            <input type="text" name="father_ic" class="form-input" value="<?= v($family['father_ic'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Father's Status</label>
                            <select name="father_status" class="form-input">
                                <option value="">Select...</option>
                                <option value="alive" <?= ($family['father_status'] ?? '') === 'alive' ? 'selected' : '' ?>>Alive</option>
                                <option value="deceased" <?= ($family['father_status'] ?? '') === 'deceased' ? 'selected' : '' ?>>Deceased</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Father's Contact Number</label>
                            <input type="tel" name="father_phone" class="form-input" value="<?= v($family['father_phone'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Mother's Name</label>
                            <input type="text" name="mother_name" class="form-input" value="<?= v($family['mother_name'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Mother's IC Number</label>
                            <input type="text" name="mother_ic" class="form-input" value="<?= v($family['mother_ic'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Mother's Status</label>
                            <select name="mother_status" class="form-input">
                                <option value="">Select...</option>
                                <option value="alive" <?= ($family['mother_status'] ?? '') === 'alive' ? 'selected' : '' ?>>Alive</option>
                                <option value="deceased" <?= ($family['mother_status'] ?? '') === 'deceased' ? 'selected' : '' ?>>Deceased</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Mother's Contact Number</label>
                            <input type="tel" name="mother_phone" class="form-input" value="<?= v($family['mother_phone'] ?? '') ?>">
                        </div>
                    </div>
                    <h4 style="margin: 22px 0 14px; color: var(--text);">&#9742;&#65039; Emergency Contact</h4>
                    <div class="edit-form-grid">
                        <div>
                            <label class="form-label">Emergency Contact Name</label>
                            <input type="text" name="emergency_name" class="form-input" value="<?= v($family['emergency_contact_name'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Emergency Contact Number</label>
                            <input type="tel" name="emergency_phone" class="form-input" value="<?= v($family['emergency_contact_phone'] ?? '') ?>">
                        </div>
                        <div>
                            <label class="form-label">Relationship</label>
                            <select name="relationship" class="form-input">
                                <option value="">Select...</option>
                                <?php foreach ($relationships as $rel): ?>
                                    <option value="<?= v($rel) ?>" <?= ($family['emergency_contact_relationship'] ?? '') === $rel ? 'selected' : '' ?>><?= ucfirst(str_replace('_', ' ', $rel)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <?php editFooter('family', 'Family Information'); ?>
                </form>
            <?php else: ?>
                <?php renderPreviewRows([
                    ['label' => 'Marital Status', 'value' => ($family['marital_status'] ?? '') ? ucfirst($family['marital_status']) : '']
                ]); ?>
                <?php if (!empty($family) && ($family['spouse_name'] || $family['spouse_ic'] || $family['spouse_phone'])): ?>
                    <h4 style="margin: 22px 0 14px; color: var(--text);">&#128141; Spouse Information</h4>
                    <?php renderPreviewRows([
                        ['label' => 'Spouse Name', 'value' => $family['spouse_name'] ?? ''],
                        ['label' => 'Spouse IC Number', 'value' => $family['spouse_ic'] ?? ''],
                        ['label' => 'Spouse Occupation', 'value' => $family['spouse_occupation'] ?? ''],
                        ['label' => 'Spouse Workplace', 'value' => $family['spouse_workplace'] ?? ''],
                        ['label' => 'Spouse Contact Number', 'value' => $family['spouse_phone'] ?? '']
                    ]); ?>
                <?php endif; ?>
                <?php if (!empty($children)): ?>
                    <h4 style="margin: 22px 0 14px; color: var(--text);">&#128118; Children Information</h4>
                    <div class="children-list">
                        <?php foreach ($children as $index => $child): ?>
                            <div class="child-card">
                                <div class="card-header">Child #<?= $index + 1 ?></div>
                                <?php renderPreviewRows([
                                    ['label' => 'Name', 'value' => $child['child_name'] ?? ''],
                                    ['label' => 'IC / Birth Cert No.', 'value' => $child['child_ic'] ?? ''],
                                    ['label' => 'Date of Birth', 'value' => !empty($child['child_dob']) ? date('d M Y', strtotime($child['child_dob'])) : '']
                                ]); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($family) && ($family['father_name'] || $family['mother_name'])): ?>
                    <h4 style="margin: 22px 0 14px; color: var(--text);">&#128106; Parents Information</h4>
                    <?php renderPreviewRows([
                        ['label' => "Father's Name", 'value' => $family['father_name'] ?? ''],
                        ['label' => "Father's IC Number", 'value' => $family['father_ic'] ?? ''],
                        ['label' => "Father's Status", 'value' => ($family['father_status'] ?? '') ? ucfirst($family['father_status']) : ''],
                        ['label' => "Father's Contact Number", 'value' => $family['father_phone'] ?? ''],
                        ['label' => "Mother's Name", 'value' => $family['mother_name'] ?? ''],
                        ['label' => "Mother's IC Number", 'value' => $family['mother_ic'] ?? ''],
                        ['label' => "Mother's Status", 'value' => ($family['mother_status'] ?? '') ? ucfirst($family['mother_status']) : ''],
                        ['label' => "Mother's Contact Number", 'value' => $family['mother_phone'] ?? '']
                    ]); ?>
                <?php endif; ?>
                <?php if (!empty($family) && ($family['emergency_contact_name'] || $family['emergency_contact_phone'])): ?>
                    <h4 style="margin: 22px 0 14px; color: var(--text);">&#9742;&#65039; Emergency Contact</h4>
                    <?php renderPreviewRows([
                        ['label' => 'Name', 'value' => $family['emergency_contact_name'] ?? ''],
                        ['label' => 'Phone Number', 'value' => $family['emergency_contact_phone'] ?? ''],
                        ['label' => 'Relationship', 'value' => ($family['emergency_contact_relationship'] ?? '') ? ucfirst(str_replace('_', ' ', $family['emergency_contact_relationship'])) : '']
                    ]); ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="preview-section" id="education">
            <?php sectionHeader('education', '&#127891;', 'Education', sectionIsEditing('education', $editSection), true); ?>
            <?php if (sectionIsEditing('education', $editSection)): ?>
                <form action="ems_view_action.php" method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="section" value="education">
                    <div id="educationContainer" class="education-list"></div>
                    <button type="button" id="addEducationBtn" class="back-link" style="background: none; border: none; cursor: pointer; font-size: 0.95rem; padding: 0; margin-top: 10px;">+ Add Education Entry</button>
                    <h4 style="margin: 22px 0 14px; color: var(--text);">&#128214; Other Qualifications / Certifications</h4>
                    <textarea name="other_qualifications" rows="3" class="form-input" placeholder="List any other relevant qualifications..." style="resize: vertical;"><?= v($employee['other_qualifications'] ?? '') ?></textarea>
                    <?php editFooter('education', 'Education'); ?>
                </form>
            <?php else: ?>
                <?php if (!empty($education)): ?>
                    <div class="education-list">
                        <?php foreach ($education as $index => $edu): ?>
                            <div class="edu-card">
                                <div class="card-header">Education Entry #<?= $index + 1 ?></div>
                                <?php renderPreviewRows([
                                    ['label' => 'Level', 'value' => $edu['level'] ?? '' ? ($educationLevels[$edu['level']] ?? $edu['level']) : ''],
                                    ['label' => 'Field of Study', 'value' => $edu['field_of_study'] ?? ''],
                                    ['label' => 'Institution', 'value' => $edu['institution'] ?? ''],
                                    ['label' => 'Year Graduated', 'value' => $edu['year_graduated'] ?? '']
                                ]); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="empty">No education records added</p>
                <?php endif; ?>
                <?php if (!empty($employee['other_qualifications'])): ?>
                    <h4 style="margin: 22px 0 14px; color: var(--text);">&#128214; Other Qualifications / Certifications</h4>
                    <div class="preview-value" style="white-space: pre-wrap;"><?= v($employee['other_qualifications']) ?></div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="preview-section" id="esign">
            <?php sectionHeader('esign', '&#9997;&#65039;', 'eSign & Initial', sectionIsEditing('esign', $editSection), true); ?>
            <?php if (sectionIsEditing('esign', $editSection)): ?>
                <form id="signForm" action="ems_view_action.php" method="POST">
                    <?= csrfField() ?>
                    <input type="hidden" name="section" value="esign">
<div class="edit-form-grid">
                            <div>
                                <label class="form-label">Full Name</label>
                                <input type="text" name="full_name" required placeholder="e.g. Ali Ahmad" class="form-input" value="<?= v($employee['full_name'] ?? '') ?>">
                            </div>
                            <div>
                                <label class="form-label">Initials</label>
                                <input type="text" name="initials" id="initialsInput" required maxlength="10" placeholder="e.g. AA" class="form-input" value="<?= v($employee['initials_text'] ?? '') ?>">
                            </div>
                            <div>
                                <label class="form-label">Date Signed</label>
                                <input type="date" name="sign_date" required class="form-input" value="<?= v($employee['sign_date'] ?? date('Y-m-d')) ?>">
                            </div>
                        </div>
                    <div style="margin: 22px 0 8px; display: flex; justify-content: space-between; align-items: center;">
                        <label class="form-label" style="margin-bottom: 0;">Signature</label>
                        <button type="button" id="clearSignatureBtn" style="background: none; border: 1px solid var(--border); border-radius: 8px; padding: 6px 14px; font-size: 0.85rem; color: var(--text); cursor: pointer;">Clear &amp; Redo</button>
                    </div>
                    <div style="border: 1px solid var(--border); border-radius: 8px; background: var(--surface); padding: 8px;">
                        <canvas id="signatureCanvas" width="900" height="220" style="width: 100%; height: 200px; display: block; background: #fff; border-radius: 8px; cursor: crosshair; touch-action: none;"></canvas>
                    </div>
                    <div id="signatureHint" style="font-size: 0.8rem; color: var(--muted); margin-top: 6px;">Draw your signature above using your mouse, stylus, or finger.</div>
                    <input type="hidden" name="signature_data" id="signatureData">
                    <input type="hidden" name="initials_font" id="initialsFontInput" value="<?= v($employee['initials_font'] ?? "'Brush Script MT', 'Segoe Script', cursive") ?>">
                    <div id="signaturePreviewWrap" style="display: none; margin-top: 18px;">
                        <label class="form-label">Preview</label>
                        <div style="border: 1px solid var(--border); border-radius: 8px; background: #fff; padding: 20px; display: flex; gap: 20px; flex-wrap: wrap; align-items: flex-start;">
                            <div id="signaturePreviewBox" style="display: none; flex: 2; min-width: 240px;">
                                <div style="border: 2px solid var(--primary); border-radius: 6px; padding: 12px 18px 8px; display: inline-block; max-width: 100%; box-sizing: border-box;">
                                    <img id="signaturePreviewImg" alt="Your signature" style="display: block; max-height: 70px; max-width: 100%;">
                                    <div id="previewRefCode" style="font-size: 0.62rem; color: var(--muted); margin-top: 4px; letter-spacing: 0.5px;"></div>
                                </div>
                            </div>
                            <div id="initialsPreviewBox" style="display: none; flex: 1; min-width: 160px;">
                                <div style="border: 2px solid var(--primary); border-radius: 6px; padding: 12px 18px 10px; box-sizing: border-box; text-align: center;">
                                    <div style="font-size: 0.72rem; font-weight: 700; color: var(--text); margin-bottom: 4px; text-align: left;">DS</div>
                                    <div id="previewInitials" style="font-family: 'Brush Script MT', 'Segoe Script', cursive; font-size: 1.9rem; color: var(--text); line-height: 1;"></div>
                                </div>
                                <div style="text-align: center; margin-top: 8px;">
                                    <button type="button" id="changeStyleBtn" style="background: none; border: none; color: var(--primary); font-size: 0.8rem; font-weight: 600; cursor: pointer; padding: 0;">Change Style</button>
                                </div>
                                <div id="fontStylePicker" style="display: none; margin-top: 10px; border: 1px solid var(--border); border-radius: 6px; padding: 10px; background: var(--surface);">
                                    <div style="font-size: 0.72rem; color: var(--muted); margin-bottom: 8px;">Choose a style:</div>
                                    <div style="display: flex; flex-direction: column; gap: 6px;">
                                        <button type="button" class="fontStyleOption" data-font="'Brush Script MT', 'Segoe Script', cursive" style="text-align: left; padding: 8px 10px; border: 1px solid var(--border); border-radius: 8px; background: #fff; cursor: pointer;">
                                            <span class="fontStyleSample" style="font-family: 'Brush Script MT', 'Segoe Script', cursive; font-size: 1.3rem;">Style 1</span>
                                        </button>
                                        <button type="button" class="fontStyleOption" data-font="'Lucida Handwriting', 'Segoe Script', cursive" style="text-align: left; padding: 8px 10px; border: 1px solid var(--border); border-radius: 8px; background: #fff; cursor: pointer;">
                                            <span class="fontStyleSample" style="font-family: 'Lucida Handwriting', 'Segoe Script', cursive; font-size: 1.3rem;">Style 2</span>
                                        </button>
                                        <button type="button" class="fontStyleOption" data-font="'Segoe Script', cursive" style="text-align: left; padding: 8px 10px; border: 1px solid var(--border); border-radius: 8px; background: #fff; cursor: pointer;">
                                            <span class="fontStyleSample" style="font-family: 'Segoe Script', cursive; font-size: 1.3rem;">Style 3</span>
                                        </button>
                                        <button type="button" class="fontStyleOption" data-font="Georgia, 'Times New Roman', serif" data-italic="true" style="text-align: left; padding: 8px 10px; border: 1px solid var(--border); border-radius: 8px; background: #fff; cursor: pointer;">
                                            <span class="fontStyleSample" style="font-family: Georgia, 'Times New Roman', serif; font-style: italic; font-size: 1.3rem;">Style 4</span>
                                        </button>
                                        <button type="button" class="fontStyleOption" data-font="'Comic Sans MS', 'Comic Sans', cursive" style="text-align: left; padding: 8px 10px; border: 1px solid var(--border); border-radius: 8px; background: #fff; cursor: pointer;">
                                            <span class="fontStyleSample" style="font-family: 'Comic Sans MS', 'Comic Sans', cursive; font-size: 1.3rem;">Style 5</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="terms-box" id="termsBox">
                        <div class="terms-heading">&#9888; Terms &amp; Conditions</div>
                        <p class="terms-intro">Please read and accept the following before signing. You must tick the box to continue.</p>
                        <ul class="terms-list">
                            <?php foreach (emsTermsStatements() as $statement): ?>
                                <li><?= htmlspecialchars($statement, ENT_QUOTES, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <label class="terms-check" for="terms">
                            <input type="checkbox" id="terms" name="agree" value="1" required>
                            <span>I have read, understood and <strong>agree to the Terms &amp; Conditions</strong> above, and I consent to my e-signature and initials being used in formal matters.</span>
                        </label>
                        <p class="terms-error" id="termsError" hidden>You must tick the Terms &amp; Conditions box before you can continue.</p>
                    </div>
                    <?php editFooter('esign', 'eSign & Initial'); ?>
                </form>
            <?php else: ?>
                <?php renderPreviewRows([
                    ['label' => 'Full Name', 'value' => $employee['full_name'] ?? ''],
                    ['label' => 'Initials', 'value' => $employee['initials_text'] ?? ''],
                    ['label' => 'Date Signed', 'value' => $employee['sign_date'] ?? ''],
                    ['label' => 'Terms & Conditions accepted', 'value' => !empty($employee['terms_agreed_at'])
                        ? 'Yes - on ' . date('d M Y, h:i A', strtotime($employee['terms_agreed_at']))
                        : 'Not recorded']
                ]); ?>
                <div class="signature-box" style="margin-top: 20px;">
                    <div>
                        <div style="font-weight: 600; color: var(--text); margin-bottom: 12px;">Signature</div>
                        <?php if (!empty($employee['esign_data'])): ?>
                            <div class="signature">
                                <img src="<?= v($employee['esign_data']) ?>" alt="Employee signature">
                            </div>
                            <?php if (!empty($employee['signature_ref'])): ?>
                                <div style="font-size: 0.7rem; color: var(--muted); margin-top: 8px;">Ref: <?= v($employee['signature_ref']) ?></div>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="empty">No signature provided</span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div style="font-weight: 600; color: var(--text); margin-bottom: 12px;">Initials</div>
                        <?php if (!empty($employee['initials_text'])): ?>
                            <div class="initials-preview" style="<?= fontFamilyStyle($employee['initials_font'] ?? '') ?>"><?= v($employee['initials_text']) ?></div>
                        <?php else: ?>
                            <span class="empty">No initials provided</span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <script>
        const DAERAH_BY_NEGERI = <?= json_encode($daerahByNegeri) ?>;
        const savedDaerah = <?= json_encode($employee['daerah'] ?? '') ?>;
        const savedChildren = <?= json_encode($children) ?>;
        const savedEducation = <?= json_encode($education) ?>;
        const educationLevels = <?= json_encode($educationLevels) ?>;

        const negeriSelect = document.getElementById('negeriSelect');
        const daerahSelect = document.getElementById('daerahSelect');
        if (negeriSelect && daerahSelect) {
            function populateDaerah(selected) {
                const list = DAERAH_BY_NEGERI[negeriSelect.value] || [];
                daerahSelect.innerHTML = '';
                if (!negeriSelect.value) {
                    daerahSelect.innerHTML = '<option value="">Select state first...</option>';
                    return;
                }
                const blank = document.createElement('option');
                blank.value = '';
                blank.textContent = 'Select...';
                daerahSelect.appendChild(blank);
                list.forEach(function(name) {
                    const option = document.createElement('option');
                    option.value = name;
                    option.textContent = name;
                    if (name === selected) option.selected = true;
                    daerahSelect.appendChild(option);
                });
            }
            negeriSelect.addEventListener('change', function() { populateDaerah(); });
            if (negeriSelect.value) populateDaerah(savedDaerah);
        }

        const childrenContainer = document.getElementById('childrenContainer');
        const addChildBtn = document.getElementById('addChildBtn');
        function esc(value) {
            const div = document.createElement('div');
            div.textContent = value == null ? '' : value;
            return div.innerHTML;
        }
        if (childrenContainer && addChildBtn) {
            function addChildRow(child) {
                const row = document.createElement('div');
                row.className = 'child-card';
                row.innerHTML =
                    '<div class="edit-form-grid">' +
                        '<div><label class="form-label">Child Name</label>' +
                        '<input type="text" name="child_name[]" class="form-input" value="' + esc(child ? child.child_name : '') + '"></div>' +
                        '<div><label class="form-label">IC / Birth Cert No.</label>' +
                        '<input type="text" name="child_ic[]" class="form-input" value="' + esc(child ? child.child_ic : '') + '"></div>' +
                        '<div><label class="form-label">Date of Birth</label>' +
                        '<input type="date" name="child_dob[]" class="form-input" value="' + esc(child ? child.child_dob : '') + '"></div>' +
                    '</div>' +
                    '<button type="button" class="removeChildBtn" style="margin-top: 10px; background: var(--danger-bg); color: var(--danger); border: none; border-radius: 6px; padding: 8px 14px; cursor: pointer;">Remove</button>';
                row.querySelector('.removeChildBtn').addEventListener('click', function() { row.remove(); });
                childrenContainer.appendChild(row);
            }
            if (savedChildren.length > 0) {
                savedChildren.forEach(function(child) { addChildRow(child); });
            } else {
                addChildRow(null);
            }
            addChildBtn.addEventListener('click', function() { addChildRow(null); });
        }

        const educationContainer = document.getElementById('educationContainer');
        const addEducationBtn = document.getElementById('addEducationBtn');
        if (educationContainer && addEducationBtn) {
            function addEducationRow(edu) {
                let options = '<option value="">Select...</option>';
                Object.keys(educationLevels).forEach(function(key) {
                    const selected = edu && edu.level === key ? ' selected' : '';
                    options += '<option value="' + key + '"' + selected + '>' + educationLevels[key] + '</option>';
                });
                const box = document.createElement('div');
                box.className = 'edu-card';
                box.innerHTML =
                    '<div class="edit-form-grid">' +
                        '<div><label class="form-label">Education Level</label>' +
                        '<select name="edu_level[]" class="form-input">' + options + '</select></div>' +
                        '<div><label class="form-label">Field of Study</label>' +
                        '<input type="text" name="field_of_study[]" class="form-input" placeholder="e.g. Computer Science" value="' + esc(edu ? edu.field_of_study : '') + '"></div>' +
                        '<div><label class="form-label">Institution / University Name</label>' +
                        '<input type="text" name="institution[]" class="form-input" value="' + esc(edu ? edu.institution : '') + '"></div>' +
                        '<div><label class="form-label">Year Graduated</label>' +
                        '<input type="number" name="grad_year[]" min="1970" max="2099" placeholder="e.g. 2022" class="form-input" value="' + esc(edu ? edu.year_graduated : '') + '"></div>' +
                    '</div>' +
                    '<button type="button" class="removeEducationBtn" style="margin-top: 10px; background: var(--danger-bg); color: var(--danger); border: none; border-radius: 6px; padding: 8px 14px; cursor: pointer;">Remove</button>';
                box.querySelector('.removeEducationBtn').addEventListener('click', function() { box.remove(); });
                educationContainer.appendChild(box);
            }
            if (savedEducation.length > 0) {
                savedEducation.forEach(function(edu) { addEducationRow(edu); });
            } else {
                addEducationRow(null);
            }
            addEducationBtn.addEventListener('click', function() { addEducationRow(null); });
        }

        <?php if ($editSection === 'esign'): ?>
        const canvas = document.getElementById('signatureCanvas');
        if (canvas) {
            const ctx = canvas.getContext('2d');
            const clearBtn = document.getElementById('clearSignatureBtn');
            const signatureData = document.getElementById('signatureData');
            const signForm = document.getElementById('signForm');
            const signatureHint = document.getElementById('signatureHint');
            const previewWrap = document.getElementById('signaturePreviewWrap');
            const signaturePreviewBox = document.getElementById('signaturePreviewBox');
            const initialsPreviewBox = document.getElementById('initialsPreviewBox');
            const previewImg = document.getElementById('signaturePreviewImg');
            const previewInitials = document.getElementById('previewInitials');
            const previewRefCode = document.getElementById('previewRefCode');
            const initialsInput = document.getElementById('initialsInput');
            const changeStyleBtn = document.getElementById('changeStyleBtn');
            const fontStylePicker = document.getElementById('fontStylePicker');
            const initialsFontInput = document.getElementById('initialsFontInput');
            const termsCheckbox = document.getElementById('terms');
            const termsBox = document.getElementById('termsBox');
            const termsError = document.getElementById('termsError');
            const fontStyleOptions = document.querySelectorAll('.fontStyleOption');
            const fontSamples = document.querySelectorAll('.fontStyleSample');
            const savedSignature = <?= json_encode($employee['esign_data'] ?? '') ?>;
            const savedInitials = <?= json_encode($employee['initials_text'] ?? '') ?>;
            const savedFont = <?= json_encode($employee['initials_font'] ?? "'Brush Script MT', 'Segoe Script', cursive") ?>;
            const savedRef = <?= json_encode($employee['signature_ref'] ?? '') ?>;

            let signatureRefCode = null;
            let drawing = false;
            let hasSignature = false;
            let points = [];
            let lastVelocity = 0;
            const MIN_WIDTH = 1.2;
            const MAX_WIDTH = 3.5;
            const LIVE_INK_WIDTH = 2;
            const VELOCITY_FILTER_WEIGHT = 0.7;

            function generateRefCode() {
                let code = '';
                for (let i = 0; i < 12; i++) {
                    code += '0123456789ABCDEF'[Math.floor(Math.random() * 16)];
                }
                return code + '...';
            }
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = 'var(--text)';
            ctx.fillStyle = 'var(--text)';

            function getCanvasPoint(evt) {
                const rect = canvas.getBoundingClientRect();
                const clientX = evt.touches ? evt.touches[0].clientX : evt.clientX;
                const clientY = evt.touches ? evt.touches[0].clientY : evt.clientY;
                return {
                    x: (clientX - rect.left) * (canvas.width / rect.width),
                    y: (clientY - rect.top) * (canvas.height / rect.height),
                    time: Date.now()
                };
            }
            function getLineWidth(velocity) {
                lastVelocity = VELOCITY_FILTER_WEIGHT * lastVelocity + (1 - VELOCITY_FILTER_WEIGHT) * velocity;
                const width = MAX_WIDTH - lastVelocity * 80;
                return Math.max(MIN_WIDTH, Math.min(MAX_WIDTH, width));
            }
            function smoothPoints(pts) {
                if (pts.length < 3) return pts;
                const smoothed = [pts[0]];
                for (let i = 1; i < pts.length - 1; i++) {
                    smoothed.push({
                        x: (pts[i - 1].x + pts[i].x + pts[i + 1].x) / 3,
                        y: (pts[i - 1].y + pts[i].y + pts[i + 1].y) / 3,
                        time: (pts[i - 1].time + pts[i].time + pts[i + 1].time) / 3
                    });
                }
                smoothed.push(pts[pts.length - 1]);
                return smoothed;
            }
            function drawStroke(pts) {
                if (pts.length < 2) return;
                const smoothed = smoothPoints(pts);
                ctx.beginPath();
                ctx.moveTo(smoothed[0].x, smoothed[0].y);
                for (let i = 1; i < smoothed.length - 1; i++) {
                    const curr = smoothed[i];
                    const next = smoothed[i + 1];
                    const velocity = (curr.time - smoothed[i - 1].time) <= 0
                        ? 0
                        : Math.hypot(curr.x - smoothed[i - 1].x, curr.y - smoothed[i - 1].y) / (curr.time - smoothed[i - 1].time);
                    ctx.lineWidth = getLineWidth(velocity);
                    const xc = (curr.x + next.x) / 2;
                    const yc = (curr.y + next.y) / 2;
                    ctx.quadraticCurveTo(curr.x, curr.y, xc, yc);
                }
                const last = smoothed[smoothed.length - 1];
                const prev = smoothed[smoothed.length - 2];
                ctx.lineWidth = getLineWidth((last.time - prev.time) <= 0 ? 0 : Math.hypot(last.x - prev.x, last.y - prev.y) / (last.time - prev.time));
                ctx.lineTo(last.x, last.y);
                ctx.stroke();
            }
            function getTrimmedDataUrl() {
                const fullData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                const pixels = fullData.data;
                let minX = canvas.width, minY = canvas.height, maxX = 0, maxY = 0, found = false;
                for (let y = 0; y < canvas.height; y++) {
                    for (let x = 0; x < canvas.width; x++) {
                        if (pixels[(y * canvas.width + x) * 4 + 3] > 10) {
                            found = true;
                            if (x < minX) minX = x;
                            if (x > maxX) maxX = x;
                            if (y < minY) minY = y;
                            if (y > maxY) maxY = y;
                        }
                    }
                }
                if (!found) return null;
                const margin = 12;
                minX = Math.max(0, minX - margin);
                minY = Math.max(0, minY - margin);
                maxX = Math.min(canvas.width, maxX + margin);
                maxY = Math.min(canvas.height, maxY + margin);
                const cropW = maxX - minX;
                const cropH = maxY - minY;
                // Cap the exported width so the stored payload stays small; see
                // the same helper in ems_sign.php.
                const maxExportWidth = 600;
                const outW = Math.min(cropW, maxExportWidth);
                const outH = Math.max(1, Math.round(cropH * outW / cropW));
                const trimmed = document.createElement('canvas');
                trimmed.width = outW;
                trimmed.height = outH;
                trimmed.getContext('2d').drawImage(canvas, minX, minY, cropW, cropH, 0, 0, outW, outH);
                return trimmed.toDataURL('image/png');
            }
            function refreshWrapVisibility() {
                const showSignature = signaturePreviewBox.style.display === 'block';
                const showInitials = initialsPreviewBox.style.display === 'block';
                previewWrap.style.display = (showSignature || showInitials) ? 'block' : 'none';
            }
            function updateSignaturePreview() {
                const trimmedUrl = getTrimmedDataUrl();
                if (!trimmedUrl) {
                    signaturePreviewBox.style.display = 'none';
                    refreshWrapVisibility();
                    return;
                }
                previewImg.src = trimmedUrl;
                signatureData.value = trimmedUrl;
                if (!signatureRefCode) signatureRefCode = generateRefCode();
                previewRefCode.textContent = signatureRefCode;
                signaturePreviewBox.style.display = 'block';
                refreshWrapVisibility();
            }
            function updateFontSampleText(text) {
                fontSamples.forEach(function(sample) { sample.textContent = text || 'Aa'; });
            }
            function updateInitialsPreview() {
                const text = initialsInput.value.trim();
                if (!text) {
                    initialsPreviewBox.style.display = 'none';
                    refreshWrapVisibility();
                    return;
                }
                previewInitials.textContent = text;
                updateFontSampleText(text);
                initialsPreviewBox.style.display = 'block';
                refreshWrapVisibility();
            }
            function startDraw(evt) {
                drawing = true;
                hasSignature = true;
                const point = getCanvasPoint(evt);
                points = [point];
                lastVelocity = 0;
                ctx.beginPath();
                ctx.arc(point.x, point.y, MIN_WIDTH / 2, 0, Math.PI * 2);
                ctx.fill();
                ctx.beginPath();
                ctx.moveTo(point.x, point.y);
                evt.preventDefault();
            }
            function draw(evt) {
                if (!drawing) return;
                const point = getCanvasPoint(evt);
                const previous = points[points.length - 1];
                if (previous) {
                    // Paint as the pointer moves so the ink is visible while drawing.
                    // The final smoothed stroke is drawn in the same opaque colour on
                    // release, so this pass simply gives immediate feedback.
                    ctx.beginPath();
                    ctx.moveTo(previous.x, previous.y);
                    ctx.lineTo(point.x, point.y);
                    ctx.lineWidth = LIVE_INK_WIDTH;
                    ctx.stroke();
                }
                points.push(point);
                evt.preventDefault();
            }
            function endDraw() {
                if (!drawing) return;
                drawing = false;
                drawStroke(points);
                updateSignaturePreview();
            }
            canvas.addEventListener('mousedown', startDraw);
            canvas.addEventListener('mousemove', draw);
            canvas.addEventListener('mouseup', endDraw);
            canvas.addEventListener('mouseleave', endDraw);
            canvas.addEventListener('touchstart', startDraw, { passive: false });
            canvas.addEventListener('touchmove', draw, { passive: false });
            canvas.addEventListener('touchend', endDraw);
            initialsInput.addEventListener('input', updateInitialsPreview);

            if (savedSignature) {
                const img = new Image();
                img.onload = function() {
                    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                    hasSignature = true;
                    signatureData.value = savedSignature;
                    signatureRefCode = savedRef;
                    updateSignaturePreview();
                };
                img.src = savedSignature;
            }
            if (savedInitials) {
                initialsInput.value = savedInitials;
                updateInitialsPreview();
            }
            if (savedFont) {
                previewInitials.style.fontFamily = savedFont;
                initialsFontInput.value = savedFont;
            }
            setTimeout(function() {
                if (!savedInitials) updateInitialsPreview();
                if (hasSignature) updateSignaturePreview();
            }, 300);

            clearBtn.addEventListener('click', function() {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                signatureData.value = '';
                hasSignature = false;
                signatureRefCode = null;
                signaturePreviewBox.style.display = 'none';
                refreshWrapVisibility();
                signatureHint.textContent = 'Draw your signature above using your mouse, stylus, or finger.';
                signatureHint.style.color = '#5C6B7A';
            });
            changeStyleBtn.addEventListener('click', function() {
                const isOpen = fontStylePicker.style.display === 'block';
                fontStylePicker.style.display = isOpen ? 'none' : 'block';
                if (!isOpen) updateFontSampleText(initialsInput.value.trim());
            });
            fontStyleOptions.forEach(function(option) {
                option.addEventListener('click', function() {
                    const font = option.getAttribute('data-font');
                    const italic = option.getAttribute('data-italic') === 'true';
                    previewInitials.style.fontFamily = font;
                    previewInitials.style.fontStyle = italic ? 'italic' : 'normal';
                    initialsFontInput.value = font + (italic ? ' (italic)' : '');
                    fontStyleOptions.forEach(function(opt) { opt.style.borderColor = '#D3DAE5'; });
                    option.style.borderColor = '#33629B';
                    fontStylePicker.style.display = 'none';
                });
            });
            signForm.addEventListener('submit', function(evt) {
                if (!hasSignature) {
                    evt.preventDefault();
                    signatureHint.textContent = 'Please draw your signature before saving.';
                    signatureHint.style.color = '#8E3B3B';
                    canvas.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return;
                }
                if (!termsBox.classList.contains('invalid')) {
                    const agreed = termsCheckbox.checked;
                    termsError.hidden = agreed;
                    termsBox.classList.toggle('invalid', !agreed);
                    if (!agreed) {
                        evt.preventDefault();
                        termsBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return;
                    }
                }
                updateSignaturePreview();
            });
            termsCheckbox.addEventListener('change', function() {
                if (termsCheckbox.checked) {
                    termsError.hidden = true;
                    termsBox.classList.remove('invalid');
                }
            });
        }
        <?php endif; ?>
    </script>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        (function () {
            var fileInput   = document.getElementById('profilePictureInput');
            var chooseBtn   = document.getElementById('choosePhotoBtn');
            var frame       = document.getElementById('profilePicFrame');
            var previewImg  = document.getElementById('profilePicImg');
            var placeholder = document.getElementById('profilePicPlaceholder');
            var form        = document.getElementById('profilePictureForm');
            var noticeEl    = document.querySelector('.profile-photo-card .pic-notice');

            if (!fileInput || !chooseBtn || !form) {
                console.log('[PhotoUpload] Missing elements:', { fileInput: !!fileInput, chooseBtn: !!chooseBtn, form: !!form });
                return;
            }
            console.log('[PhotoUpload] Elements found, attaching handlers');

            function openPicker() {
                console.log('[PhotoUpload] Opening file picker');
                fileInput.click();
            }

            chooseBtn.addEventListener('click', openPicker);

            if (frame) {
                frame.style.cursor = 'pointer';
                frame.addEventListener('click', openPicker);
            }

            function showNotice(type, message) {
                if (!noticeEl) return;
                noticeEl.className = 'pic-notice pic-notice-' + type;
                noticeEl.textContent = message;
                noticeEl.style.display = 'block';
            }

            function hideNotice() {
                if (noticeEl) noticeEl.style.display = 'none';
            }

            function updatePreview(src) {
                previewImg.src = src;
                previewImg.style.display = 'block';
                if (placeholder) placeholder.style.display = 'none';
                if (chooseBtn) chooseBtn.textContent = 'Change Photo';
            }

            function handleFile(file) {
                console.log('[PhotoUpload] handleFile called with:', file);
                if (!file || !file.type.startsWith('image/')) {
                    if (file) window.alert('Please choose an image file (JPG, PNG, GIF, WebP or HEIC).');
                    return;
                }
                if (file.size > 2 * 1024 * 1024) {
                    window.alert('The photo is too large. Maximum size is 2 MB.');
                    return;
                }

                if (fileInput.files && fileInput.files[0] === file) {
                    var returnInput = form.querySelector('input[name="return"]');
                    if (returnInput) {
                        returnInput.value = 'ems_view.php?edit=personal#personal';
                    }
                    form.submit();
                    return;
                }

                var formData = new FormData();
                formData.append('profile_picture', file);
                formData.append('action', 'upload');
                formData.append('return', 'ems_view.php?edit=personal#personal');
                var tokenInput = form.querySelector('input[name="csrf_token"]');
                var csrf = (tokenInput && tokenInput.value) || window.KMC_CSRF_TOKEN || '';
                formData.append('csrf_token', csrf);

                fetch('profile_picture_action.php', {
                    method: 'POST',
                    body: formData,
                    credentials: 'same-origin',
                    redirect: 'follow'
                })
                .then(function(response) {
                    if (response.redirected) {
                        window.location.href = response.url;
                    } else {
                        window.location.reload();
                    }
                })
                .catch(function() {
                    window.location.reload();
                });
            }

            fileInput.addEventListener('change', function () {
                console.log('[PhotoUpload] File selected:', fileInput.files && fileInput.files[0]);
                handleFile(fileInput.files && fileInput.files[0]);
            });

            if (frame) {
                ['dragover', 'dragenter'].forEach(function (evt) {
                    frame.addEventListener(evt, function (e) {
                        e.preventDefault();
                        frame.classList.add('drag-over');
                    });
                });
                ['dragleave', 'drop'].forEach(function (evt) {
                    frame.addEventListener(evt, function (e) {
                        e.preventDefault();
                        frame.classList.remove('drag-over');
                    });
                });
                frame.addEventListener('drop', function (e) {
                    var file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
                    handleFile(file);
                });
            }
        })();
    });
    </script>
</body>
</html>