<?php
// --- 1. SETUP & AUTHENTICATION ---
require 'db.php'; // Contains DB connection and session_start()

// Redirect to login if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$trainee_id = $_SESSION['user_id'];
$user_name  = $_SESSION['user_name'];
$message    = "";
$msg_type   = "";

// --- 2. ATTENDANCE LOGIC FUNCTION ---
function logAttendance($pdo, $trainee_id, $date_input, $time_in, $time_out, $is_overtime_allowed) {
    // A. Check Weekends
    $day_of_week = date('N', strtotime($date_input));
    if ($day_of_week >= 6) { // 6=Sat, 7=Sun
        return ["status" => "error", "message" => "Weekends are not allowed."];
    }

    // B. Check for Duplicate Date
    $stmt = $pdo->prepare("SELECT log_id FROM Attendance WHERE trainee_id = ? AND work_date = ?");
    $stmt->execute([$trainee_id, $date_input]);
    if ($stmt->rowCount() > 0) {
        return ["status" => "error", "message" => "You have already logged attendance for this date."];
    }

    // C. Calculate Duration
    $start = strtotime($date_input . ' ' . $time_in);
    $end   = strtotime($date_input . ' ' . $time_out);
    $hours_worked = ($end - $start) / 3600;

    if ($hours_worked <= 0) {
        return ["status" => "error", "message" => "Time Out must be later than Time In."];
    }

    // D. Apply 8-Hour Rule
    $note = "";
    if ($hours_worked > 8 && !$is_overtime_allowed) {
        $final_hours = 8.0;
        $note = "(Capped at 8 hours)";
    } else {
        $final_hours = round($hours_worked, 2);
    }

    // E. Check Total Target (Auto-Stop Rule)
    // Get current progress
    $stmt = $pdo->prepare("
        SELECT t.target_ojt_hours, COALESCE(SUM(a.hours_worked), 0) as current_total 
        FROM Trainees t 
        LEFT JOIN Attendance a ON t.trainee_id = a.trainee_id 
        WHERE t.trainee_id = ? 
        GROUP BY t.trainee_id
    ");
    $stmt->execute([$trainee_id]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);

    $target  = $stats['target_ojt_hours'];
    $current = $stats['current_total'];

    if ($current >= $target) {
        return ["status" => "error", "message" => "Target Reached! You have completed your OJT."];
    }

    // Cap at target if this entry exceeds it
    if (($current + $final_hours) > $target) {
        $final_hours = $target - $current;
        $note = "(Adjusted to finish OJT exactly)";
    }

    // F. Save to DB
    $sql = "INSERT INTO Attendance (trainee_id, work_date, time_in, time_out, hours_worked, is_overtime) 
            VALUES (?, ?, ?, ?, ?, ?)";
    $stmt = $pdo->prepare($sql);
    
    if ($stmt->execute([$trainee_id, $date_input, $time_in, $time_out, $final_hours, $is_overtime_allowed])) {
        return ["status" => "success", "message" => "Logged " . $final_hours . " hours successfully. " . $note];
    } else {
        return ["status" => "error", "message" => "Database error."];
    }
}

// --- 3. HANDLE FORM SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $date = $_POST['work_date'];
    $in   = $_POST['time_in'];
    $out  = $_POST['time_out'];
    $is_overtime = isset($_POST['extend_time']) ? 1 : 0;

    $result = logAttendance($pdo, $trainee_id, $date, $in, $out, $is_overtime);
    $message = $result['message'];
    $msg_type = $result['status'];
}

