<?php
include 'header.php';

// 1. Get all occupancy data
$totalBedsQuery = "SELECT COUNT(*) as total FROM room_beds";
$totalBedsResult = mysqli_query($conn, $totalBedsQuery);
$totalBeds = mysqli_fetch_assoc($totalBedsResult)['total'];

$occupiedBedsQuery = "SELECT COUNT(DISTINCT room_bed_id) as occupied FROM board_info";
$occupiedBedsResult = mysqli_query($conn, $occupiedBedsQuery);
$occupiedBeds = mysqli_fetch_assoc($occupiedBedsResult)['occupied'];

$availableBeds = $totalBeds - $occupiedBeds;
$occupancyRate = ($totalBeds > 0) ? ($occupiedBeds / $totalBeds) * 100 : 0;

$totalRoomsQuery = "SELECT COUNT(*) as total FROM rooms";
$totalRoomsResult = mysqli_query($conn, $totalRoomsQuery);
$totalRooms = mysqli_fetch_assoc($totalRoomsResult)['total'];

// Calculate available rooms (assuming a room is available if at least one bed is available)
$availableRoomsQuery = "SELECT COUNT(DISTINCT r.room_id) as available 
                       FROM rooms r
                       JOIN room_beds rb ON r.room_id = rb.room_id
                       LEFT JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id
                       WHERE bi.room_bed_id IS NULL";
$availableRoomsResult = mysqli_query($conn, $availableRoomsQuery);
$availableRooms = mysqli_fetch_assoc($availableRoomsResult)['available'] ?? 0;

// 2. Get financial data
$currentMonth = date('Y-m');
$monthlyRevenueQuery = "SELECT SUM(total_payment) as revenue FROM payment 
                        WHERE DATE_FORMAT(payment_date, '%Y-%m') = '$currentMonth'";
$monthlyRevenueResult = mysqli_query($conn, $monthlyRevenueQuery);
$monthlyRevenue = mysqli_fetch_assoc($monthlyRevenueResult)['revenue'] ?? 0;

$currentMonthExpensesQuery = "SELECT SUM(amount) as expenses FROM expenses 
                             WHERE DATE_FORMAT(expense_date, '%Y-%m') = '$currentMonth'";
$expensesResult = mysqli_query($conn, $currentMonthExpensesQuery);
$currentMonthExpenses = mysqli_fetch_assoc($expensesResult)['expenses'] ?? 0;

$currentMonthProfit = $monthlyRevenue - $currentMonthExpenses;

// Format financial numbers
$monthlyRevenueFormatted = number_format($monthlyRevenue, 2);
$currentMonthExpensesFormatted = number_format($currentMonthExpenses, 2);
$currentMonthProfitFormatted = number_format($currentMonthProfit, 2);

// 3. Get floor data
$floorQuery = "SELECT 
    f.floor_num,
    COUNT(rb.room_bed_id) AS total_beds,
    SUM(CASE WHEN bi.room_bed_id IS NOT NULL THEN 1 ELSE 0 END) AS occupied_beds,
    SUM(CASE WHEN bi.room_bed_id IS NULL THEN 1 ELSE 0 END) AS vacant_beds
FROM floors f
JOIN rooms r ON r.floor_id = f.floor_id
JOIN room_beds rb ON rb.room_id = r.room_id
LEFT JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id
GROUP BY f.floor_num
ORDER BY f.floor_num";

$floorResult = $conn->query($floorQuery);
$floors = $occupied = $vacant = [];

while ($row = $floorResult->fetch_assoc()) {
    $floors[] = "Floor " . $row['floor_num'];
    $occupied[] = $row['occupied_beds'];
    $vacant[] = $row['vacant_beds'];
}

// 4. Get recent activity data
$vacatedQuery = "SELECT r.room_id, f.floor_num, r.room_num, 
                COUNT(rb.room_bed_id) as available_beds, 
                MAX(bi.date_boarded) as vacated_date
                FROM rooms r
                JOIN floors f ON r.floor_id = f.floor_id
                JOIN room_beds rb ON r.room_id = rb.room_id
                LEFT JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id
                WHERE bi.date_boarded >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                AND bi.board_id IS NOT NULL
                GROUP BY r.room_id
                ORDER BY vacated_date DESC
                LIMIT 3";
$vacatedResult = mysqli_query($conn, $vacatedQuery);

$expiringQuery = "SELECT b.board_id, t.first_name, t.last_name, 
                 f.floor_num, r.room_num, bd.bed_num,
                 sy.academic_year,
                 CASE 
                   WHEN sy.sem = 'first sem' THEN '2025-01-15'
                   WHEN sy.sem = 'second sem' THEN '2025-06-15'
                   WHEN sy.sem = 'summer' THEN '2025-08-15'
                 END as end_date,
                 DATEDIFF(
                   CASE 
                     WHEN sy.sem = 'first sem' THEN '2025-01-15'
                     WHEN sy.sem = 'second sem' THEN '2025-06-15'
                     WHEN sy.sem = 'summer' THEN '2025-08-15'
                   END, 
                   CURDATE()
                 ) as days_left
                 FROM board_info b
                 JOIN tenants t ON b.tenant_id = t.tenant_id
                 JOIN room_beds rb ON b.room_bed_id = rb.room_bed_id
                 JOIN beds bd ON rb.bed_id = bd.bed_id
                 JOIN rooms r ON rb.room_id = r.room_id
                 JOIN floors f ON r.floor_id = f.floor_id
                 JOIN school_year sy ON b.sy_id = sy.sy_id
                 WHERE 
                   (sy.sem = 'first sem' AND DATEDIFF('2025-01-15', CURDATE()) BETWEEN 0 AND 15) OR
                   (sy.sem = 'second sem' AND DATEDIFF('2025-06-15', CURDATE()) BETWEEN 0 AND 15) OR
                   (sy.sem = 'summer' AND DATEDIFF('2025-08-15', CURDATE()) BETWEEN 0 AND 15)
                 ORDER BY days_left ASC
                 LIMIT 3";
