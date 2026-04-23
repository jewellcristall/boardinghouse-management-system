<?php
require_once '../connection.php';
$appliance_type = $_POST['appliance_type'];
$amount = $_POST['amount'];
$stmt = $conn->prepare("INSERT INTO appliances (appliance_type, amount) VALUES (?, ?)");
$stmt->bind_param("sd", $appliance_type, $amount);
if ($stmt->execute()) {
    header("Location: ../settings.php?success=Appliance added successfully");
} else {
    header("Location: ../settings.php?error=Failed to add appliance");
}
$stmt->close();
?>