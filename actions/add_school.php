<?php
require_once '../connection.php';
$school_name = $_POST['school_name'];
$stmt = $conn->prepare("INSERT INTO schools (school_name) VALUES (?)");
$stmt->bind_param("s", $school_name);
if ($stmt->execute()) {
    header("Location: ../settings.php?success=School added successfully");
} else {
    header("Location: ../settings.php?error=Failed to add school");
}
$stmt->close();
?>