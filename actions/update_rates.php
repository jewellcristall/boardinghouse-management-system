<?php
// update_rates.php
require_once '../connection.php';
session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_id = $_SESSION['user_id'] ?? 2; // Fallback to user_id 2
    $monthly_rate = floatval($_POST['monthly_rate']);
    $late_payment_fee = floatval($_POST['late_payment_fee']);
    $overnight_rate = floatval($_POST['overnight_rate']);
    $water_charge = floatval($_POST['water_charge']);
    $electric_charge = floatval($_POST['electric_charge']);

    // Validate inputs
    if ($monthly_rate < 0 || $overnight_rate < 0 || $water_charge < 0 || $electric_charge < 0) {
        header("Location: ../settings.php?error=All rates must be non-negative");
        exit();
    }

    // Check if a record exists for the user_id in settings table
    $check_query = $conn->prepare("SELECT settings_id FROM settings WHERE user_id = ?");
    $check_query->bind_param("i", $user_id);
    $check_query->execute();
    $check_query->store_result();

    if ($check_query->num_rows > 0) {
        // Update existing record
        $check_query->bind_result($settings_id);
        $check_query->fetch();
        $update_query = $conn->prepare("UPDATE settings SET monthly_rate = ?, late_payment_fee = ?, overnight_guest_fee = ?, water_overuse_fee = ?, electricity_overuse_fee = ? WHERE settings_id = ?");
        $update_query->bind_param("dddddi", $monthly_rate,$late_payment_fee, $overnight_rate, $water_charge, $electric_charge, $settings_id);
        if ($update_query->execute()) {
            header("Location: ../settings.php?success=Rates updated successfully");
        } else {
            header("Location: ../settings.php?error=Error updating rates: " . urlencode($conn->error));
        }
        $update_query->close();
    } else {
        // Insert new record
        $insert_query = $conn->prepare("INSERT INTO settings (user_id, monthly_rate, late_payment_fee, overnight_guest_fee, water_overuse_fee, electricity_overuse_fee) VALUES (?, ?, ?, ?, ?,?)");
        $insert_query->bind_param("iddddd", $user_id, $monthly_rate, $late_payment_fee,  $overnight_rate, $water_charge, $electric_charge);
        if ($insert_query->execute()) {
            header("Location: ../settings.php?success=Rates added successfully");
        } else {
            header("Location: ../settings.php?error=Error adding rates: " . urlencode($conn->error));
        }
        $insert_query->close();
    }
    $check_query->close();
} else {
    header("Location: ../settings.php?error=Invalid request method");
}
exit();
?>