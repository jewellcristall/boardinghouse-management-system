<?php
include 'connection.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['sy_id']) && isset($_POST['semester_id'])) {
    $sy_id = (int)$_POST['sy_id'];
    $semester_id = (int)$_POST['semester_id'];

    // Get year_sem_id for the selected school year and semester
    $stmt = $conn->prepare("SELECT year_sem_id FROM year_sem WHERE sy_id = ? AND semester_id = ?");
    $stmt->bind_param("ii", $sy_id, $semester_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $year_sem_id = $row['year_sem_id'];

        // Fetch tenants
        $stmt = $conn->prepare("
            SELECT t.tenant_id, CONCAT(t.first_name, ' ', t.last_name) AS tenant_name, 
                   r.room_num, b.bed_num, b.deck_level, sy.academic_year, s.semester_label
            FROM tenants t
            JOIN board_info bi ON t.tenant_id = bi.tenant_id
            JOIN room_beds rb ON bi.room_bed_id = rb.room_bed_id
            JOIN rooms r ON rb.room_id = r.room_id
            JOIN beds b ON rb.bed_id = b.bed_id
            JOIN year_sem ys ON bi.year_sem_id = ys.year_sem_id
            JOIN school_year sy ON ys.sy_id = sy.sy_id
            JOIN semesters s ON ys.semester_id = s.semester_id
            WHERE bi.year_sem_id = ?
            ORDER BY t.last_name, t.first_name
        ");
        $stmt->bind_param("i", $year_sem_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            echo "<tr><td colspan='5'>No tenants found for selected year/semester.</td></tr>";
        } else {
            while ($row = $result->fetch_assoc()) {
                echo "<tr>";
                echo "<td><input type='checkbox' name='tenant_ids[]' value='{$row['tenant_id']}'></td>";
                echo "<td>" . htmlspecialchars($row['tenant_name']) . "</td>";
                echo "<td>{$row['room_num']}</td>";
                echo "<td>{$row['bed_num']} ({$row['deck_level']})</td>";
                echo "<td>{$row['academic_year']} - {$row['semester_label']}</td>";
                echo "</tr>";
            }
        }
    } else {
        echo "<tr><td colspan='5'>Invalid school year/semester combination.</td></tr>";
    }
}
?>