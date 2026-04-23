<?php
// get_available_beds.php
header('Content-Type: application/json');
require_once 'connection.php'; // Ensure this path is correct

$response = ['success' => false, 'beds' => [], 'error' => ''];

if (!$conn) {
    $response['error'] = 'Database connection failed.';
    echo json_encode($response);
    exit;
}

$year_sem_id_param = isset($_GET['year_sem_id']) ? (int)$_GET['year_sem_id'] : 0;
if ($year_sem_id_param <= 0) {
    $response['error'] = 'Valid School Year and Semester selection is required.';
    echo json_encode($response);
    exit;
}

// Verify year_sem_id exists
$stmt_check_ys = $conn->prepare("SELECT year_sem_id FROM year_sem WHERE year_sem_id = ?");
if (!$stmt_check_ys) {
    $response['error'] = 'DB error preparing year_sem check.';
    error_log("Prepare failed for year_sem check: " . $conn->error);
    echo json_encode($response);
    exit;
}
$stmt_check_ys->bind_param("i", $year_sem_id_param);
$stmt_check_ys->execute();
$ys_result = $stmt_check_ys->get_result();
if ($ys_result->num_rows === 0) {
    $response['error'] = 'Invalid School Year/Semester combination.';
    $stmt_check_ys->close();
    echo json_encode($response);
    exit;
}
$stmt_check_ys->close();

try {
    $sql = "
        SELECT
            rb.room_bed_id, r.room_id, r.room_num, r.room_type,
            b.bed_id, b.bed_num, b.deck_level,
            f.floor_id, f.floor_num
        FROM
            room_beds rb
        JOIN rooms r ON rb.room_id = r.room_id
        JOIN beds b ON rb.bed_id = b.bed_id
        JOIN floors f ON r.floor_id = f.floor_id
        LEFT JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id 
            AND bi.year_sem_id = ?
        WHERE
            bi.board_id IS NULL
        ORDER BY
            f.floor_num, r.room_type, r.room_num, b.bed_num
    ";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error . " SQL: " . $sql);
    }

    $stmt->bind_param("i", $year_sem_id_param);
    $stmt->execute();
    $result = $stmt->get_result();
    $beds_data = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $response['success'] = true;
    $response['beds'] = $beds_data;

} catch (Exception $e) {
    $response['error'] = 'Failed to fetch available beds: ' . $e->getMessage();
    error_log("get_available_beds.php error: " . $e->getMessage() . " | year_sem_id: $year_sem_id_param");
    if (isset($sql)) {
        error_log("Failing SQL in get_available_beds: " . $sql);
    }
}

echo json_encode($response);
?>