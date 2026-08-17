<?php
session_start();
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}
require_once 'db.php';
$message = "";
$message_type = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $message = "Please fill in all fields.";
        $message_type = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $message_type = "error";
    } elseif (strlen($password) < 6) {
        $message = "Password must be at least 6 characters long.";
        $message_type = "error";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email");
            $stmt->execute(['email' => $email]);
            if ($stmt->fetch()) {
                $message = "This email is already registered.";
                $message_type = "error";
            } else {
                $hashed_password = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare("INSERT INTO users (email, password) VALUES (:email, :password)");
                $stmt->execute(['email' => $email, 'password' => $hashed_password]);
                $message = "Registration successful! You can now log in.";
                $message_type = "success";
            }
        } catch (PDOException $e) {
            $message = "An error occurred. Please try again.";
            $message_type = "error";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inovasi Agriplot - Register</title>
    <link href="https://googleapis.com" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Inter', sans-serif; }
        body { background-color: #0b0a0f; color: #ffffff; display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 20px; }
        .reg-container { width: 100%; max-width: 420px; background: rgba(255, 255, 255, 0.03); border: 1px solid rgba(255, 255, 255, 0.08); backdrop-filter: blur(10px); padding: 40px; border-radius: 24px; }
        .reg-header { text-align: center; margin-bottom: 32px; }
        .reg-header h1 { font-size: 1.8rem; font-weight: 600; margin-bottom: 8px; }
        .reg-header p { color: #9aa0ac; font-size: 0.9rem; }
        .alert { padding: 12px 16px; border-radius: 10px; font-size: 0.85rem; margin-bottom: 24px; text-align: center; border: 1px solid; }
        .alert-error { background: rgba(232, 115, 74, 0.15); color: #e8734a; border-color: rgba(232, 115, 74, 0.2); }
        .alert-success { background: rgba(47, 158, 92, 0.15); color: #2f9e5c; border-color: rgba(47, 158, 92, 0.2); }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-size: 0.85rem; font-weight: 500; color: #cfcfcf; margin-bottom: 8px; }
        .form-group input { width: 100%; padding: 14px 16px; background: rgba(255, 255, 255, 0.05); border: 1px solid rgba(255, 255, 255, 0.12); border-radius: 12px; color: #ffffff; font-size: 0.95rem; outline: none; }
        .form-group input:focus { border-color: #38bdf8; }
        .btn-submit { width: 100%; padding: 14px; background: #ffffff; color: #000000; border: none; border-radius: 100px; font-size: 0.95rem; font-weight: 600; cursor: pointer; margin-top: 10px; }
        .reg-footer { text-align: center; margin-top: 24px; font-size: 0.85rem; color: #9aa0ac; }
        .reg-footer a { color: #38bdf8; text-decoration: none; font-weight: 500; }
    </style>
</head>
<body>
    <div class="reg-container">
        <div class="reg-header">
            <h1>Create Account</h1>
            <p>Join Agriplot Sustainable Supply Chains</p>
        </div>
        <?php if (!empty($message)): ?>
            <div class="alert alert-<?php echo $message_type; ?>"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <form action="register.php" method="POST">
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" required placeholder="name@company.com">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="At least 6 characters">
            </div>
            <button type="submit" class="btn-submit">Sign Up</button>
        </form>
        <div class="reg-footer">
            Already have an account? <a href="login.php">Sign In</a>
        </div>
    </div>
</body>
</html>
