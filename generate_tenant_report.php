<?php
require_once 'connection.php'; // Ensure this path points to your database connection file

// Helper function to get year_sem_id
function get_year_sem_id($conn, $sy_id, $sem_id) {
    if (!$conn || !$sy_id || !$sem_id) return null;
    $sy_id_int = (int)$sy_id;
    $sem_id_int = (int)$sem_id;
    $stmt = $conn->prepare("SELECT year_sem_id FROM year_sem WHERE sy_id = ? AND semester_id = ?");
    if (!$stmt) {
        error_log("Prepare failed (get_year_sem_id): " . $conn->error);
        return null;
    }
    $stmt->bind_param("ii", $sy_id_int, $sem_id_int);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        return $row['year_sem_id'];
    }
    $stmt->close();
    return null;
}

// Helper function to fetch tenant data for the report, aligned with tenants.php
function getTenantReportData($conn, $sy_id, $sem_id, $print_filter_status) {
    if (!$conn) return [];

    $latestBoardInfoSubquery = "
        SELECT tenant_id, MAX(date_boarded) as latest_date_boarded
        FROM board_info
        GROUP BY tenant_id
    ";

    $latestPaymentSubquery = "
        SELECT
            p1.tenant_id,
            p1.payment_date AS latest_payment_date,
            p1.monthly_bill
        FROM payment p1
        INNER JOIN (
            SELECT tenant_id, MAX(payment_id) AS max_payment_id
            FROM payment
            GROUP BY tenant_id
        ) p2 ON p1.tenant_id = p2.tenant_id AND p1.payment_id = p2.max_payment_id
    ";

    $baseQuery = "
        SELECT
            t.tenant_id,
            CONCAT(t.first_name, ' ', t.last_name) AS name,
            f.floor_num AS floor,
            f.floor_id,
            r.room_num AS room,
            b.bed_num AS bed,
            b.deck_level,
            bi.date_boarded AS actual_date_boarded,
            lp.latest_payment_date,
            lp.monthly_bill AS rent,
            c.status AS contract_status
        FROM
            tenants t
        LEFT JOIN
            ($latestBoardInfoSubquery) lbi ON t.tenant_id = lbi.tenant_id
        LEFT JOIN
            board_info bi ON t.tenant_id = bi.tenant_id AND bi.date_boarded = lbi.latest_date_boarded
        LEFT JOIN
            room_beds rb ON bi.room_bed_id = rb.room_bed_id
        LEFT JOIN
            rooms r ON rb.room_id = r.room_id
        LEFT JOIN
            floors f ON r.floor_id = f.floor_id
        LEFT JOIN
            beds b ON rb.bed_id = b.bed_id
        LEFT JOIN
            year_sem ys ON bi.year_sem_id = ys.year_sem_id
        LEFT JOIN
            school_year sy ON ys.sy_id = sy.sy_id
        LEFT JOIN
            semesters s ON ys.semester_id = s.semester_id
        LEFT JOIN
            ($latestPaymentSubquery) lp ON t.tenant_id = lp.tenant_id
        LEFT JOIN (
            SELECT c_inner.*
            FROM contracts c_inner
            INNER JOIN (
                SELECT tenant_id, MAX(contract_id) as max_contract_id
                FROM contracts
                GROUP BY tenant_id
            ) c_latest ON c_inner.tenant_id = c_latest.tenant_id AND c_inner.contract_id = c_latest.max_contract_id
        ) c ON t.tenant_id = c.tenant_id
        WHERE 1=1";

    // Apply school year and semester filters
    if ($sy_id) {
        $baseQuery .= " AND ys.sy_id = " . (int)$sy_id;
    }
    if ($sem_id) {
        $baseQuery .= " AND ys.semester_id = " . (int)$sem_id;
    }

    // Calculate status, aligned with tenants.php
    $queryWithStatus = "SELECT BaseData.*,
                        CASE
                            WHEN contract_status IS NOT NULL AND contract_status != 'Active' THEN 'Inactive'
                            WHEN actual_date_boarded IS NOT NULL AND ( (latest_payment_date IS NOT NULL AND DATEDIFF(CURRENT_DATE, latest_payment_date) > 30) OR (latest_payment_date IS NULL AND contract_status = 'Active') ) THEN 'Overdue'
                            WHEN actual_date_boarded IS NOT NULL AND latest_payment_date IS NOT NULL AND DATEDIFF(CURRENT_DATE, latest_payment_date) <= 30 AND contract_status = 'Active' THEN 'Paid'
                            WHEN contract_status = 'Active' AND actual_date_boarded IS NULL THEN 'Inactive'
                            WHEN actual_date_boarded IS NOT NULL AND contract_status = 'Active' THEN 'Paid'
                            ELSE 'Inactive'
                        END AS calculated_status
                   FROM ($baseQuery) AS BaseData";

    $finalQuery = "SELECT * FROM ($queryWithStatus) AS DataWithStatus";
    $whereClausesForFinalQuery = [];

    // Apply status filter
    if ($print_filter_status) {
        if ($print_filter_status === 'active') {
            $whereClausesForFinalQuery[] = "DataWithStatus.calculated_status IN ('Paid', 'Overdue')";
        } elseif ($print_filter_status === 'inactive') {
            $whereClausesForFinalQuery[] = "DataWithStatus.calculated_status = 'Inactive'";
        } elseif ($print_filter_status === 'overdue') {
            $whereClausesForFinalQuery[] = "DataWithStatus.calculated_status = 'Overdue'";
        } elseif ($print_filter_status === 'paid') {
            $whereClausesForFinalQuery[] = "DataWithStatus.calculated_status = 'Paid'";
        } elseif ($print_filter_status === 'all') {
            // No status filter for 'all'
        }
    }

    if (!empty($whereClausesForFinalQuery)) {
        $finalQuery .= " WHERE " . implode(" AND ", $whereClausesForFinalQuery);
    }

    $finalQuery .= " ORDER BY
        DataWithStatus.floor_id ASC,
        DataWithStatus.room ASC,
        CASE DataWithStatus.deck_level
            WHEN 'upper deck' THEN 1
            WHEN 'lower deck' THEN 2
            ELSE 3
        END ASC,
        DataWithStatus.name ASC";

    $result = mysqli_query($conn, $finalQuery);
    if (!$result) {
        error_log("SQL Error in getTenantReportData: " . mysqli_error($conn) . " | Query: " . $finalQuery);
        return [];
    }

    $tenantsByFloorRoom = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $tenantsByFloorRoom[$row['floor']][$row['room']][] = $row;
    }
    return $tenantsByFloorRoom;
}

