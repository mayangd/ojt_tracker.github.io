<?php
require 'db.php';

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'];
    $password = $_POST['password'];

    $stmt = $pdo->prepare("SELECT * FROM Trainees WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // Verify Password
    if ($user && password_verify($password, $user['password_hash'])) {
        // Set Session Variables
        $_SESSION['user_id'] = $user['trainee_id'];
        $_SESSION['user_name'] = $user['full_name'];
        $_SESSION['target_hours'] = $user['target_ojt_hours'];
        
        // Redirect to the Attendance Page (index.php)
        header("Location: index.php");
        exit;
    } else {
        $error = "Invalid email or password.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Login - OJT Tracker</title>
    <style>
        body { font-family: sans-serif; background: #f4f4f9; display: flex; justify-content: center; padding-top: 100px; }
        .box { background: white; padding: 2rem; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.1); width: 300px; }
        input { width: 100%; padding: 10px; margin: 10px 0; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box;}
        button { width: 100%; padding: 10px; background: #2563eb; color: white; border: none; border-radius: 4px; cursor: pointer; }
        button:hover { background: #1d4ed8; }
        .error { color: red; text-align: center; margin-bottom: 10px; }
        h2 { text-align: center; margin-top: 0; }
        .link { text-align: center; margin-top: 15px; font-size: 0.9em; }
        .success-msg { color: green; text-align: center; margin-bottom: 10px;}
    </style>
</head>
<body>
    <div class="box">
        <h2>Login</h2>
        
        <?php if (isset($_GET['success'])): ?>
            <p class="success-msg">Account created! Please log in.</p>
        <?php endif; ?>

        <?php if ($error): ?><p class="error"><?= $error ?></p><?php endif; ?>

        <form method="POST">
            <label>Email</label>
            <input type="email" name="email" required>

            <label>Password</label>
            <input type="password" name="password" required>

            <button type="submit">Log In</button>
        </form>
        <div class="link">
            No account yet? <a href="register.php">Register here</a>
        </div>
    </div>
</body>
</html>