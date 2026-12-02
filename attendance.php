<?php
require_once 'auth.php';
require_once 'db.php';
requireLogin();
requireQuickAccess('attendance');
?>
<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
$pdo = getDB();
$userId = $_SESSION['user_id'];
$dates = [
    'today' => date('Y-m-d'),
    'day1'  => date('Y-m-d', strtotime('-1 day')),
    'day2'  => date('Y-m-d', strtotime('-2 days')),
];
$stmt = $pdo->prepare(
    'SELECT clock_date, clock_in_time, clock_out_time, status
     FROM attendance
     WHERE user_id = ? AND clock_date IN (?, ?, ?)
     ORDER BY clock_date DESC'
);
$stmt->execute([$userId, $dates['today'], $dates['day1'], $dates['day2']]);
$attendanceByDate = [];
foreach ($stmt->fetchAll() as $row) {
    $attendanceByDate[$row['clock_date']] = $row;
}
function formatClockTime($time) {
    return $time ? date('h:i A', strtotime($time)) : '--:--';
}
function renderStatusBadge($status) {
    if ($status === 'Complete') {
        return '<span class="status in">Complete</span>';
    }
    if ($status === 'Clock in') {
        return '<span class="status in">Clock in</span>';
    }
    if ($status === 'Not Complete') {
        return '<span class="status out">Not Complete</span>';
    }
    return '<span class="status">Pending</span>';
}
$todayRecord = $attendanceByDate[$dates['today']] ?? null;
$hasClockedIn = $todayRecord && $todayRecord['clock_in_time'] !== null;
$hasClockedOut = $todayRecord && $todayRecord['clock_out_time'] !== null;
$quickAccess = $_SESSION['quick_access'] ?? null;
$isQuickAccess = isset($_SESSION['is_quick_access']) && $_SESSION['is_quick_access'] === true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <link rel="icon" href="img/kmcwave_favicon.png" type="image/png">
    <link rel="apple-touch-icon" href="img/kmcwave_favicon.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendance</title>
    <link rel="stylesheet" href="css/style.css?v=15">
</head>
<body>
    <?php include 'header.php'; ?>
    <div class="page">
        <div class="topbar">
            <h1>Attendance</h1>
            <div class="topbar-right">
                <?php if ($quickAccess !== 'attendance'): ?>
                    <a href="index.php" class="back-link">&larr; Back to Dashboard</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="clock-card">
            <div class="user-row" style="text-align: center; width: 100%; margin-bottom: 24px;">
                <div class="employee-name" style="text-align: center; width: 100%; display: block; font-size: 1.6rem; font-weight: bold;"><?php echo htmlspecialchars($_SESSION['full_name'] ?? $_SESSION['username'] ?? ''); ?></div>
            </div>
            <div class="time-box">
                <div class="time-label">Current Time</div>
                <div class="time-value" id="currentTime"><?php echo date('l, d M Y, h:i:s A'); ?></div>
            </div>
            <div class="location-box">
                <span class="location-label">Office Location (Pinned)</span>
                <div class="location-value" id="officeLocation">6.149338162027305, 100.3695158379911</div>
                <div class="location-value" id="locationValue" style="margin-top: 8px;">Detecting current location...</div>
            </div>
            <div class="actions">
                <button class="action-btn clock-in" type="button" <?php echo $hasClockedIn ? 'disabled style="opacity:0.5;cursor:not-allowed;"' : ''; ?>>Clock In</button>
                <button class="action-btn clock-out" type="button" <?php echo (!$hasClockedIn || $hasClockedOut) ? 'disabled style="opacity:0.5;cursor:not-allowed;"' : ''; ?>>Clock Out</button>
            </div>
            <div id="locationMessage" class="message"></div>
        </div>
        <div class="panel">
            <div class="panel-header">
                <h2>Recent Activity</h2>
                <span>Last 3 Days</span>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Day</th>
                            <th>Clock In</th>
                            <th>Clock Out</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr id="todayRow">
                            <td id="todayDateCell"><?php echo date('M d, Y'); ?></td>
                            <td id="todayDayCell"><?php echo date('l'); ?></td>
                            <td id="todayClockIn"><?php echo formatClockTime($todayRecord['clock_in_time'] ?? null); ?></td>
                            <td id="todayClockOut"><?php echo formatClockTime($todayRecord['clock_out_time'] ?? null); ?></td>
                            <td id="todayStatus"><?php echo renderStatusBadge($todayRecord['status'] ?? null); ?></td>
                        </tr>
                        <tr id="day1Row">
                            <td id="day1DateCell"><?php echo date('M d, Y', strtotime('-1 day')); ?></td>
                            <td id="day1DayCell"><?php echo date('l', strtotime('-1 day')); ?></td>
                            <td id="day1ClockIn"><?php echo formatClockTime($attendanceByDate[$dates['day1']]['clock_in_time'] ?? null); ?></td>
                            <td id="day1ClockOut"><?php echo formatClockTime($attendanceByDate[$dates['day1']]['clock_out_time'] ?? null); ?></td>
                            <td id="day1Status"><?php echo renderStatusBadge($attendanceByDate[$dates['day1']]['status'] ?? null); ?></td>
                        </tr>
                        <tr id="day2Row">
                            <td id="day2DateCell"><?php echo date('M d, Y', strtotime('-2 days')); ?></td>
                            <td id="day2DayCell"><?php echo date('l', strtotime('-2 days')); ?></td>
                            <td id="day2ClockIn"><?php echo formatClockTime($attendanceByDate[$dates['day2']]['clock_in_time'] ?? null); ?></td>
                            <td id="day2ClockOut"><?php echo formatClockTime($attendanceByDate[$dates['day2']]['clock_out_time'] ?? null); ?></td>
                            <td id="day2Status"><?php echo renderStatusBadge($attendanceByDate[$dates['day2']]['status'] ?? null); ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <script src="js/script.js?v=<?php echo time(); ?>"></script>
</body>
</html>
