<?php
require_once '../connection.php';

session_start();

$username = $_POST['username'];
$email = $_POST['email'];
$password = $_POST['password'];

$user_id = $_SESSION['user_id'];  // Assuming you store logged in user_id in session

// Hash password if provided
if (!empty($password)) {
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    $sql = "UPDATE users SET username=?, email=?, password=? WHERE user_id=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sssi", $username, $email, $password_hash, $user_id);
} else {
    $sql = "UPDATE users SET username=?, email=? WHERE user_id=?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssi", $username, $email, $user_id);
}

if ($stmt->execute()) {
    header("Location: ../settings.php?msg=account_updated");
} else {
    header("Location: ../settings.php?msg=account_error");
}

header("Location: ../settings.php?message=Account updated successfully&type=success");
exit();
