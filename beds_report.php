<?php
require_once 'connection.php';

$type = $_GET['type'] ?? 'all';

$where = '';
if ($type === 'occupied') {
    $where = "WHERE bi.board_id IS NOT NULL";
} elseif ($type === 'available') {
    $where = "WHERE bi.board_id IS NULL";
}

$query = "
    SELECT 
        f.floor_num,
        r.room_num,
        r.room_type,
        b.bed_num,
        b.deck_level,
        bi.board_id
    FROM beds b
    JOIN room_beds rb ON b.bed_id = rb.bed_id
    JOIN rooms r ON rb.room_id = r.room_id
    JOIN floors f ON r.floor_id = f.floor_id
    LEFT JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id
    $where
    ORDER BY f.floor_num, r.room_num, b.bed_num
";
$result = $conn->query($query);

// Group by floor and room
$floors = [];
while ($row = $result->fetch_assoc()) {
    $floors[$row['floor_num']][$row['room_num']][] = $row;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Bed Report</title>
    <style>
        body { font-family: Arial, sans-serif; }
        h2 { margin-top: 30px; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 30px; }
        th, td { border: 1px solid #888; padding: 6px 10px; text-align: left; }
        th { background: #f0f0f0; }
        .occupied { color: #dc3545; font-weight: bold; }
        .available { color: #28a745; font-weight: bold; }
    </style>
</head>
<body>
    <h1>Bed Report (<?= ucfirst($type) ?>)</h1>
    <?php foreach ($floors as $floor_num => $rooms): ?>
        <h2>Floor <?= htmlspecialchars($floor_num) ?></h2>
        <?php foreach ($rooms as $room_num => $beds): ?>
            <h3>Room <?= htmlspecialchars($room_num) ?> (<?= htmlspecialchars($beds[0]['room_type']) ?>)</h3>
            <table>
                <thead>
                    <tr>
                        <th>Bed Number</th>
                        <th>Deck Level</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($beds as $bed): ?>
                    <tr>
                        <td><?= htmlspecialchars($bed['bed_num']) ?></td>
                        <td><?= htmlspecialchars($bed['deck_level']) ?></td>
                        <td>
                            <?php if (!empty($bed['board_id'])): ?>
                                <span class="occupied">Occupied</span>
                            <?php else: ?>
                                <span class="available">Available</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>
    <?php endforeach; ?>
    <script>
        window.print();
        // Close the window after print dialog closes
    window.onafterprint = function () {
        window.close();
    };

    // Fallback: If onafterprint doesn't fire, close after delay (e.g., 5 seconds)
    setTimeout(() => {
        window.close();
    }, 5000);
    </script>
</body>
</html>