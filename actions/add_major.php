<?php
require_once '../connection.php';
$course_id = $_POST['course_id'];
$major_name = $_POST['major_name'];
$stmt = $conn->prepare("INSERT INTO majors (major_name, course_id) VALUES (?, ?)");
$stmt->bind_param("si", $major_name, $course_id);
if ($stmt->execute()) {
    header("Location: ../settings.php?success=Major added successfully");
} else {
    header("Location: ../settings.php?error=Failed to add major");
}
$stmt->close();
?>