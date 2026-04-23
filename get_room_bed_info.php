<?php
// get_room_bed_info.php
include 'connection.php'; // Assumes database connection

header('Content-Type: application/json');

$tenant_id = isset($_GET['tenant_id']) ? (int)$_GET['tenant_id'] : 0;
if ($tenant_id <= 0) {
    echo json_encode(['error' => 'Invalid tenant ID']);
    exit;
}

// Get tenant's current room type
$current_room_query = "
    SELECT r.room_type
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
mysqli_stmt_close($stmt);

// Get current room/bed details
$current_room_details_query = "
    SELECT f.floor_num, r.room_num, b.bed_num, r.room_type
    FROM board_info bi
    JOIN room_beds rb ON bi.room_bed_id = rb.room_bed_id
    JOIN rooms r ON rb.room_id = r.room_id
    JOIN floors f ON r.floor_id = f.floor_id
    JOIN beds b ON rb.bed_id = b.bed_id
    WHERE bi.tenant_id = ? AND bi.date_boarded = (
        SELECT MAX(date_boarded) FROM board_info WHERE tenant_id = ?
    )";
$stmt = mysqli_prepare($conn, $current_room_details_query);
mysqli_stmt_bind_param($stmt, 'ii', $tenant_id, $tenant_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$current_room_details = mysqli_fetch_assoc($result);
$current_room_display = $current_room_details
    ? "Flr {$current_room_details['floor_num']}, Rm {$current_room_details['room_num']}, Bed {$current_room_details['bed_num']}"
    : 'N/A';
mysqli_stmt_close($stmt);

// Get available rooms/beds (unoccupied and matching room type)
$available_rooms_query = "
    SELECT rb.room_bed_id, f.floor_num, r.room_num, b.bed_num, r.room_type
    FROM room_beds rb
    JOIN rooms r ON rb.room_id = r.room_id
    JOIN floors f ON r.floor_id = f.floor_id
    JOIN beds b ON rb.bed_id = b.bed_id
    WHERE rb.room_bed_id NOT IN (
        SELECT room_bed_id FROM board_info WHERE tenant_id != ?
    )";
if ($current_room_type === 'Studio Type') {
    $available_rooms_query .= " AND r.room_type = 'Studio Type'";
} else {
    $available_rooms_query .= " AND (r.room_type != 'Studio Type' OR r.room_type = '')";
}
$stmt = mysqli_prepare($conn, $available_rooms_query);
mysqli_stmt_bind_param($stmt, 'i', $tenant_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$available_rooms = [];
while ($row = mysqli_fetch_assoc($result)) {
    $available_rooms[] = [
        'room_bed_id' => $row['room_bed_id'],
        'floor_num' => $row['floor_num'],
        'room_num' => $row['room_num'],
        'bed_num' => $row['bed_num'],
        'room_type' => $row['room_type'] ?: 'Bed Spacer'
    ];
}
mysqli_stmt_close($stmt);

echo json_encode([
    'current_room' => $current_room_display,
    'available_rooms' => $available_rooms
]);
mysqli_close($conn);
?>