// --- 4. FETCH DASHBOARD DATA (For Display) ---
$stmt = $pdo->prepare("
    SELECT 
        target_ojt_hours, 
        COALESCE(SUM(hours_worked), 0) as total_rendered,
        COUNT(log_id) as days_worked
    FROM Trainees t
    LEFT JOIN Attendance a ON t.trainee_id = a.trainee_id
    WHERE t.trainee_id = ?
");
$stmt->execute([$trainee_id]);
$dashboard = $stmt->fetch(PDO::FETCH_ASSOC);

$target   = $dashboard['target_ojt_hours'];
$rendered = $dashboard['total_rendered'];
$days     = $dashboard['days_worked'];
$remaining = max(0, $target - $rendered);
$percentage = ($target > 0) ? min(100, round(($rendered / $target) * 100)) : 0;

// Fetch Recent Logs (Last 5)
$stmtLogs = $pdo->prepare("SELECT * FROM Attendance WHERE trainee_id = ? ORDER BY work_date DESC LIMIT 5");
$stmtLogs->execute([$trainee_id]);
$recent_logs = $stmtLogs->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - OJT Tracker</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; margin: 0; padding: 20px; }
        .container { max-width: 900px; margin: 0 auto; }
        
        /* Header */
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .header h2 { margin: 0; color: #333; }
        .logout-btn { background: #ef4444; color: white; padding: 8px 15px; text-decoration: none; border-radius: 4px; font-size: 14px; }
        
        /* Dashboard Cards */
        .stats-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-bottom: 25px; }
        .card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); text-align: center; }
        .card h3 { margin: 0; font-size: 2em; color: #2563eb; }
        .card p { margin: 5px 0 0; color: #666; font-size: 0.9em; }
        
        /* Main Content Layout */
        .main-content { display: grid; grid-template-columns: 1fr 2fr; gap: 20px; }
        
        /* Form Section */
        .form-box { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); height: fit-content; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; color: #444; font-weight: 500; }
        input[type="date"], input[type="time"] { width: 100%; padding: 8px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }
        button { width: 100%; padding: 10px; background: #2563eb; color: white; border: none; border-radius: 4px; cursor: pointer; margin-top: 10px; }
        button:hover { background: #1d4ed8; }

        /* Table Section */
        .table-box { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 10px; text-align: left; border-bottom: 1px solid #eee; }
        th { background-color: #f8fafc; color: #555; font-size: 0.9em; }
        
        /* Alerts */
        .alert { padding: 10px; border-radius: 4px; margin-bottom: 15px; text-align: center; }
        .success { background: #d1fae5; color: #065f46; }
        .error { background: #fee2e2; color: #991b1b; }
        
        /* Progress Bar */
        .progress-container { background: #e5e7eb; border-radius: 10px; height: 10px; margin-top: 10px; overflow: hidden; }
        .progress-bar { height: 100%; background: #10b981; width: <?= $percentage ?>%; transition: width 0.3s ease; }
    </style>
</head>
<body>

<div class="container">
    <div class="header">
        <div>
            <h2>Hello, <?= htmlspecialchars($user_name) ?></h2>
            <span style="color: #666; font-size: 0.9em;">Student Trainee</span>
        </div>
        <a href="logout.php" class="logout-btn">Logout</a>
    </div>

    <div class="stats-grid">
        <div class="card">
            <h3><?= $rendered ?></h3>
            <div class="progress-container">
                <div class="progress-bar"></div>
            </div>
            <p>Hours Rendered</p>
        </div>
        <div class="card">
            <h3><?= $remaining ?></h3>
            <p>Hours Remaining</p>
        </div>
        <div class="card">
            <h3><?= $days ?></h3>
            <p>Days Worked</p>
        </div>
    </div>

    <div class="main-content">
        <div class="form-box">
            <h3 style="margin-top:0;">Log Attendance</h3>
            
            <?php if ($message): ?>
                <div class="alert <?= $msg_type; ?>">
                    <?= htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <?php if ($remaining <= 0): ?>
                <div class="alert success">
                    <strong>Congratulations!</strong><br>You have completed your OJT hours.
                </div>
            <?php else: ?>
                <form method="POST" id="attendanceForm">
    <div class="form-group">
        <label>Date</label>
        <input type="date" id="work_date" name="work_date" required>
    </div>
    
    <div class="form-group">
        <label>Time In</label>
        <input type="time" id="time_in" name="time_in" required>
    </div>
    
    <div class="form-group">
        <label>Time Out</label>
        <input type="time" id="time_out" name="time_out" required>
    </div>
    
    <div class="form-group" style="display:flex; align-items:center; gap:8px;">
        <input type="checkbox" id="extend_box" name="extend_time" style="width:auto;">
        <label for="extend_box" style="margin:0; font-weight:normal; cursor:pointer;">Extend (> 8 hours)?</label>
    </div>
    
    <button type="submit">Submit Log</button>
</form>
            <?php endif; ?>
        </div>

        <div class="table-box">
            <h3 style="margin-top:0;">Recent Activity</h3>
            <?php if (count($recent_logs) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>In</th>
                        <th>Out</th>
                        <th>Hours</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
    <?php foreach ($recent_logs as $log): ?>
    <?php 
        // Calculate the ACTUAL raw hours based on time in/out
        $in_time = strtotime($log['time_in']);
        $out_time = strtotime($log['time_out']);
        $raw_duration = ($out_time - $in_time) / 3600;
    ?>
    <tr>
        <td><?= htmlspecialchars($log['work_date']) ?></td>
        
        <td><?= htmlspecialchars(date('h:i A', $in_time)) ?></td>
        <td><?= htmlspecialchars(date('h:i A', $out_time)) ?></td>
        
        <td style="font-weight:bold; color: #333;">
            <?= $log['hours_worked'] ?>
        </td>

        <td>
            <?php if($log['is_overtime']): ?>
                <span style="background:#dbeafe; color:#1e40af; padding:4px 8px; border-radius:12px; font-size:0.85em; font-weight:600;">
                    Extended
                </span>
            <?php elseif ($raw_duration > 8.05 && $log['hours_worked'] == 8): ?>
                <span style="background:#ffedd5; color:#9a3412; padding:4px 8px; border-radius:12px; font-size:0.85em; font-weight:600;">
                    Capped at 8h
                </span>
            <?php else: ?>
                <span style="background:#f3f4f6; color:#374151; padding:4px 8px; border-radius:12px; font-size:0.85em; font-weight:600;">
                    Regular
                </span>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
</tbody>
            </table>
            <?php else: ?>
                <p style="color:#888; text-align:center;">No logs yet.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
    // Disable Weekends
    const picker = document.getElementById('work_date');
    if(picker) {
        picker.addEventListener('input', function(e){
            var day = new Date(this.value).getUTCDay();
            if([6,0].includes(day)){
                e.preventDefault();
                this.value = '';
                alert('Weekends are not allowed per requirements.');
            }
        });
    }
</script>

</body>
</html>

<script>
    // 1. Calendar Logic (Existing)
    const picker = document.getElementById('work_date');
    if(picker) {
        picker.addEventListener('input', function(e){
            var day = new Date(this.value).getUTCDay();
            if([6,0].includes(day)){
                e.preventDefault();
                this.value = '';
                alert('Weekends are not allowed per requirements.');
            }
        });
    }

    // 2. NEW: Overtime Warning Logic
    document.getElementById('attendanceForm').addEventListener('submit', function(e) {
        // Get values
        var timeIn = document.getElementById('time_in').value;
        var timeOut = document.getElementById('time_out').value;
        var isExtended = document.getElementById('extend_box').checked;

        if(timeIn && timeOut) {
            // Convert times to Date objects to calculate difference
            // We use a dummy date (01/01/1970) just to compare times
            var d1 = new Date("1970-01-01 " + timeIn);
            var d2 = new Date("1970-01-01 " + timeOut);

            // Calculate difference in hours
            var diffMs = d2 - d1;
            var diffHrs = diffMs / (1000 * 60 * 60);

            // LOGIC CHECK:
            // If hours > 8 AND checkbox is NOT checked
            if (diffHrs > 8 && !isExtended) {
                e.preventDefault(); // STOP the form from saving
                
                // Show Warning
                var proceed = confirm(
                    "WARNING:\n\n" +
                    "You have entered " + diffHrs.toFixed(2) + " hours, which is more than the standard 8 hours.\n\n" +
                    "You did NOT check the 'Extend' box, so this will be saved as 8.0 hours only.\n\n" +
                    "Click OK to save as 8 hours.\n" +
                    "Click CANCEL to go back and check the box."
                );

                // If they clicked "Cancel", we stop. 
                // If they clicked "OK", the code continues and submits the form naturally.
                if (!proceed) {
                    return; 
                } else {
                    // Manually submit if they said OK (optional, but ensures flow)
                    this.submit();
                }
            }
        }
    });
</script>