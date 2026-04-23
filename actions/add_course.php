<?php
require_once '../connection.php';
$school_id = $_POST['school_id'];
$course_name = $_POST['course_name'];
$stmt = $conn->prepare("INSERT INTO courses (course_name, school_id) VALUES (?, ?)");
$stmt->bind_param("si", $course_name, $school_id);
if ($stmt->execute()) {
    header("Location: ../settings.php?success=Course added successfully");
} else {
    header("Location: ../settings.php?error=Failed to add course");
}
$stmt->close();
?>