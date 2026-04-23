<?php
session_start();
require_once 'connection.php';

$error = "";
$success = "";
$step = 'email'; // Tracks the step: 'email' or 'reset'

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['verify_email'])) {
        $email = filter_var($_POST['email'], FILTER_SANITIZE_EMAIL);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Invalid email format.";
        } else {
            // Check if email exists in the users table
            $stmt = $conn->prepare("SELECT user_id, username FROM users WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $stmt->store_result();

            if ($stmt->num_rows > 0) {
                $stmt->bind_result($user_id, $username);
                $stmt->fetch();
                $_SESSION['reset_user_id'] = $user_id;
                $_SESSION['reset_email'] = $email;
                $step = 'reset';
            } else {
                $error = "No account found with that email.";
            }
            $stmt->close();
        }
    } elseif (isset($_POST['reset_password'])) {
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];

        // Validate passwords
        if (strlen($new_password) < 6) {
            $error = "Password must be at least 6 characters long.";
        } elseif ($new_password !== $confirm_password) {
            $error = "Passwords do not match.";
        } elseif (!isset($_SESSION['reset_user_id']) || !isset($_SESSION['reset_email'])) {
            $error = "Invalid reset session. Please start over.";
            $step = 'email';
        } else {
            // Update password in the database
            $user_id = $_SESSION['reset_user_id'];
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
            $stmt->bind_param("si", $new_password, $user_id);

            if ($stmt->execute()) {
                $success = "Password reset successfully. <a href='landing.php?showLogin=true'>Login here</a>.";
                unset($_SESSION['reset_user_id']);
                unset($_SESSION['reset_email']);
                $step = 'email';
            } else {
                $error = "Failed to reset password. Please try again.";
            }
            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - Radyx Boarding House</title>
    <link rel="stylesheet" href="landing.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .container {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background: transparent;
        }
        .reset-box {
            background: #fff;
            padding: 40px;
            border-radius: 10px;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            width: 100%;
            max-width: 400px;
            text-align: center;
            background-color:#1A1A2E;
        }
        .reset-box h2 {
            margin-bottom: 20px;
            color: white;
        }
        .form-group {
            margin-bottom: 15px;
            text-align: left;
        }
        .form-group label {
            display: block;
            margin-bottom: 5px;
            color: white;
        }
        .form-group input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
        }
        .btn {
            background: #805ad5;
            color: #fff;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            width: 100%;
        }
        .btn:hover {
            background: #6b46c1;
        }
        .error {
            color: #dc3545;
            margin-bottom: 15px;
        }
        .success {
            color: #28a745;
            margin-bottom: 15px;
        }
        .back-link {
            display: block;
            margin-top: 15px;
            color: #805ad5;
            text-decoration: none;
        }
        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="reset-box">
            <h2>Reset Password</h2>
            <?php if (!empty($error)): ?>
                <div class="error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if (!empty($success)): ?>
                <div class="success"><?php echo $success; ?></div>
            <?php endif; ?>

            <?php if ($step === 'email'): ?>
                <form method="POST" action="reset_password.php">
                    <div class="form-group">
                        <label for="email">Enter your email address</label>
                        <input type="email" id="email" name="email" required />
                    </div>
                    <button type="submit" class="btn" name="verify_email">Verify Email</button>
                </form>
            <?php elseif ($step === 'reset'): ?>
                <form method="POST" action="reset_password.php">
                    <div class="form-group">
                        <label for="new_password">New Password</label>
                        <input type="password" id="new_password" name="new_password" required />
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" required />
                    </div>
                    <button type="submit" class="btn" name="reset_password">Reset Password</button>
                </form>
            <?php endif; ?>
            <a href="landing.php?showLogin=true" class="back-link">Back to Login</a>
        </div>
    </div>
    <footer>
        © 2025 RadyxBH. All rights reserved.
    </footer>
</body>
</html>