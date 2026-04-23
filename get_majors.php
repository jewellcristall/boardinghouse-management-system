<?php
require_once 'connection.php';

header('Content-Type: application/json');

// Initialize response array
$response = [
    'success' => false,
    'data' => [],
    'error' => null
];

try {
    // Validate input
    if (!isset($_GET['course_id']) || !is_numeric($_GET['course_id'])) {
        throw new InvalidArgumentException('Invalid course ID');
    }

    $course_id = (int)$_GET['course_id'];
    
    // Prepare and execute query
    $stmt = $conn->prepare("SELECT major_id, major_name FROM majors WHERE major_id IN (
                            SELECT major_id FROM courses WHERE course_id = ?
                          )");
    $stmt->bind_param("i", $course_id);
    
    if (!$stmt->execute()) {
        throw new Exception('Failed to execute query');
    }
    
    $result = $stmt->get_result();
    $response['data'] = $result->fetch_all(MYSQLI_ASSOC);
    $response['success'] = true;
    
    $stmt->close();
    
} catch (InvalidArgumentException $e) {
    $response['error'] = $e->getMessage();
    http_response_code(400); // Bad Request
} catch (Exception $e) {
    $response['error'] = 'Database error occurred';
    error_log("Error fetching majors: " . $e->getMessage());
    http_response_code(500); // Internal Server Error
} finally {
    // Ensure connection is closed
    if (isset($conn)) {
        $conn->close();
    }
}

echo json_encode($response);