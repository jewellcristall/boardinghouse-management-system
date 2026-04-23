<?php
// add_schoolyear.php
require_once '../connection.php';
session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $school_year = $conn->real_escape_string(trim($_POST['school_year']));
    $user_id = $_SESSION['user_id'] ?? 2; // Fallback to user_id 2 if session variable is not set

    // Validate input
    if (empty($school_year)) {
        header("Location: ../settings.php?error=School year is required");
        exit();
    }

    // Validate format (YYYY-YYYY)
    if (!preg_match('/^\d{4}-\d{4}$/', $school_year)) {
        header("Location: ../settings.php?error=School year must be in the format YYYY-YYYY (e.g., 2026-2027)");
        exit();
    }

    // Check if school year already exists
    $sy_query = $conn->prepare("SELECT sy_id FROM school_year WHERE academic_year = ?");
    $sy_query->bind_param("s", $school_year);
    $sy_query->execute();
    $sy_query->store_result();

    if ($sy_query->num_rows > 0) {
        header("Location: ../settings.php?error=School year already exists");
        $sy_query->close();
        exit();
    }
    $sy_query->close();

    // Insert new school year
    $insert_sy = $conn->prepare("INSERT INTO school_year (academic_year) VALUES (?)");
    $insert_sy->bind_param("s", $school_year);
    if (!$insert_sy->execute()) {
        header("Location: ../settings.php?error=Error adding school year: " . urlencode($conn->error));
        $insert_sy->close();
        exit();
    }
    $sy_id = $conn->insert_id;
    $insert_sy->close();

    // Fetch all semesters
    $sem_query = $conn->query("SELECT semester_id FROM semesters");

    if ($sem_query->num_rows == 0) {
        $semdata = ['First Semester', 'Second Semester', 'Summer'];

        foreach ($semdata as $sem) {
            $stmt = $conn->prepare("INSERT INTO semesters (semester_label) VALUES (?)");
            $stmt->bind_param("s", $sem);
            $stmt->execute();
            $stmt->close();
        }
        // Re-fetch the semester IDs after insertion
        $sem_query = $conn->query("SELECT semester_id FROM semesters");
    }


    // Insert into year_sem for each semester
    $insert_ys = $conn->prepare("INSERT INTO year_sem (sy_id, semester_id) VALUES (?, ?)");
    $insert_ys->bind_param("ii", $sy_id, $semester_id);
    $success = true;

    while ($row = $sem_query->fetch_assoc()) {
        $semester_id = $row['semester_id'];
        // Check if the combination already exists to avoid duplicates
        $check_ys = $conn->prepare("SELECT year_sem_id FROM year_sem WHERE sy_id = ? AND semester_id = ?");
        $check_ys->bind_param("ii", $sy_id, $semester_id);
        $check_ys->execute();
        $check_ys->store_result();
        if ($check_ys->num_rows == 0) {
            if (!$insert_ys->execute()) {
                $success = false;
                break;
            }
        }
        $check_ys->close();
    }
    $insert_ys->close();
    $sem_query->close();

    if ($success) {
        header("Location: ../settings.php?success=School year added and linked to all semesters successfully");
        exit();
    } else {
        header("Location: ../settings.php?error=Error linking school year to semesters: " . urlencode($conn->error));
        exit();
    }
} else {
    header("Location: ../settings.php?error=Invalid request method");
    exit();
}
?>