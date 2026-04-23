<?php
session_start();
require_once 'connection.php';

// Check if any user (admin) already exists
$adminExists = false;
$checkAdmin = $conn->query("SELECT COUNT(*) as count FROM users");
if ($checkAdmin) {
    $row = $checkAdmin->fetch_assoc();
    if ($row['count'] > 0) {
        $adminExists = true;
    }
}

$showLoginModal = false;
$showRegisterModal = false;
$error = "";
$success = "";
$reg_error = "";


if (isset($_POST['login'])) {
    $username = htmlspecialchars($_POST['username']);
    $password = $_POST['password'];

    $stmt = $conn->prepare("SELECT user_id, username, password FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows > 0) {
        $stmt->bind_result($id, $db_username, $db_password);
        $stmt->fetch();

        if ($password === $db_password) {
            $_SESSION['user_id'] = $id;
            $_SESSION['username'] = $db_username;
            // Check if settings exist for the user
            $stmt->close(); // Close previous statement
            $stmt = $conn->prepare("SELECT COUNT(*) FROM settings WHERE user_id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->bind_result($settings_count);
            $stmt->fetch();
            $stmt->close();

            // Check school_year table
            $stmt = $conn->prepare("SELECT COUNT(*) FROM school_year");
            $stmt->execute();
            $stmt->bind_result($school_year_count);
            $stmt->fetch();
            $stmt->close();

            // Check schools table
            $stmt = $conn->prepare("SELECT COUNT(*) FROM schools");
            $stmt->execute();
            $stmt->bind_result($schools_count);
            $stmt->fetch();
            $stmt->close();

            $stmt = $conn->prepare("SELECT COUNT(*) FROM courses");
            $stmt->execute();
            $stmt->bind_result($course_count);
            $stmt->fetch();
            $stmt->close();

            $stmt = $conn->prepare("SELECT COUNT(*) FROM majors");
            $stmt->execute();
            $stmt->bind_result($major_count);
            $stmt->fetch();
            $stmt->close();

            // Check appliances table
            $stmt = $conn->prepare("SELECT COUNT(*) FROM appliances");
            $stmt->execute();
            $stmt->bind_result($appliances_count);
            $stmt->fetch();
            $stmt->close();
            // Check floors
            $stmt = $conn->prepare("SELECT COUNT(*) FROM floors");
            $stmt->execute();
            $stmt->bind_result($floors_count);
            $stmt->fetch();
            $stmt->close();

            // Check rooms
            $stmt = $conn->prepare("SELECT COUNT(*) FROM rooms ");
            $stmt->execute();
            $stmt->bind_result($rooms_count);
            $stmt->fetch();
            $stmt->close();


            if ($settings_count == 0 || $school_year_count == 0 || $schools_count == 0 || $appliances_count == 0 || $course_count == 0 || $major_count == 0) {
                header("Location: settings.php");
            } 
            elseif ($floors_count == 0 || $rooms_count == 0) {
                header("Location: rooms.php");
            }
            else {
                // Settings exist, proceed to dashboard
                header("Location: dashboard.php");
            }
            exit();
        } else {
            $_SESSION['login_error'] = "Invalid username or password.";
            header("Location: landing.php?showLogin=true");
            exit();
        }
    } else {
        $_SESSION['login_error'] = "Invalid username or password.";
        header("Location: landing.php?showLogin=true");
        exit();
    }
}

// Handle modal triggers from redirect
if (isset($_GET['showLogin']) && $_GET['showLogin'] === 'true') {
    $showLoginModal = true;
    if (isset($_SESSION['login_error'])) {
        $error = $_SESSION['login_error'];
        unset($_SESSION['login_error']);
    }
    if (isset($_SESSION['reg_success'])) {
        $success = $_SESSION['reg_success'];
        unset($_SESSION['reg_success']);
    }
}

if (isset($_GET['showRegister']) && $_GET['showRegister'] === 'true') {
    $showRegisterModal = true;
    if (isset($_SESSION['reg_error'])) {
        $reg_error = $_SESSION['reg_error'];
        unset($_SESSION['reg_error']);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Radyx Boarding House</title>
    <link rel="stylesheet" href="landing.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body>
    
<!--CONTAINER FORM FOR OUR LOGIN/REGISTER PAGE -->
    <div class="container">
        <div class="left">
        <br><br><br>
        <h1>Manage Your <span>Boardinghouse</span> with Ease</h1>
        <p>Simplify tenant management, room assignments, and billing with our all-in-one solution.</p>
        <ul class="features">
            <li>Easy Room Management</li>
            <li>Simplified Billing</li>
            <li>Tenant Tracking</li>
        </ul>
        </div>

        <div class="right">
        <?php if (!empty($success)): ?>
            <div class="success-message" style="color: #1ec41e; font-weight: bold; text-align: center; margin-bottom: 10px;">
                <?php echo $success; ?>
            </div>
        <?php endif; ?>
        <div class="tabs">
        <h2>Login to your account</h2>
        </div>
        <form method="POST" action="landing.php">
            <div class="form-group">
                <label for="email">Username</label>
                <input type="text" id="username" name="username" required />
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required />
            </div>
            <div class="forgot">
                <a href="reset_password.php">Forgot password?</a>
            </div>
            <button type="submit" class="btn" name="login">Login</button>
        </form><br>
        <?php if (!$adminExists): ?>
        <p class="register-link">Don't have an account? <a style="color:rgba(200, 0, 255, 0.98);" href="regnewadmin.php">Register here</a></p>
        <?php endif; ?>
        </div>
    </div>
    <footer>
        &copy; 2025 RadyxBH. All rights reserved.
    </footer>
</body>
</html>