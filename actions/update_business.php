<?php
session_start();
require_once '../connection.php';

// Check if user is logged in and user_id is set
if (!isset($_SESSION['user_id'])) {
    // Redirect to login or settings page with error
    header("Location: ../settings.php?msg=" . urlencode("Please login first."));
    exit();
}

$user_id = $_SESSION['user_id'];
$biz_name = trim($_POST['biz_name'] ?? '');
$address = trim($_POST['address'] ?? '');
$contact = trim($_POST['contact'] ?? '');
$landl = trim($_POST['landl'] ?? '');

// Simple validation
if ($biz_name === '' || $address === '' || $contact === '') {
    header("Location: ../settings.php?msg=" . urlencode("All fields are required."));
    exit();
}

// Check if business info already exists for this user
$queryCheck = "SELECT business_id FROM business_info WHERE user_id = ?";
$stmtCheck = $conn->prepare($queryCheck);
$stmtCheck->bind_param("i", $user_id);
$stmtCheck->execute();
$stmtCheck->store_result();

if ($stmtCheck->num_rows > 0) {
    // Exists, so update
    $stmtCheck->bind_result($business_id);
    $stmtCheck->fetch();

    $queryUpdate = "UPDATE business_info SET biz_name = ?, address = ?, contact = ? , owner = ? WHERE business_id = ?";
    $stmtUpdate = $conn->prepare($queryUpdate);
    $stmtUpdate->bind_param("ssssi", $biz_name, $address, $contact, $landl ,$business_id);
    if ($stmtUpdate->execute()) {
        $msg = "Business info updated successfully.";
    } else {
        $msg = "Failed to update business info.";
    }
    $stmtUpdate->close();
} else {
    // Not exists, insert new
    $queryInsert = "INSERT INTO business_info (user_id, biz_name, address, contact, owner) VALUES (?, ?, ?, ?,?)";
    $stmtInsert = $conn->prepare($queryInsert);
    $stmtInsert->bind_param("issss", $user_id, $biz_name, $address, $contact, $landl);
    if ($stmtInsert->execute()) {
        $msg = "Business info added successfully.";
    } else {
        $msg = "Failed to add business info.";
    }
    $stmtInsert->close();
}

$stmtCheck->close();
$conn->close();

// Redirect back with message
header("Location: ../settings.php?msg=" . urlencode($msg));
exit();
?>
