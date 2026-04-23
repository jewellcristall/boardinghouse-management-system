<?php
// get_monthly_rate.php
session_start();
require_once 'connection.php';

$user_id = $_SESSION['user_id'] ?? 2;
$sql = "SELECT monthly_rate FROM settings WHERE user_id = ? LIMIT 1";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$stmt->bind_result($monthly_rate);
$stmt->fetch();
$stmt->close();
$conn->close();

echo json_encode(['monthly_rate' => $monthly_rate]);
