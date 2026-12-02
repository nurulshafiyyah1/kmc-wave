<?php
require_once 'auth.php';

if (!isset($_SESSION['entered']) && !isset($_GET['entered'])) {
    header('Location: welcome.php');
    exit;
}
if (isset($_GET['entered'])) {
    $_SESSION['entered'] = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — KMC WAVE</title>
    <link rel="stylesheet" href="css/style.css?v=15">
    <style>
        * {
            box-sizing: border-box;
        }
        html, body {
            min-height: 100vh;
            overflow-x: hidden;
            overflow-y: auto;
            margin: 0;
        }
        body {
            min-height: 100vh;
            font-family: 'Segoe UI', Arial, sans-serif;
            background: var(--surface, #F4F6F9);
            color: var(--text, #22303F);
            display: flex;
            flex-direction: column;
        }
        .container {
            flex: 1 0 auto;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 28px 20px;
            overflow: visible;
            min-height: 0;
        }
.cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 28px;
            width: min(1280px, 100%);
        }
        .card {
            background: var(--card, #ffffff);
            border-radius: 12px;
            padding: 36px 48px;
            box-shadow: 0 2px 8px rgba(30, 45, 72, 0.1);
            border: 1px solid var(--border, #D3DAE5);
            text-align: center;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            display: flex;
            flex-direction: column;
            align-items: center;
            min-height: 340px;
        }
        .card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 20px rgba(30, 45, 72, 0.14);
        }
        .card-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 180px;
            width: 100%;
        }
        .card-actions {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            width: 100%;
            margin-top: 24px;
        }
        .card-action-primary {
            width: 100%;
            display: flex;
            justify-content: center;
        }
        .card-action-secondary {
            width: 100%;
            display: flex;
            justify-content: center;
            min-height: 44px;
        }
        .card-action-secondary:empty {
            min-height: 44px;
        }
        .icon {
            width: 68px;
            height: 68px;
            margin: 0 auto 20px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
        }
        .icon svg {
            width: 34px;
            height: 34px;
            fill: currentColor;
        }
        .attendance { background: var(--primary, #33629b); }
        .employees { background: var(--ok, #2f6b4f); }
        .feedback { background: var(--accent, #8a6d3b); }
        .admin { background: var(--brand-deep, #233350); }
        h2 {
            margin: 0 0 10px;
            font-size: 1.2rem;
            color: var(--brand, #2e4468);
        }
        p {
            margin: 0 0 20px;
            font-size: 0.95rem;
            line-height: 1.6;
            color: var(--muted, #5c6b7a);
        }
.open-btn {
            display: inline-block;
            width: 160px;
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            background: var(--primary, #33629b);
            color: #fff;
            font-size: 0.88rem;
            font-weight: 600;
            letter-spacing: 0.02em;
            text-decoration: none;
            cursor: pointer;
            transition: background 0.15s ease;
        }
        .open-btn:hover {
            background: var(--primary-hover, #284c7c);
        }
        .quick-access-btn {
            display: inline-block;
            width: 160px;
            padding: 10px 20px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: transparent;
            color: var(--brand);
            font-size: 0.88rem;
            font-weight: 600;
            letter-spacing: 0.02em;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.15s ease;
        }
.quick-access-btn:hover {
            background: var(--focus-ring);
            border-color: var(--brand);
            color: var(--brand-deep);
        }
@media (max-width: 768px), (max-height: 750px) {
            .container {
                padding: 10px 20px;
            }
            .cards {
                gap: 16px;
            }
            .card {
                padding: 24px 32px;
                min-height: 280px;
            }
            .card-content {
                min-height: 150px;
            }
            .card-actions {
                margin-top: 16px;
            }
            .card-action-secondary {
                min-height: 40px;
            }
            .icon {
                width: 60px;
                height: 60px;
                margin-bottom: 14px;
            }
            .icon svg {
                width: 30px;
                height: 30px;
            }
            h2 {
                font-size: 1.15rem;
                margin-bottom: 8px;
            }
            p {
                font-size: 0.9rem;
                margin-bottom: 14px;
            }
            .open-btn {
                padding: 8px 16px;
                font-size: 0.82rem;
            }
            .quick-access-btn {
                padding: 8px 16px;
                font-size: 0.82rem;
            }
        }
        @media (max-height: 480px) {
            .container {
                padding: 6px 16px;
            }
            .cards {
                grid-template-columns: 1fr;
                gap: 8px;
            }
            .card {
                padding: 8px 14px;
                min-height: 0;
                flex-direction: row;
                align-items: center;
                justify-content: space-between;
                text-align: left;
                gap: 12px;
            }
            .card-content {
                flex: 1;
                min-height: 0;
                justify-content: flex-start;
                padding-right: 12px;
            }
            .card-actions {
                flex-direction: row;
                gap: 8px;
                margin-top: 0;
                flex-shrink: 0;
            }
            .card-action-primary,
            .card-action-secondary {
                width: auto;
                min-height: 0;
            }
            .card-action-secondary:empty {
                display: none;
            }
            .icon {
                width: 32px;
                height: 32px;
                margin: 0 12px 0 0;
                flex-shrink: 0;
            }
            .icon svg {
                width: 18px;
                height: 18px;
            }
            h2 {
                font-size: 0.85rem;
                margin: 0 0 4px;
                flex: none;
            }
            p {
                display: none;
            }
            .open-btn {
                padding: 4px 10px;
                font-size: 0.68rem;
                flex-shrink: 0;
            }
            .quick-access-btn {
                padding: 4px 10px;
                font-size: 0.68rem;
                flex-shrink: 0;
            }
        }
    </style>
</head>
<body>
    <?php include 'header.php'; ?>
    <div class="container">
        <div class="cards">
<div class="card">
                <div class="card-content">
                    <div class="icon attendance">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M9 11a4 4 0 1 1 0-8 4 4 0 0 1 0 8Zm-7 9v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2H2Zm15-9h2a3 3 0 0 1 3 3v1h-2v-1a1 1 0 0 0-1-1h-2v-2Zm3 12h2v2h-2v-2Z"/>
                        </svg>
                    </div>
                    <h2>Attendance</h2>
                    <p>Track employee check-ins, absences, and daily attendance records.</p>
                </div>
                <div class="card-actions">
                    <div class="card-action-primary">
                        <a href="attendance.php" class="open-btn">Open</a>
                    </div>
                    <div class="card-action-secondary">
                        <a href="quick_login.php?module=attendance" class="quick-access-btn">Quick Access</a>
                    </div>
                </div>
            </div>
            <div class="card">
                <div class="card-content">
                    <div class="icon employees">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M16 11a4 4 0 1 1 0-8 4 4 0 0 1 0 8Zm-8 1a4 4 0 1 1 0-8 4 4 0 0 1 0 8Zm0 2c-2.9 0-5 2.1-5 5v1h10v-1c0-2.9-2.1-5-5-5Zm8 0c.5 0 1 .1 1.5.3 2.6 1 4.5 3.2 4.5 6.7v1H22v-1c0-2.5-1.5-4.5-3.6-5.3A5.9 5.9 0 0 1 16 14Z"/>
                        </svg>
                    </div>
                    <h2>Employees Management System</h2>
                    <p>Manage staff profiles, departments, roles, and employee information efficiently.</p>
                </div>
                <div class="card-actions">
                    <div class="card-action-primary">
                        <a href="ems_personal.php" class="open-btn">Open</a>
                    </div>
                    <div class="card-action-secondary">
                        <a href="quick_login.php?module=ems" class="quick-access-btn">Quick Access</a>
                    </div>
                </div>
            </div>
<div class="card">
                <div class="card-content">
                    <div class="icon feedback">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M4 3h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H8l-4 4v-4H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm2 5h12v2H6V8Zm0 4h8v2H6v-2Z"/>
                        </svg>
                    </div>
                    <h2>Feedback</h2>
                    <p>Collect reviews and suggestions to improve workplace communication and performance.</p>
                </div>
                <div class="card-actions">
                    <div class="card-action-primary">
                        <a href="feedback.php" class="open-btn">Open</a>
                    </div>
                    <div class="card-action-secondary"></div>
                </div>
            </div>
<?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
            <div class="card">
                <div class="card-content">
                    <div class="icon admin">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 2l9 4v5.5c0 3-2.4 5.7-5.5 7L12 21l-3.5-2.5C5.4 17.2 3 14.5 3 11.5V6l9-4Zm0 2.4L7 8.4v5.1c0 2.5 1.7 4.7 4 5.2l1 .2 1-.2c2.3-.5 4-2.7 4-5.2V8.4l-4-4Z"/>
                            <circle cx="12" cy="12" r="3.2"/>
                        </svg>
                    </div>
                    <h2>Admin Dashboard</h2>
                    <p>Monitor operational activity, user accounts, and feedback submissions.</p>
                </div>
                <div class="card-actions">
                    <div class="card-action-primary">
                        <a href="admin.php" class="open-btn">Open</a>
                    </div>
                    <div class="card-action-secondary"></div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>

