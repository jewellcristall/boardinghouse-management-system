<?php
require_once 'connection.php';

header('Content-Type: application/json');

// Initialize response array
$response = [
    'success' => false,
    'message' => '',
    'data' => null
];

function addFloor($conn, $floorName) {
    try {
        if (empty($floorName)) {
            throw new Exception("Floor name is required");
        }

        $checkStmt = $conn->prepare("SELECT floor_id FROM floors WHERE floor_num = ?");
        $checkStmt->bind_param("s", $floorName);
        $checkStmt->execute();
        $result = $checkStmt->get_result();
        
        if ($result->num_rows > 0) {
            throw new Exception("Floor already exists");
        }

        $stmt = $conn->prepare("INSERT INTO floors (floor_num) VALUES (?)");
        $stmt->bind_param("s", $floorName);
        
        if ($stmt->execute()) {
            return [
                'success' => true,
                'message' => 'Floor added successfully',
                'floor_id' => $conn->insert_id
            ];
        } else {
            throw new Exception("Failed to add floor");
        }
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

function addRoom($conn, $roomType, $bedCount, $floorId, $roomNumber) {
    try {
        if (empty($roomNumber)) {
            throw new Exception("Room number is required");
        }
        if (empty($roomType)) {
            throw new Exception("Room type is required");
        }
        if ($roomType === 'Bed Spacer' && empty($bedCount)) {
            throw new Exception("Number of beds is required for bed spacer rooms");
        }
        if (empty($floorId)) {
            throw new Exception("Floor is required");
        }

        $checkStmt = $conn->prepare("SELECT room_id FROM rooms WHERE room_num = ?");
        $checkStmt->bind_param("s", $roomNumber);
        $checkStmt->execute();
        $result = $checkStmt->get_result();
        
        if ($result->num_rows > 0) {
            throw new Exception("Room number already exists");
        }

        $conn->begin_transaction();

        try {
            $stmt = $conn->prepare("INSERT INTO rooms (room_type, floor_id, room_num) VALUES (?, ?, ?)");
            $stmt->bind_param("sis", $roomType, $floorId, $roomNumber);
            
            if (!$stmt->execute()) {
                throw new Exception("Failed to add room");
            }
            
            $roomId = $conn->insert_id;


            if ($roomType === 'Bed Spacer' && $bedCount > 0) {

                $bedStmt = $conn->prepare("INSERT INTO beds (bed_num, deck_level) VALUES (?, ?)");
                
                for ($i = 1; $i <= $bedCount; $i++) {
                    $deckLevel = ($i % 2 == 0) ? 'upper deck' : 'lower deck';
                    $bedStmt->bind_param("ss", $i, $deckLevel);
                    if (!$bedStmt->execute()) {
                        throw new Exception("Failed to add bed");
                    }
                    $bedId = $conn->insert_id;
                    
                    $linkStmt = $conn->prepare("INSERT INTO room_beds (room_id, bed_id) VALUES (?, ?)");
                    $linkStmt->bind_param("ii", $roomId, $bedId);
                    if (!$linkStmt->execute()) {
                        throw new Exception("Failed to link bed to room");
                    }
                }
            }

            $conn->commit();
            return [
                'success' => true,
                'message' => 'Room added successfully',
                'room_id' => $roomId
            ];

        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
        }
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

function editRoom($conn, $roomNum, $roomType, $bedCount, $floorId) {
    try {
        if (empty($roomNum)) {
            throw new Exception("Room number is required");
        }
        if ($roomType !== 'Bed Spacer') {
            throw new Exception("Only Bed Spacer rooms can be edited");
        }
        if (empty($bedCount)) {
            throw new Exception("Number of beds is required");
        }

        $conn->begin_transaction();

        try {
            $roomQuery = "SELECT room_id FROM rooms WHERE room_num = ?";
            $roomStmt = $conn->prepare($roomQuery);
            $roomStmt->bind_param("s", $roomNum);
            $roomStmt->execute();
            $roomResult = $roomStmt->get_result();
            
            if ($roomResult->num_rows === 0) {
                throw new Exception("Room not found");
            }
            
            $roomId = $roomResult->fetch_assoc()['room_id'];

            // Get current bed count
            $currentBedsQuery = "SELECT COUNT(*) as bed_count FROM room_beds WHERE room_id = ?";
            $currentBedsStmt = $conn->prepare($currentBedsQuery);
            $currentBedsStmt->bind_param("i", $roomId);
            $currentBedsStmt->execute();
            $currentBedsResult = $currentBedsStmt->get_result();
            $currentBeds = $currentBedsResult->fetch_assoc()['bed_count'];

            // Calculate how many beds to add or remove
            $targetBedCount = $bedCount;
            $bedDifference = $targetBedCount - $currentBeds;

            if ($bedDifference > 0) {
                // Add new beds
                $linkStmt = $conn->prepare("INSERT INTO room_beds (room_id, bed_id) VALUES (?, ?)");
                
                // Start from the next bed number after current beds
                $startBedNum = floor($currentBeds) + 1;
                
                for ($i = $startBedNum; $i <= $bedCount; $i++) {
                    // Call the stored procedure to insert the bed
                    $callStmt = $conn->prepare("CALL InsertBed(?)");
                    $callStmt->bind_param("i", $i);
                    if (!$callStmt->execute()) {
                        throw new Exception("Failed to add bed");
                    }
                    
                    // Get the last inserted bed ID
                    $bedIdQuery = "SELECT LAST_INSERT_ID() as bed_id";
                    $bedIdResult = $conn->query($bedIdQuery);
                    $bedId = $bedIdResult->fetch_assoc()['bed_id'];
                    
                    // Link bed to room
                    $linkStmt->bind_param("ii", $roomId, $bedId);
                    if (!$linkStmt->execute()) {
                        throw new Exception("Failed to link bed to room");
                    }
                }
            } elseif ($bedDifference < 0) {
                // Check if we can remove beds (none should be occupied)
                $occupiedBedsQuery = "
                    SELECT COUNT(*) as occupied_count 
                    FROM room_beds rb
                    JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id
                    WHERE rb.room_id = ?
                ";
                $occupiedBedsStmt = $conn->prepare($occupiedBedsQuery);
                $occupiedBedsStmt->bind_param("i", $roomId);
                $occupiedBedsStmt->execute();
                $occupiedBedsResult = $occupiedBedsStmt->get_result();
                $occupiedBeds = $occupiedBedsResult->fetch_assoc()['occupied_count'];

                if ($occupiedBeds > 0) {
                    throw new Exception("Cannot remove beds while some are occupied");
                }

                // Remove excess beds
                $removeBedsQuery = "
                    DELETE rb FROM room_beds rb
                    WHERE rb.room_id = ? 
                    ORDER BY rb.room_bed_id DESC
                    LIMIT ?
                ";
                $removeBedsStmt = $conn->prepare($removeBedsQuery);
                $removeBedsStmt->bind_param("ii", $roomId, abs($bedDifference));
                if (!$removeBedsStmt->execute()) {
                    throw new Exception("Failed to remove excess beds");
                }
            }

            $conn->commit();
            return [
                'success' => true,
                'message' => 'Room beds updated successfully'
            ];

        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
        }
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

// Handle POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'add_floor':
            $floorName = $_POST['floorName'] ?? '';
            $result = addFloor($conn, $floorName);
            echo json_encode($result);
            break;

        case 'add_room':
            $roomType = $_POST['roomType'] ?? '';
            $bedCount = $_POST['bedCount'] ?? 0;
            $floorId = $_POST['floorId'] ?? 0;
            $roomNumber = $_POST['roomnum'] ?? '';
            $result = addRoom($conn, $roomType, $bedCount, $floorId, $roomNumber);
            echo json_encode($result);
            break;

        case 'edit_room':
            $roomNum = $_POST['roomNum'] ?? '';
            $roomType = $_POST['roomType'] ?? '';
            $bedCount = $_POST['bedCount'] ?? 0;
            $floorId = $_POST['floorId'] ?? 0;
            $result = editRoom($conn, $roomNum, $roomType, $bedCount, $floorId);
            echo json_encode($result);
            break;

        default:
            echo json_encode([
                'success' => false,
                'message' => 'Invalid action'
            ]);
    }
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method'
    ]);
}
?> 