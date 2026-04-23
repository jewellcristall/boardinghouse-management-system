<?php
require_once 'connection.php';

header('Content-Type: application/json');

// Initialize response array with standard structure
$response = [
    'success' => false,
    'data' => [],
    'message' => '',
    'error' => null
];

try {
    // Validate input
    if (!isset($_GET['school_id']) || !is_numeric($_GET['school_id'])) {
        throw new InvalidArgumentException('Invalid school ID provided');
    }

    $school_id = (int)$_GET['school_id'];
    
    // Prepare and execute query with specific columns
    $stmt = $conn->prepare("SELECT course_id, course_name, year_level 
                           FROM courses 
                           WHERE school_id = ? 
                           ORDER BY course_name");
    if (!$stmt) {
        throw new Exception('Failed to prepare SQL statement');
    }

    $stmt->bind_param("i", $school_id);
    
    if (!$stmt->execute()) {
        throw new Exception('Failed to execute database query');
    }
    
    $result = $stmt->get_result();
    $response['data'] = $result->fetch_all(MYSQLI_ASSOC);
    $response['success'] = true;
    $response['message'] = 'Courses retrieved successfully';
    
    $stmt->close();
    
} catch (InvalidArgumentException $e) {
    $response['error'] = $e->getMessage();
    $response['message'] = 'Invalid input';
    http_response_code(400); // Bad Request
} catch (Exception $e) {
    $response['error'] = $e->getMessage();
    $response['message'] = 'Server error occurred';
    error_log("Error fetching courses: " . $e->getMessage());
    http_response_code(500); // Internal Server Error
} finally {
    // Ensure connection is closed
    if (isset($conn)) {
        $conn->close();
    }
}

echo json_encode($response);