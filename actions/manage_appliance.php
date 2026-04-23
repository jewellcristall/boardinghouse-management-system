<?php
require_once '../connection.php';

// Ensure the request is a POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../settings.php?error=Invalid request method");
    exit;
}

// Validate required inputs
if (!isset($_POST['appliance_id']) || !isset($_POST['action'])) {
    header("Location: ../settings.php?error=Missing required fields");
    exit;
}

$appliance_id = filter_var($_POST['appliance_id'], FILTER_VALIDATE_INT);
$action = $_POST['action'];

if ($appliance_id === false || !in_array($action, ['update', 'delete'])) {
    header("Location: ../settings.php?error=Invalid appliance ID or action");
    exit;
}

try {
    if ($action === 'update') {
        // Validate amount for update action
        if (!isset($_POST['amount']) || !is_numeric($_POST['amount']) || $_POST['amount'] < 0) {
            header("Location: ../settings.php?error=Invalid or negative fee amount");
            exit;
        }

        $amount = floatval($_POST['amount']);
        
        // Update the appliance fee
        $stmt = $conn->prepare("UPDATE appliances SET amount = ? WHERE appliance_id = ?");
        $stmt->bind_param("di", $amount, $appliance_id);
        
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                header("Location: ../settings.php?success=Appliance fee updated successfully");
            } else {
                header("Location: ../settings.php?error=Appliance not found");
            }
        } else {
            header("Location: ../settings.php?error=Failed to update appliance fee");
        }
        $stmt->close();
    } elseif ($action === 'delete') {
        // Check if appliance is in use
        $stmt = $conn->prepare("SELECT COUNT(*) FROM tenant_appliances WHERE appliance_id = ?");
        $stmt->bind_param("i", $appliance_id);
        $stmt->execute();
        $stmt->bind_result($count);
        $stmt->fetch();
        $stmt->close();

        if ($count > 0) {
            header("Location: ../settings.php?error=Cannot delete appliance: In use by tenants");
            exit;
        }

        // Delete the appliance
        $stmt = $conn->prepare("DELETE FROM appliances WHERE appliance_id = ?");
        $stmt->bind_param("i", $appliance_id);
        
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                header("Location: ../settings.php?success=Appliance deleted successfully");
            } else {
                header("Location: ../settings.php?error=Appliance not found");
            }
        } else {
            header("Location: ../settings.php?error=Failed to delete appliance");
        }
        $stmt->close();
    }
} catch (Exception $e) {
    // Log the error securely (avoid exposing details to users)
    error_log("Error in manage_appliance.php: " . $e->getMessage());
    header("Location: ../settings.php?error=An unexpected error occurred");
}

$conn->close();