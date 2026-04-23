<?php
// update_room_bed.php
include 'connection.php'; // Ensure this matches your db_connect.php

header('Content-Type: application/json');

$tenant_id = isset($_POST['tenant_id']) ? (int)$_POST['tenant_id'] : 0;
$new_room_bed_id = isset($_POST['new_room_bed_id']) ? (int)$_POST['new_room_bed_id'] : 0;
$transfer_date = isset($_POST['transfer_date']) ? trim($_POST['transfer_date']) : '';

if ($tenant_id <= 0 || $new_room_bed_id <= 0 || empty($transfer_date)) {
    echo json_encode(['error' => 'Invalid input data']);
    exit;
}

// Validate transfer_date format (YYYY-MM-DD)
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $transfer_date)) {
    echo json_encode(['error' => 'Invalid transfer date format']);
    exit;
}

// Start transaction
mysqli_begin_transaction($conn);

try {
    // Get current room type and latest board_info details
    $current_room_query = "
        SELECT r.room_type, bi.board_id, bi.date_boarded
        FROM board_info bi
        JOIN room_beds rb ON bi.room_bed_id = rb.room_bed_id
        JOIN rooms r ON rb.room_id = r.room_id
        WHERE bi.tenant_id = ? AND bi.date_boarded = (
            SELECT MAX(date_boarded) FROM board_info WHERE tenant_id = ?
        )";
    $stmt = mysqli_prepare($conn, $current_room_query);
    mysqli_stmt_bind_param($stmt, 'ii', $tenant_id, $tenant_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $current_room = mysqli_fetch_assoc($result);
    $current_room_type = $current_room ? $current_room['room_type'] : '';
    $board_id = $current_room ? $current_room['board_id'] : null;
    $current_date_boarded = $current_room ? $current_room['date_boarded'] : null;
    mysqli_stmt_close($stmt);

    if (!$current_room) {
        mysqli_rollback($conn);
        echo json_encode(['error' => 'No current board info found for tenant']);
        exit;
    }

    // Validate new room type
    $new_room_query = "
        SELECT r.room_type
        FROM room_beds rb
        JOIN rooms r ON rb.room_id = r.room_id
        WHERE rb.room_bed_id = ?";
    $stmt = mysqli_prepare($conn, $new_room_query);
    mysqli_stmt_bind_param($stmt, 'i', $new_room_bed_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $new_room = mysqli_fetch_assoc($result);
    $new_room_type = $new_room ? $new_room['room_type'] : '';
    mysqli_stmt_close($stmt);

    if (!$new_room) {
        mysqli_rollback($conn);
        echo json_encode(['error' => 'Invalid new room/bed ID']);
        exit;
    }

    if ($current_room_type === 'Studio Type' && $new_room_type !== 'Studio Type') {
        mysqli_rollback($conn);
        echo json_encode(['error' => 'Cannot transfer from Studio Type to non-Studio Type room']);
        exit;
    }
    if ($current_room_type !== 'Studio Type' && $new_room_type === 'Studio Type') {
        mysqli_rollback($conn);
        echo json_encode(['error' => 'Cannot transfer from non-Studio Type to Studio Type room']);
        exit;
    }

    // Check if new room/bed is available
    $availability_query = "
        SELECT COUNT(*) as count
        FROM board_info bi
        WHERE bi.room_bed_id = ? AND bi.tenant_id != ? AND bi.date_boarded = (
            SELECT MAX(date_boarded) FROM board_info WHERE tenant_id = bi.tenant_id
        )";
    $stmt = mysqli_prepare($conn, $availability_query);
    mysqli_stmt_bind_param($stmt, 'ii', $new_room_bed_id, $tenant_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $availability = mysqli_fetch_assoc($result);
    if ($availability['count'] > 0) {
        mysqli_rollback($conn);
        echo json_encode(['error' => 'Selected room/bed is already occupied']);
        exit;
    }
    mysqli_stmt_close($stmt);

    // Update the existing board_info record
    $update_query = "
        UPDATE board_info
        SET room_bed_id = ?, date_boarded = ?
        WHERE board_id = ? AND tenant_id = ?";
    $stmt = mysqli_prepare($conn, $update_query);
    mysqli_stmt_bind_param($stmt, 'isii', $new_room_bed_id, $transfer_date, $board_id, $tenant_id);
    $execute_result = mysqli_stmt_execute($stmt);
    $affected_rows = mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);

    if ($execute_result && $affected_rows > 0) {
        mysqli_commit($conn);
        echo json_encode(['success' => true]);
    } else {
        mysqli_rollback($conn);
        echo json_encode(['error' => 'Failed to update board info record', 'sql_error' => mysqli_error($conn)]);
    }
} catch (Exception $e) {
    mysqli_rollback($conn);
    echo json_encode(['error' => 'Transaction failed: ' . $e->getMessage()]);
}

mysqli_close($conn);
?>