<?php
ob_start();
require_once 'auth.php';
requireLogin();
requireQuickAccess('ems');
$submittedAt = $_SESSION['ems_submitted_at'] ?? null;
unset($_SESSION['ems_submitted_at']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EMS - Submission Successful</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <link rel="stylesheet" href="css/ems.css?v=2">
    <style>
        .success-container {
            max-width: 600px;
            margin: 60px auto;
            padding: 40px;
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 8px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(30, 45, 72, 0.08);
        }
        .success-icon {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: var(--ok-bg);
            border: 2px solid var(--ok-border);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 24px;
            font-size: 2.5rem;
            color: var(--ok-hover);
        }
        .success-container h1 {
            margin: 0 0 12px;
            color: var(--text);
            font-size: 1.75rem;
        }
        .success-container p {
            margin: 0 0 32px;
            color: var(--muted);
            font-size: 1.05rem;
            line-height: 1.6;
        }
        .action-btn {
            padding: 14px 32px;
            border-radius: 8px;
            font-weight: 600;
            text-decoration: none;
            display: inline-block;
            border: none;
            cursor: pointer;
            font-size: 1rem;
        }
        .action-btn.primary {
            background: var(--primary);
            color: #fff;
        }
        .action-btn.primary:hover {
            background: var(--primary);
        }
        .action-btn.secondary {
            background: var(--border);
            color: var(--text);
            margin-left: 12px;
        }
        .action-btn.secondary:hover {
            background: var(--border);
        }
        .reference-box {
            margin-top: 32px;
            padding: 20px;
            background: var(--ok-bg);
            border: 1px solid var(--ok-border);
            border-radius: 8px;
            font-size: 0.95rem;
        }
        .reference-box strong {
            color: var(--ok-hover);
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    <div class="page">
        <div class="topbar">
            <h1>Employee Management</h1>
        </div>
        <div class="success-container">
            <div class="success-icon">✓</div>
            <h1>Information Submitted Successfully!</h1>
            <p>
                Your employee information has been reviewed and submitted.
                All sections including personal details, employment, family, education, and e-signature have been recorded.
            </p>
            <div class="reference-box">
                <strong>Reference ID:</strong> EMP-<?= str_pad($_SESSION['user_id'] ?? 0, 6, '0', STR_PAD_LEFT) ?><br>
                <strong>Submitted:</strong> <?= $submittedAt ? date('d M Y, h:i A', strtotime($submittedAt)) : date('d M Y, h:i A') ?><br>
                <strong>Status:</strong> <span style="color: var(--ok-hover); font-weight: 600;">Complete</span>
            </div>
            <div style="margin-top: 32px;">
                <a href="index.php" class="action-btn primary">Back to Dashboard</a>
                <a href="ems_view.php" class="action-btn secondary">View EMS</a>
            </div>
        </div>
    </div>
</body>
</html>