// Helper to format floor names
function format_floor_name_html($floor_num_db) {
    $num = filter_var($floor_num_db, FILTER_SANITIZE_NUMBER_INT);
    $suffix = 'th';
    if ($num == '1') $suffix = 'st';
    else if ($num == '2') $suffix = 'nd';
    else if ($num == '3') $suffix = 'rd';
    return htmlspecialchars($num) . "<sup>" . $suffix . "</sup> Floor";
}

// Main script execution
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sy_id = $_POST['sy_id'] ?? null;
    $sem_id = $_POST['sem_id'] ?? null;
    $sy_display = htmlspecialchars($_POST['sy_display'] ?? 'All School Years');
    $sem_display = htmlspecialchars($_POST['sem_display'] ?? 'All Semesters');
    $print_filter_status = $_POST['print_filter_status'] ?? 'all';

    $reportTitle = "RADYX BOARDING-HOUSE";
    $listTitle = "";

    switch ($print_filter_status) {
        case 'paid':
            $listTitle = "LIST OF PAID TENANTS";
            break;
        case 'overdue':
            $listTitle = "LIST OF OVERDUE TENANTS";
            break;
        case 'inactive':
            $listTitle = "LIST OF INACTIVE TENANTS";
            break;
        case 'active':
            $listTitle = "LIST OF ACTIVE (PAID & OVERDUE) TENANTS";
            break;
        case 'all':
        default:
            $listTitle = "LIST OF ALL TENANTS";
            break;
    }

    $formatted_as_of_date = date('F j, Y'); // Use current date

    $tenantsData = getTenantReportData($conn, $sy_id, $sem_id, $print_filter_status);

} else {
    die("Invalid request method. This page expects POST data.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $reportTitle . " - " . $listTitle; ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            color: #333;
        }
        .report-header {
            text-align: center;
            margin-bottom: 20px;
        }
        .report-header h1 {
            margin: 0;
            font-size: 20px;
            font-weight: bold;
        }
        .report-header h2 {
            margin: 5px 0;
            font-size: 16px;
            font-weight: normal;
        }
        .report-header p {
            margin: 5px 0;
            font-size: 14px;
        }
        .floor-section {
            margin-bottom: 30px;
            page-break-inside: avoid;
        }
        .floor-header {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 10px;
            border-bottom: 1px solid #ccc;
            padding-bottom: 5px;
        }
        .rooms-container {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
        }
        .room-box {
            border: 1px solid #ccc;
            padding: 0;
            width: 100%;
            box-sizing: border-box;
            page-break-inside: avoid;
            margin-bottom: 10px;
        }
        .room-box table {
            width: 100%;
            border-collapse: collapse;
        }
        .room-box th, .room-box td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
            vertical-align: top;
        }
        .room-box th {
            background-color: #f2f2f2;
            font-weight: bold;
        }
        .room-title {
            text-align: center;
            font-weight: bold;
            padding: 8px;
            border-bottom: 1px solid #ccc;
            background-color: #e9ecef;
        }
        .tenant-list {
            list-style-type: none;
            padding: 0 8px 8px 8px;
            margin: 0;
        }
        .tenant-list li {
            padding: 4px 0;
            font-size: 13px;
        }
        .tenant-paid {
            color: green;
        }
        .tenant-overdue {
            color: red;
        }
        .tenant-inactive {
            color: #777;
        }
        .no-tenants {
            text-align: center;
            padding: 20px;
            font-style: italic;
            color: #777;
        }
        @media print {
            body {
                margin: 0.5cm;
                font-size: 10pt;
            }
            .report-header h1 { font-size: 16pt; }
            .report-header h2 { font-size: 12pt; }
            .report-header p { font-size: 10pt; }
            .floor-header { font-size: 14pt; }
            .room-box {
                border: 1px solid #999;
                width: 100%;
                gap: 5mm;
            }
            .room-box th, .room-box td {
                padding: 4px;
                font-size: 9pt;
            }
            .tenant-list li { font-size: 9pt; padding: 2px 0; }
            .rooms-container {
                display: flex;
                flex-wrap: wrap;
            }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()" style="position: fixed; top: 10px; right: 130px; padding: 10px 15px; background-color: #007bff; color: white; border: none; border-radius: 5px; cursor: pointer;">Print Report</button>
    <button class="no-print" onclick="window.close()" style="position: fixed; top: 10px; right: 10px; padding: 10px 15px; background-color: #007bff; color: white; border: none; border-radius: 5px; cursor: pointer;">Close Window</button>
    <div class="report-header">
        <h1><?php echo $reportTitle; ?></h1>
        <h2><?php echo $listTitle; ?></h2>
        <p>S.Y. <?php echo $sy_display; ?> - <?php echo $sem_display; ?></p>
        <p>As of <?php echo $formatted_as_of_date; ?></p>
    </div>

    <?php if (empty($tenantsData)): ?>
        <p class="no-tenants">No tenants found matching the criteria for this report.</p>
    <?php else: ?>
        <?php
        // Define the desired order of floors
        $floorOrder = [];
        $floorNumericOrder = [];
        if ($conn) {
            $floorSql = "SELECT floor_num, floor_id FROM floors ORDER BY floor_id ASC";
            $floorResult = mysqli_query($conn, $floorSql);
            if ($floorResult) {
                while ($floorRow = mysqli_fetch_assoc($floorResult)) {
                    $floorOrder[] = $floorRow['floor_num'];
                    $floorNumericOrder[$floorRow['floor_num']] = $floorRow['floor_id'];
                }
            }
        }
        // Sort $tenantsData keys based on $floorNumericOrder
        uksort($tenantsData, function($a, $b) use ($floorNumericOrder) {
            $orderA = $floorNumericOrder[$a] ?? 999;
            $orderB = $floorNumericOrder[$b] ?? 999;
            return $orderA <=> $orderB;
        });
        ?>
        <?php foreach ($floorOrder as $floor_num_key): ?>
            <?php if (isset($tenantsData[$floor_num_key]) && !empty($tenantsData[$floor_num_key])):
                $floor_tenants_data = $tenantsData[$floor_num_key];
                $floor_display_name = format_floor_name_html($floor_num_key);
                $total_tenants_on_floor = 0;
                foreach ($floor_tenants_data as $room_num => $tenants_in_room) {
                    $total_tenants_on_floor += count($tenants_in_room);
                }
            ?>
            <div class="floor-section">
                <div class="floor-header"><?php echo $floor_display_name; ?>: <?php echo $total_tenants_on_floor; ?> Tenant<?php echo ($total_tenants_on_floor != 1) ? 's' : ''; ?></div>
                <div class="rooms-container">
                    <?php
                    uksort($floor_tenants_data, function($a, $b) {
                        if (is_numeric($a) && is_numeric($b)) {
                            return (int)$a <=> (int)$b;
                        }
                        return strcmp((string)$a, (string)$b);
                    });
                    ?>
                    <?php foreach ($floor_tenants_data as $room_num => $tenants_in_room): ?>
                        <div class="room-box">
                            <div class="room-title">Room <?php echo htmlspecialchars($room_num); ?></div>
                            <table>
                                <thead>
                                    <tr>
                                        <th style="width:50%;">Upper Deck</th>
                                        <th style="width:50%;">Lower Deck</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>
                                            <ol class="tenant-list" start="1">
                                                <?php
                                                $upper_deck_tenants = array_filter($tenants_in_room, function($tenant) {
                                                    return strtolower($tenant['deck_level']) === 'upper deck';
                                                });
                                                foreach ($upper_deck_tenants as $tenant):
                                                    $status_class = 'tenant-' . strtolower($tenant['calculated_status']);
                                                ?>
                                                    <li class="<?php echo $status_class; ?>">
                                                        <?php echo htmlspecialchars($tenant['name']); ?>
                                                    </li>
                                                <?php endforeach; ?>
                                                <?php if (empty($upper_deck_tenants)) echo "<li> </li>"; ?>
                                            </ol>
                                        </td>
                                        <td>
                                            <ol class="tenant-list" start="<?php echo count($upper_deck_tenants) + 1; ?>">
                                                <?php
                                                $lower_deck_tenants = array_filter($tenants_in_room, function($tenant) {
                                                    return strtolower($tenant['deck_level']) === 'lower deck';
                                                });
                                                foreach ($lower_deck_tenants as $tenant):
                                                    $status_class = 'tenant-' . strtolower($tenant['calculated_status']);
                                                ?>
                                                    <li class="<?php echo $status_class; ?>">
                                                        <?php echo htmlspecialchars($tenant['name']); ?>
                                                    </li>
                                                <?php endforeach; ?>
                                                <?php if (empty($lower_deck_tenants)) echo "<li> </li>"; ?>
                                            </ol>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($conn) mysqli_close($conn); ?>
</body>
</html>