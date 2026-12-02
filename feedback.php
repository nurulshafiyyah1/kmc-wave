<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

$pdo = getDB();
try {
    $cols = $pdo->query("SHOW COLUMNS FROM feedback")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('name', $cols, true)) {
        $pdo->exec("ALTER TABLE feedback ADD COLUMN name VARCHAR(255) NULL AFTER employee_id");
    }
    if (!in_array('email', $cols, true)) {
        $pdo->exec("ALTER TABLE feedback ADD COLUMN email VARCHAR(254) NULL AFTER name");
    }
    if (!in_array('admin_reply', $cols, true)) {
        $pdo->exec("ALTER TABLE feedback ADD COLUMN admin_reply TEXT NULL, ADD COLUMN replied_at TIMESTAMP NULL, ADD COLUMN replied_by INT NULL");
    }
} catch (Throwable $e) {}

$isUserLoggedIn = isLoggedIn();
$loggedInUser = null;
$defaultEmail = '';
$defaultName = '';
$defaultStaffId = '';

if ($isUserLoggedIn && !empty($_SESSION['user_id'])) {
    try {
        $uStmt = $pdo->prepare('
            SELECT u.id AS user_id, u.email, u.full_name, u.staff_id, e.id AS employee_id
            FROM users u
            LEFT JOIN employees e ON e.user_id = u.id
            WHERE u.id = ?
            LIMIT 1
        ');
        $uStmt->execute([$_SESSION['user_id']]);
        $loggedInUser = $uStmt->fetch();
        if ($loggedInUser) {
            $defaultEmail = $loggedInUser['email'] ?? '';
            $defaultName = $loggedInUser['full_name'] ?? '';
            $defaultStaffId = $loggedInUser['staff_id'] ?? '';
        }
    } catch (Throwable $e) {}
}

$submitted = false;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isUserLoggedIn) {
        $lastFeedback = $_SESSION['last_feedback_time'] ?? 0;
        if (time() - $lastFeedback < 60) {
            $error = 'Please wait at least 60 seconds before submitting another feedback.';
        }
    }
    $ratings = [
        'q1_overall' => (int) ($_POST['q1_experience'] ?? 0),
        'q2_responsiveness' => (int) ($_POST['q2_responsiveness'] ?? 0),
        'q3_efficiency' => (int) ($_POST['q3_service'] ?? 0),
        'q4_cleanliness' => (int) ($_POST['q4_environment'] ?? 0),
        'q5_recommend' => (int) ($_POST['q5_recommendation'] ?? 0),
    ];
    foreach ($ratings as $rating) {
        if ($rating < 1 || $rating > 5) {
            $error = 'Please provide a rating from 1 to 5 for every question.';
            break;
        }
    }
    $comments = trim($_POST['comments'] ?? '');
    if ($error === '' && strlen($comments) > 2000) {
        $error = 'Your comments cannot exceed 2,000 characters.';
    }

    $inputName = '';
    $inputEmail = '';
    $inputStaffId = '';
    $employeeId = null;

    if ($isUserLoggedIn && $loggedInUser) {
        $inputName = $loggedInUser['full_name'] ?? '';
        $inputEmail = $loggedInUser['email'] ?? '';
        $employeeId = $loggedInUser['employee_id'] ?? null;
    } else {
        $inputName = trim($_POST['name'] ?? '');
        $inputEmail = trim($_POST['email'] ?? '');
        $inputStaffId = trim($_POST['staff_id'] ?? '');

        if ($error === '') {
            if ($inputEmail !== '' && !filter_var($inputEmail, FILTER_VALIDATE_EMAIL)) {
                $error = 'Please enter a valid email address.';
            } elseif (strlen($inputEmail) > 254) {
                $error = 'Email address is too long.';
            } elseif (strlen($inputName) > 255) {
                $error = 'Name is too long (maximum 255 characters).';
            }
        }

        if ($error === '') {
            if ($inputStaffId !== '') {
                try {
                    $stStmt = $pdo->prepare('
                        SELECT u.id AS user_id, u.email, u.full_name, e.id AS employee_id
                        FROM users u
                        LEFT JOIN employees e ON e.user_id = u.id
                        WHERE LOWER(u.staff_id) = LOWER(?) OR (e.staff_id IS NOT NULL AND LOWER(e.staff_id) = LOWER(?))
                        LIMIT 1
                    ');
                    $stStmt->execute([$inputStaffId, $inputStaffId]);
                    $matchedStaff = $stStmt->fetch();
                    if ($matchedStaff) {
                        $employeeId = $matchedStaff['employee_id'] ?? null;
                        if ($inputName === '' && !empty($matchedStaff['full_name'])) {
                            $inputName = $matchedStaff['full_name'];
                        }
                        if ($inputEmail === '' && !empty($matchedStaff['email'])) {
                            $inputEmail = $matchedStaff['email'];
                        }
                    }
                } catch (Throwable $e) {}
            }

            if (!$employeeId && $inputEmail !== '') {
                try {
                    $emStmt = $pdo->prepare('
                        SELECT u.id AS user_id, u.email, u.full_name, e.id AS employee_id
                        FROM users u
                        LEFT JOIN employees e ON e.user_id = u.id
                        WHERE LOWER(u.email) = LOWER(?) OR (e.email IS NOT NULL AND LOWER(e.email) = LOWER(?))
                        LIMIT 1
                    ');
                    $emStmt->execute([$inputEmail, $inputEmail]);
                    $matchedEmail = $emStmt->fetch();
                    if ($matchedEmail) {
                        $employeeId = $matchedEmail['employee_id'] ?? null;
                        if ($inputName === '' && !empty($matchedEmail['full_name'])) {
                            $inputName = $matchedEmail['full_name'];
                        }
                    }
                } catch (Throwable $e) {}
            }
        }
    }

    $photoPath = null;
    if ($error === '') {
        $upload = $_FILES['feedback_photo'] ?? null;
        if (is_array($upload) && ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ($upload['error'] !== UPLOAD_ERR_OK) {
                $error = 'The photo could not be uploaded. Please try again.';
            } elseif (!is_uploaded_file($upload['tmp_name'])) {
                $error = 'Invalid upload request.';
            } elseif ($upload['size'] > 2 * 1024 * 1024) {
                $error = 'The photo is too large. Maximum file size is 2 MB.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($upload['tmp_name']);
                $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
                if (!isset($allowed[$mime])) {
                    $error = 'Only image files (JPG, PNG, GIF, WebP) are allowed.';
                } else {
                    $dir = __DIR__ . '/uploads/feedback';
                    if (!is_dir($dir)) {
                        mkdir($dir, 0755, true);
                    }
                    $filename = 'fb_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
                    if (move_uploaded_file($upload['tmp_name'], $dir . '/' . $filename)) {
                        $photoPath = 'uploads/feedback/' . $filename;
                    } else {
                        $error = 'The photo could not be saved. Please try again.';
                    }
                }
            }
        }
    }
    if ($error === '') {
        try {
            $statement = $pdo->prepare(
                'INSERT INTO feedback (employee_id, name, email, q1_overall, q2_responsiveness, q3_efficiency, q4_cleanliness, q5_recommend, comments, photo_path)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([
                $employeeId,
                $inputName !== '' ? $inputName : null,
                $inputEmail !== '' ? $inputEmail : null,
                $ratings['q1_overall'],
                $ratings['q2_responsiveness'],
                $ratings['q3_efficiency'],
                $ratings['q4_cleanliness'],
                $ratings['q5_recommend'],
                $comments !== '' ? $comments : null,
                $photoPath,
            ]);
            $submitted = true;
            if (function_exists('logActivity')) {
                logActivity($pdo, 'submit_feedback', 'Submitted feedback' . ($photoPath ? ' with photo attachment' : ''));
            }
            if (!$isUserLoggedIn) {
                $_SESSION['last_feedback_time'] = time();
            }
        } catch (PDOException $exception) {
            $error = 'Your feedback could not be saved. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback Form</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Segoe UI', Arial, sans-serif;
        }
        html, body {
            min-height: 100vh;
        }
        body {
            background-color: var(--surface);
            color: var(--text);
            display: flex;
            flex-direction: column;
        }
        .container {
            flex: 1 0 auto;
            margin: 0 auto;
            background-color: #ffffff;
            border-radius: 8px;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.08);
            width: 100%;
            max-width: 650px;
            padding: 32px;
        }
        .header {
            margin-bottom: 24px;
            text-align: center;
        }
        .header h1 {
            font-size: 24px;
            color: var(--text);
            margin-bottom: 8px;
        }
        .header p {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.5;
        }
        .alert-success {
            background-color: var(--ok-bg);
            color: var(--ok-hover);
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 24px;
            font-size: 14px;
            text-align: center;
            border: 1px solid var(--ok-border);
        }
        .alert-error {
            background-color: var(--danger-bg);
            color: var(--danger);
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 24px;
            font-size: 14px;
            text-align: center;
            border: 1px solid var(--danger-border);
        }
        .rating-header-card {
            background-color: var(--surface);
            border: 1px solid var(--border);
            border-radius: 6px;
            padding: 16px;
            margin-bottom: 28px;
            text-align: center;
        }
        .star-display {
            font-size: 24px;
            color: var(--accent);
            letter-spacing: 4px;
            margin-bottom: 6px;
        }
        .rating-scale-legend {
            display: flex;
            justify-content: space-between;
            font-size: 12px;
            color: var(--muted);
            font-weight: 500;
            max-width: 320px;
            margin: 0 auto;
        }
        .question-group {
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--surface);
        }
        .question-group:last-of-type {
            border-bottom: none;
            padding-bottom: 0;
        }
        .question-label {
            display: block;
            font-weight: 600;
            font-size: 14px;
            color: var(--brand);
            margin-bottom: 12px;
        }
        .rating-options {
            display: flex;
            gap: 10px;
        }
        .rating-option {
            flex: 1;
            text-align: center;
        }
        .rating-option input[type="radio"] {
            display: none;
        }
        .rating-option label {
            display: block;
            padding: 10px 0;
            background-color: var(--surface);
            border: 1px solid var(--border);
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            color: var(--muted);
            transition: all 0.2s ease;
        }
        .rating-option input[type="radio"]:checked + label {
            background-color: var(--primary);
            color: #ffffff;
            border-color: var(--primary);
        }
        .rating-option label:hover {
            border-color: var(--primary);
            color: var(--primary);
        }
        .rating-option input[type="radio"]:checked + label:hover {
            color: #ffffff;
        }
        .optional-tag {
            font-weight: 400;
            color: var(--muted);
            font-size: 12px;
        }
        .comments-box {
            width: 100%;
            padding: 12px 14px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            font-family: inherit;
            color: var(--text);
            resize: vertical;
            min-height: 100px;
            transition: border-color 0.2s ease;
        }
        .comments-box:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
        }
        .comments-box::placeholder {
            color: var(--muted);
        }
        .btn-group {
            display: flex;
            gap: 12px;
            margin-top: 28px;
        }
        .btn {
            flex: 1;
            padding: 12px;
            border: none;
            border-radius: 6px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
            transition: background-color 0.2s ease;
        }
        .btn-submit {
            background-color: var(--primary);
            color: #ffffff;
        }
        .btn-submit:hover {
            background-color: var(--primary-hover);
        }
        .btn-back {
            background-color: var(--border);
            color: var(--text);
        }
        .btn-back:hover {
            background-color: var(--border);
        }
        @media (max-width: 480px) {
            .container {
                padding: 22px 16px;
            }
            .rating-options {
                gap: 6px;
            }
            .rating-option label {
                padding: 10px 0;
                font-size: 12px;
            }
            .rating-scale-legend {
                font-size: 10px;
            }
            .btn-group {
                flex-direction: column;
            }
        }
        .photo-drop-area {
            border: 2px dashed var(--border);
            border-radius: 8px;
            padding: 24px;
            text-align: center;
            background-color: var(--surface);
            transition: all 0.2s ease;
            position: relative;
            min-height: 140px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .photo-drop-area.drag-over {
            border-color: var(--primary);
            background-color: var(--info-bg);
        }
        .photo-drop-prompt {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            color: var(--muted);
            font-size: 14px;
        }
        .photo-preview-container {
            display: none;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }
        .photo-drop-area.has-preview .photo-drop-prompt {
            display: none;
        }
        .photo-drop-area.has-preview .photo-preview-container {
            display: block;
        }
        .photo-preview {
            max-width: 100px;
            max-height: 100px;
            border-radius: 8px;
            object-fit: cover;
        }
        .photo-remove {
            position: absolute;
            top: 8px;
            right: 8px;
            background: var(--danger);
            color: #fff;
            border: none;
            border-radius: 50%;
            width: 22px;
            height: 22px;
            cursor: pointer;
            font-size: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0;
        }
        .photo-hint {
            font-size: 12px;
            color: var(--muted);
            margin-top: 8px;
        }
        .photo-icon {
            font-size: 24px;
        }
        .contact-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }
        @media (max-width: 520px) {
            .contact-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
<div class="container">
    <div class="header">
        <h1>Feedback</h1>
        <p>Rate each questions from 1 to 5 to help us improve workplace performance.</p>
    </div>
    <?php if ($submitted): ?>
        <div class="alert-success">
            Thank you! Your feedback has been successfully submitted.
        </div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <div class="rating-header-card">
        <div class="star-display">?????</div>
        <div class="rating-scale-legend">
            <span>1 = Poor / Very Dissatisfied</span>
            <span>5 = Excellent / Very Satisfied</span>
        </div>
    </div>
    <form action="feedback.php" method="POST" enctype="multipart/form-data">

        <?php if ($isUserLoggedIn): ?>
            <div style="background: #f0f7ff; border: 1px solid #c8e1ff; border-radius: 8px; padding: 14px 18px; margin-bottom: 24px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
                <div>
                    <div style="font-size: 11px; color: var(--muted); text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px;">Submitting as (Logged In)</div>
                    <div style="font-size: 15px; font-weight: 600; color: var(--brand); margin-top: 2px;">
                        <?= htmlspecialchars($defaultName ?: 'Staff Member') ?>
                        <?php if ($defaultStaffId): ?>
                            <span style="font-size: 13px; font-weight: 400; color: var(--muted);">(<?= htmlspecialchars($defaultStaffId) ?>)</span>
                        <?php endif; ?>
                    </div>
                    <div style="font-size: 13px; color: var(--primary); margin-top: 2px;">?? <?= htmlspecialchars($defaultEmail) ?></div>
                </div>
                <span style="background: #2563eb; color: #fff; font-size: 12px; font-weight: 600; padding: 4px 10px; border-radius: 20px;">Staff Account</span>
            </div>
        <?php else: ?>
            <div style="background: #f8fafc; border: 1px solid var(--border); border-radius: 8px; padding: 18px; margin-bottom: 24px;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
                    <span style="font-weight: 600; font-size: 14px; color: var(--brand);">Staff ID (Optional)</span>
                     <span style="font-size: 11px; background: #e2e8f0; color: #475569; padding: 2px 8px; border-radius: 12px; font-weight: 600;">For reply via email</span>
                </div>
                <p style="font-size: 13px; color: var(--muted); margin-bottom: 14px; line-height: 1.4;">
                    If you would like to receive an email reply to your feedback, please enter your Staff ID. If you leave it blank, you will not receive a reply. Please be assured that the admin will not be able to see who submitted this feedback.
                </p>
                <div>
                    <label class="question-label" for="fb_staff_id" style="margin-bottom: 4px;">Staff ID</label>
                    <input type="text" id="fb_staff_id" name="staff_id" class="comments-box" style="min-height: auto; padding: 9px 12px; font-size: 14px; max-width: 280px;" placeholder="e.g. KMC-104" value="<?= htmlspecialchars($_POST['staff_id'] ?? '') ?>">
                </div>
            </div>
        <?php endif; ?>
        <div class="question-group">
            <label class="question-label">1. How satisfied are you with your overall interaction or experience with Kedah Medical Centre (KMC) today?</label>
            <div class="rating-options">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <div class="rating-option">
                        <input type="radio" id="q1_<?= $i ?>" name="q1_experience" value="<?= $i ?>" required>
                        <label for="q1_<?= $i ?>"><?= $i ?></label>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
        <div class="question-group">
            <label class="question-label">2. How would you rate the responsiveness and helpfulness of the personnel you interacted with?</label>
            <div class="rating-options">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <div class="rating-option">
                        <input type="radio" id="q2_<?= $i ?>" name="q2_responsiveness" value="<?= $i ?>" required>
                        <label for="q2_<?= $i ?>"><?= $i ?></label>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
        <div class="question-group">
            <label class="question-label">3. How would you rate the overall efficiency of the service, process, or workflow during your visit/work shift?</label>
            <div class="rating-options">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <div class="rating-option">
                        <input type="radio" id="q3_<?= $i ?>" name="q3_service" value="<?= $i ?>" required>
                        <label for="q3_<?= $i ?>"><?= $i ?></label>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
        <div class="question-group">
            <label class="question-label">4. How would you rate the cleanilness, safety and accessibility of the physical or digital environment?</label>
            <div class="rating-options">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <div class="rating-option">
                        <input type="radio" id="q4_<?= $i ?>" name="q4_environment" value="<?= $i ?>" required>
                        <label for="q4_<?= $i ?>"><?= $i ?></label>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
        <div class="question-group">
            <label class="question-label">5. Based on your overall experience today, how likely are you to recommend Kedah Medical Centre (KMC)? </label>
            <div class="rating-options">
                <?php for ($i = 1; $i <= 5; $i++): ?>
                    <div class="rating-option">
                        <input type="radio" id="q5_<?= $i ?>" name="q5_recommendation" value="<?= $i ?>" required>
                        <label for="q5_<?= $i ?>"><?= $i ?></label>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
        <div class="question-group">
            <label class="question-label">Attach a photo <span class="optional-tag">(optional)</span></label>
            <div class="photo-drop-area" id="photoDropArea">
                <input type="file" id="feedbackPhoto" name="feedback_photo" accept="image/*" capture="environment" style="display:none;">
                <div class="photo-drop-prompt">
                    <span class="photo-icon">??</span>
                    <span>Drop a photo here or click to choose</span>
                </div>
                <div class="photo-preview-container">
                    <img id="photoPreview" class="photo-preview" alt="Preview">
                </div>
                <button type="button" id="removePhoto" class="photo-remove" style="display:none;">×</button>
            </div>
            <div class="photo-hint">JPG, PNG, GIF, WebP. Maximum file size: 2 MB.</div>
        </div>
        <div class="question-group">
            <label class="question-label" for="comments">Complaints or Review <span class="optional-tag">(optional)</span></label>
            <textarea id="comments" name="comments" class="comments-box" rows="5" placeholder="Tell us more about your experience, any issues you faced, or suggestions for improvement..."></textarea>
        </div>
        <div class="btn-group">
            <a href="index.php" class="btn btn-back">Back</a>
            <button type="submit" class="btn btn-submit">Submit Feedback</button>
        </div>
    </form>
</div>
<script>
        const dropArea = document.getElementById('photoDropArea');
        const fileInput = document.getElementById('feedbackPhoto');
        const preview = document.getElementById('photoPreview');
        const removeBtn = document.getElementById('removePhoto');
        dropArea.addEventListener('click', () => fileInput.click());
        ['dragenter', 'dragover'].forEach(evt => {
            dropArea.addEventListener(evt, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropArea.classList.add('drag-over');
            });
        });
        ['dragleave', 'drop'].forEach(evt => {
            dropArea.addEventListener(evt, (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropArea.classList.remove('drag-over');
            });
        });
        dropArea.addEventListener('drop', (e) => {
            const file = e.dataTransfer.files[0];
            if (file) handleFile(file);
        });
        fileInput.addEventListener('change', (e) => {
            const file = e.target.files[0];
            if (file) handleFile(file);
        });
        function handleFile(file) {
            if (!file.type.match(/^image\//)) {
                alert('Please select an image file (JPG, PNG, GIF, WebP).');
                return;
            }
            if (file.size > 2 * 1024 * 1024) {
                alert('The photo is too large. Maximum file size is 2 MB.');
                return;
            }
            const reader = new FileReader();
            reader.onload = (e) => {
                preview.src = e.target.result;
                dropArea.classList.add('has-preview');
                removeBtn.style.display = 'flex';
            };
            reader.readAsDataURL(file);
        }
        removeBtn.addEventListener('click', () => {
            fileInput.value = '';
            preview.src = '';
            dropArea.classList.remove('has-preview');
            removeBtn.style.display = 'none';
        });
    </script>
</body>
</html>