$expiringResult = mysqli_query($conn, $expiringQuery);
?>
<div class="screen-only">
        <button onclick="printReport()">Print Report</button>
        <button onclick="window.location.href='dashboard.php'">Back to Dashboard</button>
    </div>

    <div class="report-content">
        <div class="report-title">BOARDING HOUSE MONTHLY REPORT</div>
        <div class="report-period"><?php echo date('F Y'); ?></div>

        <!-- 1. Occupancy Summary -->
        <div class="section">
            <div class="section-title">OCCUPANCY SUMMARY</div>
            <table>
                <tr>
                    <td width="70%">Total Beds</td>
                    <td width="30%"><?php echo $totalBeds; ?></td>
                </tr>
                <tr>
                    <td>Occupied Beds</td>
                    <td><?php echo $occupiedBeds . " (" . round($occupancyRate) . "%)"; ?></td>
                </tr>
                <tr>
                    <td>Available Beds</td>
                    <td><?php echo $availableBeds; ?></td>
                </tr>
                <tr>
                    <td>Total Rooms</td>
                    <td><?php echo $totalRooms; ?></td>
                </tr>
                <tr>
                    <td>Available Rooms</td>
                    <td><?php echo $availableRooms; ?></td>
                </tr>
            </table>
        </div>

        <!-- 2. Financial Summary -->
        <div class="section">
            <div class="section-title">FINANCIAL SUMMARY</div>
            <table>
                <tr>
                    <td width="70%">Monthly Revenue</td>
                    <td width="30%">₱<?php echo $monthlyRevenueFormatted; ?></td>
                </tr>
                <tr>
                    <td>Monthly Expenses</td>
                    <td>₱<?php echo $currentMonthExpensesFormatted; ?></td>
                </tr>
                <tr>
                    <td>Net Profit/Loss</td>
                    <td>₱<?php echo $currentMonthProfitFormatted; ?></td>
                </tr>
            </table>
        </div>

        <!-- 3. Floor-wise Occupancy -->
        <div class="section">
            <div class="section-title">FLOOR-WISE OCCUPANCY</div>
            <table>
                <tr>
                    <th width="30%">Floor</th>
                    <th width="25%">Total Beds</th>
                    <th width="25%">Occupied</th>
                    <th width="20%">Vacant</th>
                </tr>
                <?php foreach($floors as $index => $floor): ?>
                <tr>
                    <td><?php echo $floor; ?></td>
                    <td><?php echo ($occupied[$index] + $vacant[$index]); ?></td>
                    <td><?php echo $occupied[$index]; ?></td>
                    <td><?php echo $vacant[$index]; ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <!-- 4. Recent Activity -->
        <div class="section">
            <div class="section-title">RECENT ACTIVITY</div>
            
            <div style="margin-bottom: 8px; font-weight: bold;">Recently Vacated Rooms</div>
            <?php if(mysqli_num_rows($vacatedResult) > 0): ?>
            <table>
                <tr>
                    <th width="40%">Room</th>
                    <th width="30%">Available Beds</th>
                    <th width="30%">Vacated Date</th>
                </tr>
                <?php mysqli_data_seek($vacatedResult, 0); ?>
                <?php while($row = mysqli_fetch_assoc($vacatedResult)): ?>
                <tr>
                    <td>Floor <?php echo $row['floor_num']; ?>, Room <?php echo $row['room_num']; ?></td>
                    <td><?php echo $row['available_beds']; ?></td>
                    <td><?php echo date('M j, Y', strtotime($row['vacated_date'])); ?></td>
                </tr>
                <?php endwhile; ?>
            </table>
            <?php else: ?>
            <div>No recently vacated rooms</div>
            <?php endif; ?>
            
            <div style="margin: 15px 0 8px 0; font-weight: bold;">Expiring Leases (within 15 days)</div>
            <?php if(mysqli_num_rows($expiringResult) > 0): ?>
            <table>
                <tr>
                    <th width="40%">Tenant</th>
                    <th width="30%">Room</th>
                    <th width="30%">Days Left</th>
                </tr>
                <?php mysqli_data_seek($expiringResult, 0); ?>
                <?php while($row = mysqli_fetch_assoc($expiringResult)): ?>
                <tr>
                    <td><?php echo $row['first_name'] . ' ' . $row['last_name']; ?></td>
                    <td>Floor <?php echo $row['floor_num']; ?>, Room <?php echo $row['room_num']; ?></td>
                    <td><?php echo $row['days_left']; ?></td>
                </tr>
                <?php endwhile; ?>
            </table>
            <?php else: ?>
            <div>No expiring leases</div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function printReport() {
            // Show the report content temporarily
            const reportContent = document.querySelector('.report-content');
            reportContent.style.display = 'block';
            
            // Print the page
            window.print();
            
            // Hide it again (for screen view)
            setTimeout(() => {
                reportContent.style.display = 'none';
            }, 1000);
        }
    </script>
</body>
</html>

<?php
include 'footer.php';
?>