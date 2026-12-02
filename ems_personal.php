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
emsRedirectIfSubmitted($employee);
$genderLabels = ['male' => 'Male', 'female' => 'Female'];
$citizenshipLabels = ['citizen' => 'Citizen', 'non_citizen' => 'Non-Citizen'];
$genderValue = strtolower(trim((string) ($employee['gender'] ?? '')));
$citizenshipValue = strtolower(trim((string) ($employee['citizenship'] ?? '')));
$notice = '';
$quickAccess = $_SESSION['quick_access'] ?? null;
$isQuickAccess = isset($_SESSION['is_quick_access']) && $_SESSION['is_quick_access'] === true;
if (!empty($_SESSION['ems_notice'])) {
    $notice = $_SESSION['ems_notice'];
    unset($_SESSION['ems_notice']);
}
$employeeId = (int) ($employee['id'] ?? 0);
$profilePicSrc = employeeProfilePictureSrc($employee, true);
$hasProfilePic = $profilePicSrc !== '';
$tempPicParam = trim($_GET['temp_pic'] ?? '');
$hasTempPic = $tempPicParam !== '' && preg_match('/^temp_\d+_[0-9a-f]{16}\.(?:jpg|jpeg|png|gif|webp)$/', $tempPicParam);
$tempPicSrc = $hasTempPic ? 'uploads/profile_pictures/temp/' . $tempPicParam . '?v=' . time() : '';
$picNotice = $_SESSION['profile_pic_notice'] ?? [];
if ($picNotice) {
    unset($_SESSION['profile_pic_notice']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS - Personal Information</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <link rel="stylesheet" href="css/ems.css?v=2">
    <style>
        .profile-photo-section {
            margin-bottom: 24px;
            padding: 20px;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
        }
        .profile-photo-section h3 {
            margin: 0 0 16px;
            font-size: 1.05rem;
            color: var(--text);
        }
        .profile-pic-row {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }
        .profile-pic-frame {
            width: 120px;
            height: 155px;
            border-radius: 4px;
            border: 2px solid var(--border);
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            flex-shrink: 0;
        }
        .profile-pic-frame img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .profile-pic-placeholder {
            color: var(--muted);
            font-size: 0.8rem;
            text-align: center;
            padding: 10px;
        }
        .profile-pic-controls {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .profile-pic-controls input[type="file"] {
            display: none;
        }
        .profile-pic-actions {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .profile-pic-actions .action-btn {
            display: inline-block;
            padding: 8px 18px;
            border-radius: 6px;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            border: none;
            background: var(--brand);
            color: #fff;
        }
        .profile-pic-actions .action-btn:hover {
            background: var(--brand-deep);
        }
        .profile-pic-actions .remove-pic-btn {
            display: inline-block;
            padding: 8px 18px;
            border-radius: 6px;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            background: transparent;
            color: var(--danger);
            border: 1px solid var(--danger-border);
        }
        .profile-pic-actions .remove-pic-btn:hover {
            background: var(--danger-bg);
        }
        .photo-hint {
            font-size: 0.78rem;
            color: var(--muted);
            margin-top: 4px;
        }
        .pic-notice {
            padding: 10px 14px;
            border-radius: 6px;
            font-size: 0.85rem;
            margin-bottom: 12px;
        }
        .pic-notice-ok {
            background: var(--ok-bg);
            border: 1px solid var(--ok-border);
            color: var(--ok-hover);
        }
        .pic-notice-err {
            background: var(--danger-bg);
            border: 1px solid var(--danger-border);
            color: var(--danger);
        }
        .pic-notice-warn {
            background: var(--warn-bg);
            border: 1px solid var(--warn-border);
            color: var(--warn);
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    <div class="page">
        <div class="topbar">
            <h1>Employee Management</h1>
            <div class="topbar-right">
                <?php if ($quickAccess !== 'ems'): ?>
                    <a href="index.php" class="back-link">&larr; Back to Dashboard</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="ems-tabs">
            <a href="ems_personal.php" class="sticky-tab active">Personal Information</a>
            <a href="ems_employment.php" class="sticky-tab">Employment</a>
            <a href="ems_family.php" class="sticky-tab">Family</a>
            <a href="ems_education.php" class="sticky-tab">Education</a>
            <a href="ems_sign.php" class="sticky-tab">eSign & Initial</a>
        </div>
        <div class="panel" style="border-top-left-radius: 0;">
            <div class="panel-header">
                <h2 style="margin: 0;">Personal Information</h2>
            </div>
            <form action="ems_personal_action.php" method="POST" enctype="multipart/form-data" style="padding: 30px 24px;">
                <?= csrfField() ?>
                <?php if (!empty($picNotice) && is_array($picNotice)): ?>
                    <div class="pic-notice pic-notice-<?= $picNotice['type'] ?>">
                        <?= htmlspecialchars($picNotice['message'] ?? '') ?>
                    </div>
                <?php endif; ?>
                <div class="profile-photo-section">
                    <h3>Profile Photo</h3>
                    <div class="profile-pic-row">
                        <div class="profile-pic-frame" id="profilePicFrame">
                            <?php if ($hasTempPic): ?>
                                <img id="profilePicImg" src="<?= $tempPicSrc ?>" alt="Profile photo" class="profile-pic-img" style="display:block;">
                                <span id="profilePicPlaceholder" class="profile-pic-placeholder" style="display:none;">No photo</span>
                            <?php elseif ($hasProfilePic): ?>
                                <img id="profilePicImg" src="<?= $profilePicSrc ?>" alt="Profile photo" class="profile-pic-img" style="display:block;">
                                <span id="profilePicPlaceholder" class="profile-pic-placeholder" style="display:none;">No photo</span>
                            <?php else: ?>
                                <img id="profilePicImg" src="" alt="Profile photo" class="profile-pic-img" style="display:none;">
                                <span id="profilePicPlaceholder" class="profile-pic-placeholder" style="display:block;">No photo</span>
                            <?php endif; ?>
                        </div>
                        <div class="profile-pic-controls">
                            <input type="hidden" id="profilePicAction" value="upload">
                            <input type="hidden" id="profilePicReturn" value="ems_personal.php">
                            <input type="file" id="profilePhotoInput" name="profile_picture" accept="image/*" style="display:none; position:absolute; left:-9999px;">
                            <?= csrfField() ?>
                            <div class="profile-pic-actions">
                                <label for="profilePhotoInput" id="choosePhotoBtn" class="action-btn" style="font-size:0.85rem; padding:8px 18px; border-radius:6px; cursor:pointer; display:inline-block;"><?= ($hasProfilePic || $hasTempPic) ? 'Change Photo' : 'Choose Photo' ?></label>
                                <?php if ($hasProfilePic || $hasTempPic): ?>
                                    <button type="button" id="removePhotoBtn" class="remove-pic-btn" style="padding:8px 18px; border-radius:6px; background:transparent; color:var(--danger); border:1px solid var(--danger-border); font-size:0.85rem; font-weight:600; cursor:pointer;">Remove</button>
                                <?php endif; ?>
                            </div>
                            <div class="photo-hint">JPG, PNG, GIF, WebP or HEIC. Maximum file size: 2&nbsp;MB.</div>
                        </div>
                    </div>
                </div>
                <input type="hidden" name="temp_profile_picture" id="tempProfilePictureInput" value="<?= htmlspecialchars($tempPicParam) ?>">
                <?php if ($notice !== ''): ?>
                    <div style="margin-bottom: 24px; padding: 16px; background: var(--warn-bg); border: 1px solid var(--warn-border); border-radius: 8px; color: var(--warn);">
                        <?= htmlspecialchars($notice, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($_SESSION['ems_errors'])): ?>
                    <div style="margin-bottom: 24px; padding: 16px 20px; background: var(--danger-bg); border: 1px solid var(--danger-border); border-radius: 8px; color: var(--danger);">
                        <strong>Your form has not been submitted yet. These are still required:</strong>
                        <ul style="margin: 10px 0 0; padding-left: 20px;">
                            <?php foreach ($_SESSION['ems_errors'] as $err): ?>
                                <li><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php unset($_SESSION['ems_errors']); ?>
                <?php endif; ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; padding: 0 24px;">
                    <div>
                        <label class="form-label">Full Name</label>
                        <input type="text" name="name" required class="form-input" value="<?= htmlspecialchars($employee['full_name'] ?? '') ?>" readonly data-locked="1" style="background:#e9ecef; color:#6c757d;">
                    </div>
                    <div>
                        <label class="form-label">IC Number</label>
                        <input type="text" name="ic_number" required class="form-input" value="<?= htmlspecialchars($employee['ic_number'] ?? '') ?>">
                    </div>
                    <div>
                        <label class="form-label">Entry Number (Staff ID)</label>
                        <input type="text" name="staff_id" required class="form-input" value="<?= htmlspecialchars($employee['staff_id'] ?? '') ?>" placeholder="Enter your staff ID" readonly data-locked="1" style="background:#e9ecef; color:#6c757d;">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; padding: 0 24px;">
                    <div>
                        <label class="form-label">Date of Birth</label>
                        <input type="date" name="dob" class="form-input" value="<?= htmlspecialchars($employee['dob'] ?? '') ?>">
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
                        <input type="tel" name="phone" class="form-input" value="<?= htmlspecialchars($employee['phone'] ?? '') ?>">
                    </div>
                    <div>
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" class="form-input" value="<?= htmlspecialchars($employee['email'] ?? '') ?>" readonly data-locked="1" style="background:#e9ecef; color:#6c757d;">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; padding: 0 24px;">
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
                        <input type="text" name="nationality" placeholder="e.g. Malaysian" class="form-input" value="<?= htmlspecialchars($employee['nationality'] ?? '') ?>">
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; padding: 0 24px;">
                    <div style="grid-column: 1 / -1;">
                        <label class="form-label">Home Address</label>
                        <textarea name="address" rows="3" class="form-input" style="resize: vertical;"><?= htmlspecialchars($employee['address'] ?? '') ?></textarea>
                    </div>
                </div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; padding: 0 24px;">
                    <div>
                        <label class="form-label">Postcode</label>
                        <input type="text" name="postcode" inputmode="numeric" pattern="[0-9]{5}" maxlength="5" placeholder="e.g. 05100" class="form-input" value="<?= htmlspecialchars($employee['postcode'] ?? '') ?>">
                    </div>
                    <div>
                        <label class="form-label">State</label>
                        <select name="negeri" id="negeriSelect" class="form-input" onchange="testDropdown(this.value)">
                            <option value="">Select...</option>
                            <option value="Johor" <?= ($employee['negeri'] ?? '') === 'Johor' ? 'selected' : '' ?>>Johor</option>
                            <option value="Kedah" <?= ($employee['negeri'] ?? '') === 'Kedah' ? 'selected' : '' ?>>Kedah</option>
                            <option value="Kelantan" <?= ($employee['negeri'] ?? '') === 'Kelantan' ? 'selected' : '' ?>>Kelantan</option>
                            <option value="Melaka" <?= ($employee['negeri'] ?? '') === 'Melaka' ? 'selected' : '' ?>>Melaka</option>
                            <option value="Negeri Sembilan" <?= ($employee['negeri'] ?? '') === 'Negeri Sembilan' ? 'selected' : '' ?>>Negeri Sembilan</option>
                            <option value="Pahang" <?= ($employee['negeri'] ?? '') === 'Pahang' ? 'selected' : '' ?>>Pahang</option>
                            <option value="Perak" <?= ($employee['negeri'] ?? '') === 'Perak' ? 'selected' : '' ?>>Perak</option>
                            <option value="Perlis" <?= ($employee['negeri'] ?? '') === 'Perlis' ? 'selected' : '' ?>>Perlis</option>
                            <option value="Pulau Pinang" <?= ($employee['negeri'] ?? '') === 'Pulau Pinang' ? 'selected' : '' ?>>Pulau Pinang</option>
                            <option value="Sabah" <?= ($employee['negeri'] ?? '') === 'Sabah' ? 'selected' : '' ?>>Sabah</option>
                            <option value="Sarawak" <?= ($employee['negeri'] ?? '') === 'Sarawak' ? 'selected' : '' ?>>Sarawak</option>
                            <option value="Selangor" <?= ($employee['negeri'] ?? '') === 'Selangor' ? 'selected' : '' ?>>Selangor</option>
                            <option value="Terengganu" <?= ($employee['negeri'] ?? '') === 'Terengganu' ? 'selected' : '' ?>>Terengganu</option>
                            <option value="Kuala Lumpur" <?= ($employee['negeri'] ?? '') === 'Kuala Lumpur' ? 'selected' : '' ?>>Kuala Lumpur</option>
                            <option value="Putrajaya" <?= ($employee['negeri'] ?? '') === 'Putrajaya' ? 'selected' : '' ?>>Putrajaya</option>
                            <option value="W.P. Labuan" <?= ($employee['negeri'] ?? '') === 'W.P. Labuan' ? 'selected' : '' ?>>W.P. Labuan</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label">District</label>
                        <select name="daerah" id="daerahSelect" class="form-input">
                            <option value="">Select state first...</option>
                        </select>
                    </div>
                </div>
                <div class="form-footer">
                    <button type="submit" class="action-btn clock-in" style="padding: 12px 28px; border-radius: 8px;">Next &rarr;</button>
                </div>
            </form>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const DAERAH_BY_NEGERI = {
                "Johor": ["Johor Bahru", "Batu Pahat", "Kluang", "Kota Tinggi", "Kulai", "Mersing", "Muar", "Pontian", "Segamat", "Tangkak"],
                "Kedah": ["Kota Setar", "Kuala Muda", "Kubang Pasu", "Kulim", "Langkawi", "Pokok Sena", "Pendang", "Yan", "Padang Terap", "Baling", "Sik", "Bandar Baharu"],
                "Kelantan": ["Kota Bharu", "Pasir Mas", "Tumpat", "Pasir Puteh", "Bachok", "Kuala Krai", "Machang", "Tanah Merah", "Jeli", "Gua Musang", "Lojing"],
                "Melaka": ["Alor Gajah", "Jasin", "Melaka Tengah"],
                "Negeri Sembilan": ["Jelebu", "Jempol", "Kuala Pilah", "Port Dickson", "Rembau", "Seremban", "Tampin"],
                "Pahang": ["Bentong", "Bera", "Cameron Highlands", "Jerantut", "Kuantan", "Lipis", "Maran", "Pekan", "Raub", "Rompin", "Temerloh"],
                "Perak": ["Bagan Datuk", "Batang Padang", "Hilir Perak", "Kerian", "Kinta", "Kuala Kangsar", "Larut, Matang dan Selama", "Manjung", "Muallim", "Perak Tengah", "Hulu Perak"],
                "Perlis": ["Arau", "Kangar", "Padang Besar"],
                "Pulau Pinang": ["Barat Daya", "Seberang Perai Selatan", "Seberang Perai Tengah", "Seberang Perai Utara", "Timur Laut"],
                "Sabah": ["Beaufort", "Keningau", "Kota Belud", "Kota Kinabalu", "Kudat", "Lahad Datu", "Papar", "Penampang", "Ranau", "Sandakan", "Semporna", "Tawau", "Tuaran"],
                "Sarawak": ["Bintulu", "Kapit", "Kuching", "Limbang", "Miri", "Mukah", "Sarikei", "Sibu", "Sri Aman", "Samarahan", "Betong"],
                "Selangor": ["Gombak", "Hulu Langat", "Hulu Selangor", "Klang", "Kuala Langat", "Kuala Selangor", "Petaling", "Sabak Bernam", "Sepang"],
                "Terengganu": ["Besut", "Dungun", "Hulu Terengganu", "Kemaman", "Kuala Nerus", "Kuala Terengganu", "Marang", "Setiu"],
                "Kuala Lumpur": ["Kuala Lumpur"],
                "W.P. Labuan": ["Labuan"],
                "Putrajaya": ["Putrajaya"]
            };

            const negeriSelect = document.getElementById('negeriSelect');
            const daerahSelect = document.getElementById('daerahSelect');
            const savedDaerah = "<?= htmlspecialchars($employee['daerah'] ?? '') ?>";

            function populateDaerah(selectedDaerah) {
                if (!negeriSelect || !daerahSelect) return;
                const negeri = negeriSelect.value;
                const daerahList = DAERAH_BY_NEGERI[negeri] || [];
                daerahSelect.innerHTML = '';
                if (!negeri) {
                    daerahSelect.innerHTML = '<option value="">Select Negeri first...</option>';
                    return;
                }
                const defaultOption = document.createElement('option');
                defaultOption.value = '';
                defaultOption.textContent = 'Select...';
                daerahSelect.appendChild(defaultOption);
                daerahList.forEach(function (daerah) {
                    const option = document.createElement('option');
                    option.value = daerah;
                    option.textContent = daerah;
                    if (daerah === selectedDaerah) {
                        option.selected = true;
                    }
                    daerahSelect.appendChild(option);
                });
            }

            if (negeriSelect) {
                negeriSelect.addEventListener('change', function () {
                    populateDaerah();
                });
                if (negeriSelect.value) {
                    populateDaerah(savedDaerah);
                }
            }

            const profilePhotoInput = document.getElementById('profilePhotoInput');
            const profilePicImg = document.getElementById('profilePicImg');
            const profilePicPlaceholder = document.getElementById('profilePicPlaceholder');
            const tempProfilePictureInput = document.getElementById('tempProfilePictureInput');
            const hasEmployeeRecord = <?= $employee ? 'true' : 'false' ?>;

            if (tempProfilePictureInput && tempProfilePictureInput.value.trim()) {
                const initTempPic = tempProfilePictureInput.value.trim();
                if (profilePicImg && profilePicPlaceholder) {
                    profilePicImg.src = 'uploads/profile_pictures/temp/' + initTempPic + '?v=' + Date.now();
                    profilePicImg.style.display = 'block';
                    profilePicPlaceholder.style.display = 'none';
                    const choosePhotoBtn = document.getElementById('choosePhotoBtn');
                    if (choosePhotoBtn) choosePhotoBtn.textContent = 'Change Photo';
                    const removePhotoBtn = document.getElementById('removePhotoBtn');
                    if (removePhotoBtn) removePhotoBtn.style.display = 'inline-block';
                }
            }

            if (profilePhotoInput) {
                profilePhotoInput.addEventListener('change', function () {
                    if (!hasEmployeeRecord) {
                        alert('Please save your Personal Information first (click "Next →") to create your employee record before uploading a photo.');
                        this.value = '';
                        return;
                    }
                    const file = this.files[0];
                    if (!file) return;

                    if (profilePicImg && profilePicPlaceholder) {
                        const reader = new FileReader();
                        reader.onload = function (e) {
                            profilePicImg.src = e.target.result;
                            profilePicImg.style.display = 'block';
                            profilePicPlaceholder.style.display = 'none';
                        };
                        reader.readAsDataURL(file);
                    }

                    const csrfInput = document.querySelector('input[name="csrf_token"]');
                    const actionInput = document.getElementById('profilePicAction');
                    const returnInput = document.getElementById('profilePicReturn');
                    if (!csrfInput) {
                        alert('Missing CSRF token.');
                        return;
                    }

                    const formData = new FormData();
                    formData.append('action', actionInput ? actionInput.value : 'upload');
                    formData.append('return', returnInput ? returnInput.value : 'ems_personal.php');
                    formData.append('profile_picture', file);
                    formData.append('ajax', '1');
                    formData.append('csrf_token', csrfInput.value);

                    fetch('profile_picture_action.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(function (r) {
                        if (!r.ok) {
                            throw new Error('Server responded with status ' + r.status);
                        }
                        return r.text();
                    })
                    .then(function (text) {
                        console.log('Raw server response:', text);
                        var data;
                        try {
                            data = JSON.parse(text);
                        } catch (e) {
                            alert('Upload failed: server returned a non-JSON response (possibly a PHP warning or error).');
                            return;
                        }
                        if (data.success && data.image_url) {
                            if (profilePicImg) {
                                profilePicImg.src = data.image_url + '?v=' + Date.now();
                                profilePicImg.style.display = 'block';
                                if (profilePicPlaceholder) profilePicPlaceholder.style.display = 'none';
                            }
                            const tempFilename = data.image_url.split('/').pop();
                            if (tempProfilePictureInput) tempProfilePictureInput.value = tempFilename;
                            const choosePhotoBtn = document.getElementById('choosePhotoBtn');
                            if (choosePhotoBtn) choosePhotoBtn.textContent = 'Change Photo';
                            const removePhotoBtn = document.getElementById('removePhotoBtn');
                            if (removePhotoBtn) removePhotoBtn.style.display = 'inline-block';
                        } else {
                            alert('Upload failed: ' + (data.message || 'Unknown error'));
                        }
                    })
                    .catch(function (err) {
                        alert('Upload error: ' + err);
                    });
                });
            }

            const removePhotoBtn = document.getElementById('removePhotoBtn');
            if (removePhotoBtn) {
                removePhotoBtn.addEventListener('click', function () {
                    if (!confirm('Remove this photo?')) return;
                    const csrfInput = document.querySelector('input[name="csrf_token"]');
                    if (!csrfInput) return;

                    const formData = new FormData();
                    formData.append('action', 'remove');
                    formData.append('return', 'ems_personal.php');
                    formData.append('csrf_token', csrfInput.value);
                    formData.append('ajax', '1');

                    fetch('profile_picture_action.php', {
                        method: 'POST',
                        body: formData
                    })
                    .then(function (r) {
                        if (!r.ok) {
                            throw new Error('Server responded with status ' + r.status);
                        }
                        return r.text();
                    })
                    .then(function (text) {
                        console.log('Raw server response:', text);
                        var data;
                        try {
                            data = JSON.parse(text);
                        } catch (e) {

                            return;
                        }
                        if (data.success) {
                            if (profilePicImg) {
                                profilePicImg.style.display = 'none';
                                profilePicImg.src = '';
                            }
                            if (profilePicPlaceholder) profilePicPlaceholder.style.display = 'block';
                            const label = document.getElementById('choosePhotoBtn');
                            if (label) label.textContent = 'Choose Photo';
                            removePhotoBtn.style.display = 'none';
                            if (tempProfilePictureInput) tempProfilePictureInput.value = '';
                        }
                    })
                    .catch(function (err) {});
                });
            }
        });
    </script>
</body>
</html>
