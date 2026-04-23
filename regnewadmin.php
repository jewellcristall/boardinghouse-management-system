<?php
    // This system only allows a single admin user. No other user types are supported.
    include 'connection.php';

    $message = "";
    $adminExists = false;

    // Check if any user (admin) already exists
    $checkAdmin = $conn->query("SELECT COUNT(*) as count FROM users");
    if ($checkAdmin) {
        $row = $checkAdmin->fetch_assoc();
        if ($row['count'] > 0) {
            $adminExists = true;
            $message = "Only one admin account is allowed. Registration is disabled.";
        }
    }

    // Block registration POST requests if admin exists (even if form is bypassed)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($adminExists) {
            http_response_code(403); // Forbidden
            die("Registration is disabled. Only one admin account is allowed.");
        } else {
            $username = trim($_POST['username'] ?? '');
            $password = trim($_POST['password'] ?? '');
            $confirmPassword = trim($_POST['confirm_password'] ?? '');
            $email = trim($_POST['email'] ?? '');

            if ($username && $password && $email) {
                if ($password === $confirmPassword) {
                    $stmt = $conn->prepare("INSERT INTO users (username, password, email) VALUES (?, ?, ?)");
                    $stmt->bind_param("sss", $username, $password, $email);

                    if ($stmt->execute()) {
                        session_start();
                        $_SESSION['reg_success'] = "Registration successful! Please login.";
                        header("Location: landing.php?showLogin=true");
                        exit();
                    } else {
                        $message = "Registration failed: " . $conn->error;
                    }
                    $stmt->close();
                } else {
                    $message = "Passwords do not match.";
                }
            } else {
                $message = "All fields are required.";
            }
        }
    }
?>

<!DOCTYPE html>
<html>
<head>
    <title>Register New Admin</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Radyx Boarding House</title>
    <link rel="stylesheet" href="landing.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    <?php if ($adminExists): ?>
        <div class="container" style="display: flex; justify-content: center; align-items: center; min-height: 100vh;">
            <div class="error-message" style="color: #ff4d4d; font-weight: bold; font-size: 1.05rem; text-align: center; max-width: 500px; margin: auto;">
                <?php echo htmlspecialchars($message); ?>
                <br><br>
                <a href="landing.php" class="back-button" style="display: inline-block; margin-top: 20px; color: #007bff; text-decoration: underline; font-size: 1rem;">&larr; Back</a>
            </div>
        </div>
    <?php else: ?>
    <div class="container">
        <div class="left">
        <br><br><br><br><br><br>
        <h1>Manage Your <span>Boardinghouse</span> with Ease</h1>
        <p>Simplify tenant management, room assignments, and billing with our all-in-one solution.</p>
        <ul class="features">
            <li>Easy Room Management</li>
            <li>Simplified Billing</li>
            <li>Tenant Tracking</li>
        </ul>
        </div>
        <div class="right">
            <form method="POST" action="regnewadmin.php">
                <h2>Register New Admin</h2><br>
                <div class="form-group">
                    <label for="email">Username:</label>
                    <input type="text" id="username" name="username" required>
                </div><br>
                <div class="form-group">
                    <label for="password">Password:</label>
                    <input type="password" id="password" name="password" required>
                </div><br>
                <div class="form-group">
                    <label for="confirm_password">Confirm Password:</label>
                    <input type="password" id="confirm_password" name="confirm_password" required>
                </div><br>
                <div class="form-group">
                    <label for="email">Email:</label>
                    <input type="email" id="email" name="email" required>
                </div><br>
                <button type="submit" class="btn" name="register">Register</button>
            </form>
            <br>
            <a href="landing.php" class="back-button">← Back</a>
        </div>
    </div>
    <?php endif; ?>
    <footer>
        &copy; 2025 RadyxBH. All rights reserved.
    </footer>
</body>
</html>