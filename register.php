<?php
require 'db.php';

$message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = $_POST['full_name'];
    $email = $_POST['email'];
    $password = $_POST['password'];
    $course = $_POST['course'];
    $target_hours = $_POST['target_hours'];
    $start_date = $_POST['start_date'];

    // Check if email already exists
    $stmt = $pdo->prepare("SELECT trainee_id FROM Trainees WHERE email = ?");
    $stmt->execute([$email]);
    
    if ($stmt->rowCount() > 0) {
        $message = "Email already exists!";
    } else {
        // Hash the password for security
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        $sql = "INSERT INTO Trainees (full_name, email, password_hash, course, target_ojt_hours, start_date) 
                VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql);
        
        if ($stmt->execute([$name, $email, $hashed_password, $course, $target_hours, $start_date])) {
            // Redirect to login page on success
            header("Location: login.php?success=1");
            exit;
        } else {
            $message = "Registration failed.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Register - OJT Tracker</title>
    <style>
        body { font-family: sans-serif; background: #f4f4f9; display: flex; justify-content: center; padding-top: 50px; }
        .box { background: white; padding: 2rem; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); width: 350px; }
        input { width: 100%; padding: 10px; margin: 8px 0; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box;}
        button { width: 100%; padding: 10px; background: #10b981; color: white; border: none; border-radius: 4px; cursor: pointer; }
        button:hover { background: #059669; }
        .error { color: red; font-size: 0.9em; text-align: center; margin-bottom: 10px; }
        h2 { text-align: center; margin-top: 0; }
        .link { text-align: center; margin-top: 15px; font-size: 0.9em; }
    </style>
</head>
<body>
    <div class="box">
        <h2>Student Registration</h2>
        <?php if ($message): ?><p class="error"><?= $message ?></p><?php endif; ?>
        
        <form method="POST">
            <label>Full Name</label>
            <input type="text" name="full_name" required>

            <label>Course</label>
            <input type="text" name="course" placeholder="e.g. BSIT" required>

            <label>Target OJT Hours</label>
            <input type="number" name="target_hours" placeholder="e.g. 600" required>

            <label>Start Date</label>
            <input type="date" name="start_date" required>

            <label>Email</label>
            <input type="email" name="email" required>

            <label>Password</label>
            <input type="password" name="password" required>

            <button type="submit">Create Account</button>
        </form>
        <div class="link">
            Already have an account? <a href="login.php">Log in here</a>
        </div>
    </div>
</body>
</html>