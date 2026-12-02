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
$esignExpired = emsEsignIsExpired($employee);
if ($esignExpired) {
    $employee['esign_data'] = null;
    $employee['initials_text'] = null;
    $employee['signature_ref'] = null;
    $employee['initials_font'] = null;
    $employee['sign_date'] = null;
}
$status = emsSectionStatus($pdo, $employee);
$readyToSubmit = emsIsReadyForPreview($status);
$othersComplete = true;
$otherIncomplete = [];
foreach ($status as $key => $section) {
    if ($key === 'esign') {
        continue;
    }
    if ($section['required'] && !$section['done']) {
        $othersComplete = false;
        $otherIncomplete[] = $section;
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
    <title>EMS - eSign & Initial</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <link rel="stylesheet" href="css/ems.css?v=2">
    <style>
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
            <a href="ems_family.php" class="sticky-tab">Family</a>
            <a href="ems_education.php" class="sticky-tab">Education</a>
            <a href="ems_sign.php" class="sticky-tab active">eSign & Initial</a>
        </div>
        <div class="panel" style="border-top-left-radius: 0;">
            <div class="panel-header">
                <h2 style="margin: 0;">eSign & Initial</h2>
            </div>
            <?php if (isset($_GET['saved'])): ?>
            <div style="margin: 0 0 20px; padding: 12px 24px; background: var(--ok-bg); border: 1px solid var(--ok-border); border-radius: 8px; color: var(--ok-hover); font-weight: 500;">
                Signature & initials saved successfully!
            </div>
            <?php endif; ?>
            <form id="signForm" action="ems_sign_action.php" method="POST" style="padding: 30px 24px;">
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
                <p style="margin: 0 0 20px; color: var(--muted); font-size: 0.95rem;">Confirm your name, signature & initial</p>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; margin-bottom: 24px;">
                    <div>
                        <label class="form-label">Full Name</label>
                        <input type="text" name="full_name" id="fullNameInput" required placeholder="e.g. Ali Ahmad" class="form-input" value="<?= htmlspecialchars($employee['full_name'] ?? '') ?>">
                    </div>
                    <div>
                        <label class="form-label">Initials</label>
                        <input type="text" name="initials" required placeholder="e.g. AA" class="form-input" value="<?= htmlspecialchars($employee['initials_text'] ?? '') ?>">
                    </div>
                    <div>
                        <label class="form-label">Date</label>
                        <input type="date" name="sign_date" required class="form-input" value="<?= date('Y-m-d') ?>">
                    </div>
                </div>
                <div style="grid-column: 1 / -1; margin-bottom: 24px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <label class="form-label" style="margin-bottom: 0;">Signature</label>
                        <button type="button" id="clearSignatureBtn" style="background: none; border: 1px solid var(--border); border-radius: 8px; padding: 6px 14px; font-size: 0.85rem; color: var(--text); cursor: pointer;">Clear & Redo</button>
                    </div>
                    <div style="border: 1px solid var(--border); border-radius: 8px; background: var(--surface); padding: 8px;">
                        <canvas id="signatureCanvas" width="900" height="220" style="width: 100%; height: 200px; display: block; background: #fff; border-radius: 8px; cursor: crosshair; touch-action: none;"></canvas>
                    </div>
                    <div id="signatureHint" style="font-size: 0.8rem; color: var(--muted); margin-top: 6px;">Draw your signature above using your mouse, stylus, or finger.</div>
                    <input type="hidden" name="signature_data" id="signatureData">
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
                                <input type="hidden" name="initials_font" id="initialsFontInput" value="'Brush Script MT', 'Segoe Script', cursive">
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
                <?php if (!$othersComplete): ?>
                    <div style="margin-top: 20px; padding: 16px 20px; background: var(--info-bg); border: 1px solid var(--info-border); border-radius: 8px; color: var(--primary);">
                        <strong>Save the other sections first.</strong> Your form can only be
                        submitted once these are complete:
                        <ul style="margin: 10px 0 0; padding-left: 20px;">
                            <?php foreach ($otherIncomplete as $section): ?>
                                <li>
                                    <a href="<?= htmlspecialchars($section['page'], ENT_QUOTES, 'UTF-8') ?>" style="color: var(--primary); font-weight: 600;">
                                        <?= htmlspecialchars($section['label'], ENT_QUOTES, 'UTF-8') ?>
                                    </a>
                                    &mdash; <?= htmlspecialchars(implode(', ', $section['missing']), ENT_QUOTES, 'UTF-8') ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <div class="form-footer">
                    <a href="ems_education.php" class="back-link" style="font-size: 1rem;">&larr; Previous</a>
                    <div style="display: flex; gap: 12px;">

                        <?php if ($othersComplete): ?>
                            <button type="submit" name="action" value="submit" formaction="ems_sign_action.php" class="action-btn clock-in" style="padding: 12px 28px; border-radius: 8px;">Submit Form &rarr;</button>
                        <?php else: ?>
                            <a href="<?= htmlspecialchars($otherIncomplete[0]['page'], ENT_QUOTES, 'UTF-8') ?>" class="action-btn clock-in" style="padding: 12px 28px; border-radius: 8px;">
                                Continue with <?= htmlspecialchars($otherIncomplete[0]['label'], ENT_QUOTES, 'UTF-8') ?> &rarr;
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
    </div>
    <script>
        const canvas = document.getElementById('signatureCanvas');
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
        const fullNameInput = document.getElementById('fullNameInput');
        const initialsInput = document.querySelector('input[name="initials"]');
        const changeStyleBtn = document.getElementById('changeStyleBtn');
        const fontStylePicker = document.getElementById('fontStylePicker');
        const initialsFontInput = document.getElementById('initialsFontInput');
        const termsCheckbox = document.getElementById('terms');
        const termsBox = document.getElementById('termsBox');
        const termsError = document.getElementById('termsError');
        const fontStyleOptions = document.querySelectorAll('.fontStyleOption');
        const fontSamples = document.querySelectorAll('.fontStyleSample');
        let signatureRefCode = null;
        const savedSignature = "<?= htmlspecialchars($employee['esign_data'] ?? '') ?>";
        const savedInitials = "<?= htmlspecialchars($employee['initials_text'] ?? '') ?>";
        const savedFont = "<?= htmlspecialchars($employee['initials_font'] ?? '\'Brush Script MT\', \'Segoe Script\', cursive') ?>";
        function generateRefCode() {
            const chars = '0123456789ABCDEF';
            let code = '';
            for (let i = 0; i < 12; i++) {
                code += chars[Math.floor(Math.random() * chars.length)];
            }
            return code + '...';
        }
        let drawing = false;
        let hasSignature = false;
        let points = [];
        let lastTime = 0;
        const MIN_WIDTH = 1.2;
        const MAX_WIDTH = 3.5;
        const LIVE_INK_WIDTH = 2;
        const VELOCITY_FILTER_WEIGHT = 0.7;
        let lastVelocity = 0;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = 'var(--text)';
        ctx.fillStyle = 'var(--text)';
        function getCanvasPoint(evt) {
            const rect = canvas.getBoundingClientRect();
            const scaleX = canvas.width / rect.width;
            const scaleY = canvas.height / rect.height;
            const clientX = evt.touches ? evt.touches[0].clientX : evt.clientX;
            const clientY = evt.touches ? evt.touches[0].clientY : evt.clientY;
            return {
                x: (clientX - rect.left) * scaleX,
                y: (clientY - rect.top) * scaleY,
                time: Date.now()
            };
        }
        function calculateVelocity(point, prevPoint) {
            const dt = point.time - prevPoint.time;
            if (dt <= 0) return 0;
            const dx = point.x - prevPoint.x;
            const dy = point.y - prevPoint.y;
            const distance = Math.sqrt(dx * dx + dy * dy);
            return distance / dt;
        }
        function getLineWidth(velocity) {
            lastVelocity = VELOCITY_FILTER_WEIGHT * lastVelocity + (1 - VELOCITY_FILTER_WEIGHT) * velocity;
            const width = MAX_WIDTH - lastVelocity * 80;
            return Math.max(MIN_WIDTH, Math.min(MAX_WIDTH, width));
        }
        function addPoint(point) {
            points.push(point);
        }
        function clearPoints() {
            points = [];
            lastVelocity = 0;
        }
        function smoothPoints(pts) {
            if (pts.length < 3) return pts;
            const smoothed = [pts[0]];
            for (let i = 1; i < pts.length - 1; i++) {
                const prev = pts[i - 1];
                const curr = pts[i];
                const next = pts[i + 1];
                const x = (prev.x + curr.x + next.x) / 3;
                const y = (prev.y + curr.y + next.y) / 3;
                const time = (prev.time + curr.time + next.time) / 3;
                smoothed.push({ x, y, time });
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
                const velocity = calculateVelocity(curr, smoothed[i - 1]);
                const width = getLineWidth(velocity);
                ctx.lineWidth = width;
                const xc = (curr.x + next.x) / 2;
                const yc = (curr.y + next.y) / 2;
                ctx.quadraticCurveTo(curr.x, curr.y, xc, yc);
            }
            const last = smoothed[smoothed.length - 1];
            const velocity = calculateVelocity(last, smoothed[smoothed.length - 2]);
            ctx.lineWidth = getLineWidth(velocity);
            ctx.lineTo(last.x, last.y);
            ctx.stroke();
        }
        function getTrimmedDataUrl() {
            const fullData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const pixels = fullData.data;
            let minX = canvas.width, minY = canvas.height, maxX = 0, maxY = 0;
            let found = false;
            for (let y = 0; y < canvas.height; y++) {
                for (let x = 0; x < canvas.width; x++) {
                    const alpha = pixels[(y * canvas.width + x) * 4 + 3];
                    if (alpha > 10) {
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
            const maxExportWidth = 600;
            const outW = Math.min(cropW, maxExportWidth);
            const outH = Math.max(1, Math.round(cropH * outW / cropW));
            const trimmed = document.createElement('canvas');
            trimmed.width = outW;
            trimmed.height = outH;
            const trimmedCtx = trimmed.getContext('2d');
            trimmedCtx.drawImage(canvas, minX, minY, cropW, cropH, 0, 0, outW, outH);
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
            if (!signatureRefCode) {
                signatureRefCode = generateRefCode();
            }
            previewRefCode.textContent = signatureRefCode;
            signaturePreviewBox.style.display = 'block';
            refreshWrapVisibility();
        }
        function updateInitialsPreview() {
            const initialsText = initialsInput.value.trim();
            if (!initialsText) {
                initialsPreviewBox.style.display = 'none';
                refreshWrapVisibility();
                return;
            }
            previewInitials.textContent = initialsText;
            updateFontSampleText(initialsText);
            initialsPreviewBox.style.display = 'block';
            refreshWrapVisibility();
        }
        function updateFontSampleText(text) {
            fontSamples.forEach(function(sample) {
                sample.textContent = text || 'Aa';
            });
        }
        function startDraw(evt) {
            drawing = true;
            hasSignature = true;
            const point = getCanvasPoint(evt);
            clearPoints();
            addPoint(point);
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
                ctx.beginPath();
                ctx.moveTo(previous.x, previous.y);
                ctx.lineTo(point.x, point.y);
                ctx.lineWidth = LIVE_INK_WIDTH;
                ctx.stroke();
            }
            addPoint(point);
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
        initialsInput.addEventListener('input', function() {
            updateInitialsPreview();
        });
        initialsInput.addEventListener('change', function() {
            updateInitialsPreview();
        });
        initialsInput.addEventListener('blur', function() {
            updateInitialsPreview();
        });
        window.addEventListener('load', function() {
            if (savedSignature) {
                const img = new Image();
                img.onload = function() {
                    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                    hasSignature = true;
                    signatureData.value = savedSignature;
                    signatureRefCode = "<?= htmlspecialchars($employee['signature_ref'] ?? '') ?>";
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
                fontStyleOptions.forEach(function(opt) {
                    opt.style.borderColor = '#D3DAE5';
                });
                option.style.borderColor = '#33629B';
                fontStylePicker.style.display = 'none';
            });
        });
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
        signForm.addEventListener('submit', function(evt) {
            if (!hasSignature) {
                evt.preventDefault();
                signatureHint.textContent = 'Please draw your signature before submitting.';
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
    </script>
</body>
</html>