<?php


error_reporting(E_ALL);
ini_set('display_errors', 1); // Set to 0 for production

include 'header.php'; // Include DB connection ($conn) and header HTML

// Fetch available school years and semesters for the modal form
$school_years = [];
$sy_query = "SELECT sy_id, academic_year FROM school_year ORDER BY academic_year DESC";
$sy_result = $conn->query($sy_query);
while ($row = $sy_result->fetch_assoc()) {
    $school_years[] = $row;
}

$semesters = [];
$sem_query = "SELECT semester_id, semester_label FROM semesters";
$sem_result = $conn->query($sem_query);
while ($row = $sem_result->fetch_assoc()) {
    $semesters[] = $row;
}

// --- EXISTING DASHBOARD DATA FETCHING (Occupancy, Rooms, etc.) ---
$totalBedsQuery = "SELECT COUNT(*) as total FROM room_beds";
$totalBedsResult = mysqli_query($conn, $totalBedsQuery);
$totalBeds = 0;
if ($totalBedsResult) {
    $totalBedsData = mysqli_fetch_assoc($totalBedsResult);
    $totalBeds = $totalBedsData['total'] ?? 0;
} else {
    error_log("Error fetching total beds: " . mysqli_error($conn));
}

$occupiedBedsQuery = "SELECT COUNT(DISTINCT b.room_bed_id) as occupied
                      FROM board_info as b
                      join tenants as t on b.tenant_id = t.tenant_id
                      join contracts as c on t.tenant_id = c.tenant_id
                      WHERE num_of_months_stay > 0 and c.status = 'active'";
$occupiedBedsResult = mysqli_query($conn, $occupiedBedsQuery);
$occupiedBeds = 0;
if ($occupiedBedsResult) {
    $occupiedBedsData = mysqli_fetch_assoc($occupiedBedsResult);
    $occupiedBeds = $occupiedBedsData['occupied'] ?? 0;
} else {
    error_log("Error fetching occupied beds: " . mysqli_error($conn));
}

$availableBeds = $totalBeds - $occupiedBeds;
$occupancyRate = ($totalBeds > 0) ? ($occupiedBeds / $totalBeds) * 100 : 0;

$totalRoomsQuery = "SELECT COUNT(*) as total FROM rooms";
$totalRoomsResult = mysqli_query($conn, $totalRoomsQuery);
$totalRooms = 0;
if ($totalRoomsResult) {
    $totalRoomsData = mysqli_fetch_assoc($totalRoomsResult);
    $totalRooms = $totalRoomsData['total'] ?? 0;
} else {
    error_log("Error fetching total rooms: " . mysqli_error($conn));
}

$availableRoomsQuery = "
    SELECT COUNT(DISTINCT r.room_id) AS available
    FROM rooms r
    WHERE EXISTS (
        SELECT 1
        FROM room_beds rb_inner
        WHERE rb_inner.room_id = r.room_id
        AND rb_inner.room_bed_id NOT IN (
            SELECT bi_occupied.room_bed_id
            FROM board_info bi_occupied
            JOIN tenants t ON bi_occupied.tenant_id = t.tenant_id
            JOIN contracts c ON t.tenant_id = c.tenant_id
            WHERE bi_occupied.num_of_months_stay > 0
              AND c.status = 'active'
        )
    )
";

$availableRoomsResult = mysqli_query($conn, $availableRoomsQuery);
$availableRooms = 0;
if ($availableRoomsResult) {
    $availableRoomsData = mysqli_fetch_assoc($availableRoomsResult);
    $availableRooms = $availableRoomsData['available'] ?? 0;
} else {
    error_log("Error fetching available rooms: " . mysqli_error($conn));
}

$maintenanceRoomsQuery = "SELECT COUNT(*) as maintenance FROM rooms WHERE 1=0"; // Placeholder
$maintenanceRoomsResult = mysqli_query($conn, $maintenanceRoomsQuery);
$maintenanceRooms = 0;
if ($maintenanceRoomsResult) {
    $maintenanceData = mysqli_fetch_assoc($maintenanceRoomsResult);
    $maintenanceRooms = $maintenanceData['maintenance'] ?? 0;
} else {
    error_log("Error fetching maintenance rooms: " . mysqli_error($conn));
}

// --- CURRENT MONTH PROFIT/LOSS DATA ---
$currentMonthYear = date('Y-m'); // Used for original monthly revenue card
$monthlyRevenueQuery = "SELECT SUM(p.tender - p.payment_change) as revenue
                        FROM payment p
                        WHERE DATE_FORMAT(p.payment_date, '%Y-%m') = '$currentMonthYear'";
$monthlyRevenueResult = mysqli_query($conn, $monthlyRevenueQuery);
$monthlyRevenue = 0; // This is essentially current month's total income
if ($monthlyRevenueResult) {
    $monthlyRevenueData = mysqli_fetch_assoc($monthlyRevenueResult);
    $monthlyRevenue = $monthlyRevenueData['revenue'] ?? 0;
} else {
    error_log("Error fetching monthly revenue: " . mysqli_error($conn));
}

$currentMonthIncomeQuery = "SELECT SUM(p.tender - p.payment_change) as current_income FROM payment p WHERE DATE_FORMAT(p.payment_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')";
$currentMonthExpenseQuery = "SELECT SUM(e.amount) as current_expenses FROM expenses e WHERE DATE_FORMAT(e.expense_date, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')";
$currentIncomeRes = mysqli_query($conn, $currentMonthIncomeQuery);
$currentExpensesRes = mysqli_query($conn, $currentMonthExpenseQuery);
$currentMonthTotalIncome = 0; $currentMonthTotalExpenses = 0;
if ($currentIncomeRes) { $currentMonthTotalIncome = mysqli_fetch_assoc($currentIncomeRes)['current_income'] ?? 0; } else { error_log(mysqli_error($conn));}
if ($currentExpensesRes) { $currentMonthTotalExpenses = mysqli_fetch_assoc($currentExpensesRes)['current_expenses'] ?? 0; } else { error_log(mysqli_error($conn));}
$currentMonthProfit = $currentMonthTotalIncome - $currentMonthTotalExpenses;


// --- NEW DATA FETCHING FOR DASHBOARD REQUIREMENTS ---
$currentYear = date('Y');

// 1. Annual Income (Current Year)
$annualIncomeQuery = "SELECT SUM(p.tender - p.payment_change) as total_income
                      FROM payment p
                      WHERE YEAR(p.payment_date) = '$currentYear'";
$annualIncomeResult = mysqli_query($conn, $annualIncomeQuery);
$annualIncome = 0;
if ($annualIncomeResult) {
    $data = mysqli_fetch_assoc($annualIncomeResult);
    $annualIncome = $data['total_income'] ?? 0;
} else {
    error_log("Error fetching annual income: " . mysqli_error($conn));
}

// 2. Total Number of Active Tenants
$totalActiveTenantsQuery = "SELECT COUNT(DISTINCT b.tenant_id) as total_active_tenants
                            FROM board_info as b
                            join tenants as t on b.tenant_id = t.tenant_id
                            join contracts as c on t.tenant_id = c.tenant_id
                            WHERE num_of_months_stay > 0 and c.status = 'active'";
$totalActiveTenantsResult = mysqli_query($conn, $totalActiveTenantsQuery);
$totalActiveTenants = 0;
if ($totalActiveTenantsResult) {
    $data = mysqli_fetch_assoc($totalActiveTenantsResult);
    $totalActiveTenants = $data['total_active_tenants'] ?? 0;
} else {
    error_log("Error fetching total active tenants: " . mysqli_error($conn));
}

// 3. Monthly Income Data for Line Chart (Current Year)
$monthlyIncomeData = [];
$currentYearMonths = []; // To store month labels like 'Jan', 'Feb'
for ($m = 1; $m <= 12; $m++) {
    $month_key = $currentYear . '-' . str_pad($m, 2, '0', STR_PAD_LEFT);
    $currentYearMonths[$month_key] = date('M', mktime(0, 0, 0, $m, 1, $currentYear));
    $monthlyIncomeData[$month_key] = 0; // Initialize
}

$monthlyIncomeChartQuery = "SELECT DATE_FORMAT(p.payment_date, '%Y-%m') as month_key, SUM(p.tender - p.payment_change) as income_val
                           FROM payment p
                           WHERE YEAR(p.payment_date) = '$currentYear'
                           GROUP BY month_key ORDER BY month_key ASC";
$monthlyIncomeChartResult = mysqli_query($conn, $monthlyIncomeChartQuery);
if ($monthlyIncomeChartResult) {
    while($row = mysqli_fetch_assoc($monthlyIncomeChartResult)) {
        if (isset($monthlyIncomeData[$row['month_key']])) {
            $monthlyIncomeData[$row['month_key']] = floatval($row['income_val']);
        }
    }
} else {
    error_log("Error fetching monthly income for chart: " . mysqli_error($conn));
}
$monthlyIncomeLabels = array_values($currentYearMonths); // ['Jan', 'Feb', ...]
$monthlyIncomeValues = array_values($monthlyIncomeData); // [income_jan, income_feb, ...]

// 4. Monthly Expenses Data for Line Chart (Water, Electric, Others - Current Year)
$monthlyExpensesData = [];
foreach (array_keys($currentYearMonths) as $month_key) { // Reuse $currentYearMonths for keys
    $monthlyExpensesData[$month_key] = ['water' => 0, 'electric' => 0, 'others' => 0];
}

$monthlyExpensesChartQuery = "SELECT DATE_FORMAT(e.expense_date, '%Y-%m') as month_key,
                                    SUM(CASE WHEN LOWER(e.name_of_expense) LIKE '%water%' THEN e.amount ELSE 0 END) as water_val,
                                    SUM(CASE WHEN LOWER(e.name_of_expense) LIKE '%electric%' OR LOWER(e.name_of_expense) LIKE '%electricity%' THEN e.amount ELSE 0 END) as electric_val,
                                    SUM(CASE WHEN LOWER(e.name_of_expense) NOT LIKE '%water%' AND LOWER(e.name_of_expense) NOT LIKE '%electric%' AND LOWER(e.name_of_expense) NOT LIKE '%electricity%' THEN e.amount ELSE 0 END) as others_val
                             FROM expenses e
                             WHERE YEAR(e.expense_date) = '$currentYear'
                             GROUP BY month_key ORDER BY month_key ASC";
$monthlyExpensesChartResult = mysqli_query($conn, $monthlyExpensesChartQuery);
if ($monthlyExpensesChartResult) {
    while($row = mysqli_fetch_assoc($monthlyExpensesChartResult)) {
        if (isset($monthlyExpensesData[$row['month_key']])) {
            $monthlyExpensesData[$row['month_key']]['water'] = floatval($row['water_val']);
            $monthlyExpensesData[$row['month_key']]['electric'] = floatval($row['electric_val']);
            $monthlyExpensesData[$row['month_key']]['others'] = floatval($row['others_val']);
        }
    }
} else {
    error_log("Error fetching monthly expenses for chart: " . mysqli_error($conn));
}

$monthlyExpenseWaterValues = [];
$monthlyExpenseElectricValues = [];
$monthlyExpenseOthersValues = [];
foreach ($monthlyExpensesData as $data) {
    $monthlyExpenseWaterValues[] = $data['water'];
    $monthlyExpenseElectricValues[] = $data['electric'];
    $monthlyExpenseOthersValues[] = $data['others'];
}
// $monthlyIncomeLabels can be reused for the x-axis of the expenses chart.

// --- (End of NEW DATA FETCHING) ---


// Floor Vacancy Data (Existing)
$floorVacancySql = "
    SELECT 
        f.floor_num, 
        COUNT(rb.room_bed_id) AS total_beds_on_floor,
        SUM(CASE 
                WHEN bi.board_id IS NOT NULL 
                     AND bi.num_of_months_stay > 0 
                     AND c.status = 'active' 
                THEN 1 
                ELSE 0 
            END
        ) AS occupied_beds_on_floor
    FROM floors f 
    JOIN rooms r ON r.floor_id = f.floor_id 
    JOIN room_beds rb ON rb.room_id = r.room_id
    LEFT JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id
    LEFT JOIN tenants t ON bi.tenant_id = t.tenant_id
    LEFT JOIN contracts c ON t.tenant_id = c.tenant_id
    GROUP BY f.floor_num 
    ORDER BY f.floor_num
";

$floorVacancyResult = $conn->query($floorVacancySql);
$floors = $occupied_floor_beds = $vacant_floor_beds = [];
if ($floorVacancyResult) {
    while ($row = $floorVacancyResult->fetch_assoc()) {
        $floors[] = "Floor " . $row['floor_num'];
        $occupied_beds_count = intval($row['occupied_beds_on_floor']);
        $total_beds_floor = intval($row['total_beds_on_floor']);
        $occupied_floor_beds[] = $occupied_beds_count;
        $vacant_floor_beds[] = $total_beds_floor - $occupied_beds_count;
    }
} else { error_log("Error fetching floor vacancy data: " . mysqli_error($conn)); }

// Recent Room Activity (Existing)
$vacatedQuery = "SELECT r.room_id, f.floor_num, r.room_num,
                GROUP_CONCAT(DISTINCT t.first_name, ' ', t.last_name SEPARATOR ', ') as recent_tenants,
                MAX(bi.date_boarded) as last_board_activity_date
                FROM rooms r JOIN floors f ON r.floor_id = f.floor_id JOIN room_beds rb ON r.room_id = rb.room_id
                LEFT JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id LEFT JOIN tenants t on bi.tenant_id = t.tenant_id
                WHERE bi.date_boarded >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND bi.board_id IS NOT NULL
                GROUP BY r.room_id, f.floor_num, r.room_num ORDER BY last_board_activity_date DESC LIMIT 3";
$vacatedResult = mysqli_query($conn, $vacatedQuery);

// Expiring Leases (Existing)
$expiringQuery = "SELECT b.board_id, t.first_name, t.last_name, f.floor_num, r.room_num, bd.bed_num,
                 sy.academic_year, s.semester_label AS sem, t.tenant_id,
                 CASE WHEN s.semester_label = 'First Semester' THEN DATE_FORMAT(CONCAT(SUBSTRING_INDEX(sy.academic_year, '-', 1), '-12-31'), '%Y-%m-%d')
                      WHEN s.semester_label = 'Second Semester' THEN DATE_FORMAT(CONCAT(SUBSTRING_INDEX(sy.academic_year, '-', -1), '-05-31'), '%Y-%m-%d')
                      WHEN s.semester_label = 'Summer' THEN DATE_FORMAT(CONCAT(SUBSTRING_INDEX(sy.academic_year, '-', -1), '-07-31'), '%Y-%m-%d')
                      ELSE DATE_ADD(b.date_boarded, INTERVAL b.num_of_months_stay MONTH) END as end_date,
                 DATEDIFF( CASE WHEN s.semester_label = 'First Semester' THEN DATE_FORMAT(CONCAT(SUBSTRING_INDEX(sy.academic_year, '-', 1), '-12-31'), '%Y-%m-%d')
                               WHEN s.semester_label = 'Second Semester' THEN DATE_FORMAT(CONCAT(SUBSTRING_INDEX(sy.academic_year, '-', -1), '-05-31'), '%Y-%m-%d')
                               WHEN s.semester_label = 'Summer' THEN DATE_FORMAT(CONCAT(SUBSTRING_INDEX(sy.academic_year, '-', -1), '-07-31'), '%Y-%m-%d')
                               ELSE DATE_ADD(b.date_boarded, INTERVAL b.num_of_months_stay MONTH) END, CURDATE() ) as days_left
                 FROM board_info b JOIN tenants t ON b.tenant_id = t.tenant_id JOIN room_beds rb ON b.room_bed_id = rb.room_bed_id
                 JOIN beds bd ON rb.bed_id = bd.bed_id JOIN rooms r ON rb.room_id = r.room_id JOIN floors f ON r.floor_id = f.floor_id
                 JOIN year_sem ys ON b.year_sem_id = ys.year_sem_id JOIN school_year sy ON ys.sy_id = sy.sy_id JOIN semesters s ON ys.semester_id = s.semester_id
                 WHERE b.num_of_months_stay > 0 AND DATE_ADD(b.date_boarded, INTERVAL b.num_of_months_stay MONTH) >= CURDATE()
                 AND DATEDIFF( CASE WHEN s.semester_label = 'First Semester' THEN DATE_FORMAT(CONCAT(SUBSTRING_INDEX(sy.academic_year, '-', 1), '-12-31'), '%Y-%m-%d')
                                  WHEN s.semester_label = 'Second Semester' THEN DATE_FORMAT(CONCAT(SUBSTRING_INDEX(sy.academic_year, '-', -1), '-05-31'), '%Y-%m-%d')
                                  WHEN s.semester_label = 'Summer' THEN DATE_FORMAT(CONCAT(SUBSTRING_INDEX(sy.academic_year, '-', -1), '-07-31'), '%Y-%m-%d')
                                  ELSE DATE_ADD(b.date_boarded, INTERVAL b.num_of_months_stay MONTH) END, CURDATE() ) BETWEEN 0 AND 15
                 ORDER BY days_left ASC LIMIT 3";
$expiringResult = mysqli_query($conn, $expiringQuery);
if (!$expiringResult) { error_log("Error expiring leases query: " . mysqli_error($conn)); }

// Pending Payments (Existing)
$pendingPaymentsQuery = "SELECT p.payment_id, t.first_name, t.last_name, p.payment_date as bill_creation_or_due_date,
                        (p.monthly_bill * p.num_of_months) as amount_due,
                        DATEDIFF(DATE_ADD(p.payment_date, INTERVAL 1 MONTH), CURDATE()) as days_left_assuming_monthly_due
                        FROM payment p JOIN tenants t ON p.tenant_id = t.tenant_id
                        WHERE (p.tender IS NULL OR p.tender < (p.monthly_bill * p.num_of_months))
                        AND DATE_ADD(p.payment_date, INTERVAL 1 MONTH) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
                        ORDER BY days_left_assuming_monthly_due ASC LIMIT 3";
$pendingPaymentsResult = mysqli_query($conn, $pendingPaymentsQuery);
if (!$pendingPaymentsResult) { error_log("Error pending payments query: " . mysqli_error($conn)); }
?>

<div class="dashboard-container">
  <div class="header">
    <div class="head">
      <h1>Dashboard</h1>
      <p>Overview of your boardinghouse performance and statistics.</p>
    </div>
    <div class="header-actions">
      <button class="bttn btn-report" onclick="openReportModal()">
        <i class="fas fa-print"></i> Print Report
      </button>
      <a href="register.php" class="bttn btn-new">
        <i class="fas fa-user-plus"></i> Add New Tenant
      </a>
    </div>
  </div>

  <!-- Modal for Report Filtering -->
  <div id="reportModal" class="modal">
    <div class="modal-content">
      <span class="close" onclick="closeReportModal()">×</span>
      <h2>Generate Report</h2>
      <form id="reportFilterForm">
        <label for="school_year">School Year:</label>
        <select name="school_year" id="school_year" required>
          <option value="">Select School Year</option>
          <?php foreach ($school_years as $sy): ?>
            <option value="<?php echo $sy['sy_id']; ?>"><?php echo htmlspecialchars($sy['academic_year']); ?></option>
          <?php endforeach; ?>
        </select>
        <select hidden name="semester" id="semester">
          <option value="0">Entire Year</option>
        </select>
        <button type="submit" class="bttn btn-primary">Generate Report</button>
      </form>
    </div>
  </div>

  <div class="stats-grid">
    <div class="stat-card">
      <h3>Occupancy Rate</h3>
      <div class="value"><?php echo round($occupancyRate); ?>%</div>
      <div class="detail"><?php echo $occupiedBeds; ?> of <?php echo $totalBeds; ?> beds</div>
      <div class="progress-container"><div class="progress-bar progress-primary" style="width: <?php echo $occupancyRate; ?>%"></div></div>
    </div>
    <div class="stat-card">
      <h3>Available Rooms</h3>
      <div class="value"><?php echo $availableRooms; ?> <small>/ <?php echo $totalRooms; ?> total</small></div>
      <div class="detail"><?php echo $availableBeds; ?> beds available</div>
      <div class="progress-container"><div class="progress-bar progress-warning" style="width: <?php echo ($totalRooms > 0) ? (($availableRooms / $totalRooms) * 100) : 0; ?>%"></div></div>
    </div>
    <!-- NEW STAT CARD: Annual Income -->
    <div class="stat-card">
      <h3>Annual Income (<?php echo $currentYear; ?>)</h3>
      <div class="value">₱<?php echo number_format($annualIncome, 2); ?></div>
      <div class="detail">Total revenue for the year</div>
      <!-- Optional: Add a progress bar if you have an annual target -->
    </div>
    <!-- NEW STAT CARD: Active Tenants -->
    <div class="stat-card">
      <h3>Active Tenants</h3>
      <div class="value"><?php echo $totalActiveTenants; ?></div>
      <div class="detail">Currently residing tenants</div>
      <!-- Optional: Add a progress bar if you have a target capacity -->
    </div>
    <!-- Original Monthly Revenue Card -->
    <div class="stat-card">
      <h3>Monthly Revenue</h3>
      <div class="value">₱<?php echo number_format($monthlyRevenue, 2); // This is current month's total income ?></div>
      <div class="detail">Current Month Actual</div>
      <div class="progress-container"><div class="progress-bar progress-success" style="width: <?php echo ($monthlyRevenue > 0 && 50000 > 0) ? min(100, ($monthlyRevenue / 50000) * 100) : 0; ?>%"></div></div>
    </div>
    <!-- Original Rooms in Maintenance Card -->
    <div class="stat-card">
      <h3>Rooms In Maintenance</h3>
      <div class="value"><?php echo $maintenanceRooms; ?></div>
      <div class="detail"><?php echo ($totalRooms > 0) ? round(($maintenanceRooms / $totalRooms) * 100) : 0; ?>% of total</div>
      <div class="progress-container"><div class="progress-bar progress-danger" style="width: <?php echo ($totalRooms > 0) ? (($maintenanceRooms / $totalRooms) * 100) : 0; ?>%"></div></div>
    </div>
  </div>


  <!-- === NEW CHART SECTIONS === -->
  <div class="content-grid">
    <div class="section chart-section">
      <h2>Monthly Income (<?php echo $currentYear; ?>)</h2>
      <div class="chart-container medium-chart">
        <canvas id="monthlyIncomeChart"></canvas>
      </div>
    </div>

    <div class="section chart-section">
      <h2>Monthly Expenses Breakdown (<?php echo $currentYear; ?>)</h2>
      <div class="chart-container medium-chart">
        <canvas id="monthlyExpensesChart"></canvas>
      </div>
    </div>
  </div>

  <div class="content-grid">
    <div class="section chart-section">
      <h2>Current Month: Income vs. Expenses</h2>
      <div class="chart-container small-chart"> <!-- You might need to style .small-chart height -->
        <canvas id="incomeExpensePieChart"></canvas>
      </div>
    </div>
    <div class="section chart-section">
      <h2>Floor Vacancy Overview</h2>
      <div class="chart-container medium-chart">
        <canvas id="floorVacancyChart"></canvas>
      </div>
    </div>
    </div>
  </div>

  <!-- Existing Lower Grid with Tenant Alerts and Recent Activity -->
  <div class="content-grid lower-grid">
    <div class="section list-section">
      <h2>Tenant Alerts</h2>
      <div class="tab-buttons">
        <button class="tab-btn active" data-tab="expiring"><i class="fas fa-calendar-times"></i> Expiring Leases</button>
        <button class="tab-btn" data-tab="payments"><i class="fas fa-file-invoice-dollar"></i> Pending Payments</button>
      </div>

      <div class="tab-content active" id="expiring">
        <?php if($expiringResult && mysqli_num_rows($expiringResult) > 0): ?>
          <?php while($row = mysqli_fetch_assoc($expiringResult)): ?>
            <div class="alert-card">
              <div class="alert-icon"><i class="fas fa-user-clock"></i></div>
              <div class="alert-details">
                <strong><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></strong>
                <span>(Rm <?php echo htmlspecialchars($row['room_num']); ?>-<?php echo htmlspecialchars($row['bed_num']); ?>)</span><br>
                <small>Lease ends: <?php echo date('M d, Y', strtotime($row['end_date'])); ?> (<?php echo htmlspecialchars(ucfirst($row['sem'])); ?>)</small>
              </div>
              <div class="alert-action">
                <span class="days-left <?php echo ($row['days_left'] <= 7) ? 'urgent' : ''; ?>">
                  <?php echo $row['days_left']; ?> days
                </span>
                <a href="manage_lease.php?id=<?php echo $row['tenant_id'];?>" class="bttn btn-xs btn-renew">Manage</a>
              </div>
            </div>
          <?php endwhile; ?>
        <?php else: ?>
          <div class="alert-card no-alerts"><i class="fas fa-check-circle"></i> No leases expiring soon.</div>
        <?php endif; ?>
      </div>

      <div class="tab-content" id="payments">
        <?php if($pendingPaymentsResult && mysqli_num_rows($pendingPaymentsResult) > 0): ?>
          <?php while($row = mysqli_fetch_assoc($pendingPaymentsResult)): ?>
            <div class="alert-card">
              <div class="alert-icon"><i class="fas fa-exclamation-triangle"></i></div>
              <div class="alert-details">
                <strong><?php echo htmlspecialchars($row['first_name'] . ' ' . $row['last_name']); ?></strong><br>
                <small>Amount Due: ₱<?php echo number_format($row['amount_due'], 2); ?> on <?php echo date('M d, Y', strtotime($row['bill_creation_or_due_date']));?></small>
              </div>
              <div class="alert-action">
                <span class="days-left <?php echo ($row['days_left_assuming_monthly_due'] <= 3) ? 'urgent' : ''; ?>">
                  <?php echo $row['days_left_assuming_monthly_due']; ?> days left
                </span>
                <a href="tenant_profile.php?id=<?php echo $row['payment_id'];?>" class="bttn btn-xs btn-payment-action">View/Pay</a>
              </div>
            </div>
          <?php endwhile; ?>
        <?php else: ?>
          <div class="alert-card no-alerts"><i class="fas fa-check-circle"></i> No payments pending soon.</div>
        <?php endif; ?>
      </div>
    </div>

    <div class="section list-section">
      <h2>Recent Room Activity</h2>
      <p class="sub-text">Shows rooms with recent tenant boarding activity. <br><span style="font-size:0.8em; color:#aaa;">(Note: "Vacated" status requires more specific data like departure dates.)</span></p>
      <?php if($vacatedResult && mysqli_num_rows($vacatedResult) > 0): ?>
        <?php while($row = mysqli_fetch_assoc($vacatedResult)): ?>
          <div class="activity-card">
            <div class="activity-icon"><i class="fas fa-door-open"></i></div>
            <div class="activity-details">
              <strong>Floor <?php echo htmlspecialchars($row['floor_num']); ?>, Room <?php echo htmlspecialchars($row['room_num']); ?></strong><br>
              <small>Recent Tenants: <?php echo htmlspecialchars($row['recent_tenants'] ?? 'N/A'); ?><br>
              Last Activity: <?php echo date('M d, Y', strtotime($row['last_board_activity_date'])); ?></small>
            </div>
          </div>
        <?php endwhile; ?>
      <?php else: ?>
        <div class="activity-card no-alerts"><i class="fas fa-moon"></i> No significant room activity recently.</div>
      <?php endif; ?>
    </div>
  </div>


<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Existing Chart.js for Floor Vacancy
    const ctxFloor = document.getElementById('floorVacancyChart')?.getContext('2d');
    if (ctxFloor) {
        new Chart(ctxFloor, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($floors); ?>,
                datasets: [
                    { label: 'Occupied Beds', data: <?php echo json_encode($occupied_floor_beds); ?>, backgroundColor: '#8367C7', borderColor: '#7357B7', borderWidth: 1 },
                    { label: 'Vacant Beds', data: <?php echo json_encode($vacant_floor_beds); ?>, backgroundColor: '#3a3a5a', borderColor: '#2a2a4a', borderWidth: 1 }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false, indexAxis: 'y',
                plugins: { legend: { labels: { color: '#d6d6d6' } }, tooltip: { bodyColor: '#d6d6d6', titleColor: '#d6d6d6'} },
                scales: {
                    y: { stacked: true, ticks: { color: '#d6d6d6' }, grid: { color: 'rgba(214, 214, 214, 0.1)' } },
                    x: { stacked: true, ticks: { color: '#d6d6d6', stepSize: 1 }, title: { display: true, text: 'Number of Beds', color: '#d6d6d6' }, grid: { color: 'rgba(214, 214, 214, 0.1)' } }
                }
            }
        });
    }

    // --- NEW CHART: Monthly Income (Current Year) ---
    const monthlyIncomeCtx = document.getElementById('monthlyIncomeChart')?.getContext('2d');
    if (monthlyIncomeCtx) {
        new Chart(monthlyIncomeCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($monthlyIncomeLabels); ?>,
                datasets: [{
                    label: 'Monthly Income',
                    data: <?php echo json_encode($monthlyIncomeValues); ?>,
                    borderColor: '#27ae60', // Green
                    backgroundColor: 'rgba(39, 174, 96, 0.1)',
                    tension: 0.3,
                    fill: true,
                    pointBackgroundColor: '#27ae60',
                    pointBorderColor: '#fff',
                    pointHoverRadius: 7
                }]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { labels: { color: '#d6d6d6' } }, tooltip: { bodyColor: '#d6d6d6', titleColor: '#d6d6d6', callbacks: { label: ctx => `${ctx.dataset.label}: ₱${parseFloat(ctx.raw).toLocaleString(undefined, {minimumFractionDigits:2,maximumFractionDigits:2})}` }}},
                scales: { y: { beginAtZero: true, ticks: { color: '#d6d6d6', callback: val => `₱${parseFloat(val).toLocaleString()}` }, title: { display: true, text: 'Amount (₱)', color: '#d6d6d6' }, grid: { color: 'rgba(214, 214, 214, 0.1)' } }, x: { ticks: { color: '#d6d6d6' }, title: { display: true, text: 'Month', color: '#d6d6d6' }, grid: { display: false } } },
                interaction: { intersect: false, mode: 'index' }
            }
        });
    }

    // --- NEW CHART: Monthly Expenses Breakdown (Current Year) ---
    const monthlyExpensesCtx = document.getElementById('monthlyExpensesChart')?.getContext('2d');
    if (monthlyExpensesCtx) {
        new Chart(monthlyExpensesCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($monthlyIncomeLabels); ?>, // Reuse month labels
                datasets: [
                    {
                        label: 'Water Expenses',
                        data: <?php echo json_encode($monthlyExpenseWaterValues); ?>,
                        borderColor: '#3498db', // Blue
                        backgroundColor: 'rgba(52, 152, 219, 0.1)',
                        tension: 0.3, fill: true, pointBackgroundColor: '#3498db', pointBorderColor: '#fff', pointHoverRadius: 7
                    },
                    {
                        label: 'Electric Expenses',
                        data: <?php echo json_encode($monthlyExpenseElectricValues); ?>,
                        borderColor: '#f1c40f', // Yellow
                        backgroundColor: 'rgba(241, 196, 15, 0.1)',
                        tension: 0.3, fill: true, pointBackgroundColor: '#f1c40f', pointBorderColor: '#fff', pointHoverRadius: 7
                    },
                    {
                        label: 'Other Expenses',
                        data: <?php echo json_encode($monthlyExpenseOthersValues); ?>,
                        borderColor: '#e74c3c', // Red
                        backgroundColor: 'rgba(231, 76, 60, 0.1)',
                        tension: 0.3, fill: true, pointBackgroundColor: '#e74c3c', pointBorderColor: '#fff', pointHoverRadius: 7
                    }
                ]
            },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: { legend: { labels: { color: '#d6d6d6' } }, tooltip: { bodyColor: '#d6d6d6', titleColor: '#d6d6d6', callbacks: { label: ctx => `${ctx.dataset.label}: ₱${parseFloat(ctx.raw).toLocaleString(undefined, {minimumFractionDigits:2,maximumFractionDigits:2})}` }}},
                scales: { y: { beginAtZero: true, ticks: { color: '#d6d6d6', callback: val => `₱${parseFloat(val).toLocaleString()}` }, title: { display: true, text: 'Amount (₱)', color: '#d6d6d6' }, grid: { color: 'rgba(214, 214, 214, 0.1)' } }, x: { ticks: { color: '#d6d6d6' }, title: { display: true, text: 'Month', color: '#d6d6d6' }, grid: { display: false } } },
                interaction: { intersect: false, mode: 'index' }
            }
        });
    }

    // --- NEW CHART: Income vs. Expenses Pie Chart (Current Month) ---
    const incomeExpensePieCtx = document.getElementById('incomeExpensePieChart')?.getContext('2d');
    if (incomeExpensePieCtx) {
        new Chart(incomeExpensePieCtx, {
            type: 'pie',
            data: {
                labels: ['Total Income', 'Total Expenses'],
                datasets: [{
                    label: 'Current Month Finances',
                    data: [<?php echo $currentMonthTotalIncome; ?>, <?php echo $currentMonthTotalExpenses; ?>],
                    backgroundColor: ['#27ae60', '#c0392b'], // Green for income, Red for expenses
                    borderColor: ['#228B22', '#B22222'], // Darker border
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'top', labels: { color: '#d6d6d6' } },
                    title: { display: false }, // Title is in H2 tag above canvas
                    tooltip: {
                        bodyColor: '#d6d6d6', titleColor: '#d6d6d6',
                        callbacks: {
                            label: function(context) {
                                let label = context.label || '';
                                if (label) {
                                    label += ': ';
                                }
                                if (context.parsed !== null) {
                                    label += '₱' + parseFloat(context.parsed).toLocaleString(undefined, {minimumFractionDigits:2,maximumFractionDigits:2});
                                }
                                return label;
                            }
                        }
                    }
                }
            }
        });
    }

    // Existing Tab functionality
    const tabButtons = document.querySelectorAll('.tab-btn');
    const tabContents = document.querySelectorAll('.tab-content');
    tabButtons.forEach(button => {
        button.addEventListener('click', () => {
            tabButtons.forEach(btn => btn.classList.remove('active'));
            button.classList.add('active');
            const targetTab = button.dataset.tab;
            tabContents.forEach(content => {
                content.style.display = content.id === targetTab ? 'block' : 'none';
                content.classList.toggle('active', content.id === targetTab);
            });
        });
    });
    if (tabButtons.length > 0 && document.querySelector('.tab-content.active')) {
        document.querySelector('.tab-content.active').style.display = 'block';
    } else if (tabContents.length > 0) {
        tabContents[0].style.display = 'block';
        if(tabButtons.length > 0) tabButtons[0].classList.add('active');
    }
});

// Modal handling (Existing)
function openReportModal() {
    document.getElementById('reportModal').style.display = 'block';
}

function closeReportModal() {
    document.getElementById('reportModal').style.display = 'none';
}

document.getElementById('reportFilterForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const schoolYear = document.getElementById('school_year').value;
    const semester = document.getElementById('semester').value;

    if (!schoolYear) {
        alert('Please select a school year.');
        return;
    }

    fetch('generate_report.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `school_year=${encodeURIComponent(schoolYear)}&semester=${encodeURIComponent(semester)}`
    })
    .then(response => {
        if (!response.ok) {
            throw new Error(`HTTP error! Status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        if (data.error) {
            console.error('Server error:', data.error);
            alert('Error generating report: ' + data.error);
            return;
        }
        console.log('Report data:', data); // Log successful response
        printDashboardReport(data);
        closeReportModal();
    })
    .catch(error => {
        console.error('Fetch error:', error);
        alert('An error occurred while generating the report: ' + error.message);
    });
});
function printDashboardReport(data) {
    const printWindow = window.open('', '_blank', 'height=800,width=1000');
    printWindow.document.write(`<html><head><title>Boardinghouse ${data.report_type === 'year' ? 'Annual' : 'Semester'} Report ${data.academic_year}${data.report_type === 'semester' ? ' - ' + data.semester_label : ''}</title>`);
    printWindow.document.write('<style>');
    printWindow.document.write(`
        body { font-family: Arial, sans-serif; margin: 20px; color: #333; }
        .print-container { max-width: 900px; margin: 0 auto; }
        .report-main-header-print h1 { font-size: 28px; color: #004A99; margin-bottom: 5px; font-weight: bold; text-align: left;}
        .report-subheader-print p { font-size: 16px; color: #333; margin: 4px 0; text-align: left; }
        .report-info-print { margin-bottom: 25px; }
        .semester-header { font-size: 20px; color: #004A99; font-weight: bold; margin: 20px 0 10px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 30px; font-size: 13px; }
        th, td { border: 1px solid #ccc; padding: 8px 10px; text-align: left; }
        th { background-color: #e9ecef; font-weight: bold; color: #212529; text-align: center; }
        td.text-right, th.text-right { text-align: right; }
        td.text-center, th.text-center { text-align: center; }
        .total-row-print td { font-weight: bold; background-color: #f8f9fa; }
        .net-income-section-print { margin-top: 20px; padding-top: 15px; border-top: 1px solid #eee; }
        .net-income-section-print h3 { font-size: 18px; color: #333; margin-bottom: 10px; }
        .net-income-section-print p { font-size: 15px; margin: 5px 0; line-height: 1.6; }
        .net-income-section-print p strong.label { display: inline-block; min-width: 200px; }
        @media print {
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; margin: 10mm; font-size: 10pt; }
            .print-container { max-width: 100%; box-shadow: none; border: none; padding:0; }
            .report-main-header-print h1 { font-size: 20pt; }
            .report-subheader-print p { font-size: 10pt;}
            table { font-size: 9pt; margin-bottom: 15px; }
            th, td { padding: 5px; }
            .net-income-section-print h3 { font-size: 14pt; }
            .net-income-section-print p { font-size: 10pt; }
        }
    `);
    printWindow.document.write('</style></head><body onload="window.print(); setTimeout(window.close, 200);">');
    printWindow.document.write('<div class="print-container">');

    printWindow.document.write('<div class="report-main-header-print">');
    printWindow.document.write(`<h1>Boardinghouse ${data.report_type === 'year' ? 'Annual' : 'Semester'} Report ${data.academic_year}${data.report_type === 'semester' ? ' - ' + data.semester_label : ''}</h1>`);
    printWindow.document.write('</div>');
    printWindow.document.write('<div class="report-info-print report-subheader-print">');
    printWindow.document.write('<p>Non-Airconditioned Room (3-Story Building)</p>');
    printWindow.document.write('<p>Monthly Rate: ₱1100 per tenant</p>');
    printWindow.document.write('<p>Location: Brgy. Rizal, Southern Leyte</p>');
    printWindow.document.write('</div>');

    // Define semester months
    const semesterMonths = {
        'First Semester': ['August', 'September', 'October', 'November', 'December'],
        'Second Semester': ['January', 'February', 'March', 'April', 'May'],
        'Summer': ['June', 'July']
    };

    // Group data by semester for annual reports
    const semesters = data.report_type === 'semester' ? [data.semester_label] : ['First Semester', 'Second Semester', 'Summer'];
    semesters.forEach(semester => {
        const months = semesterMonths[semester] || [];
        const semesterData = data.annual_report_data.filter(row => months.includes(row.month));
        if (semesterData.length === 0 && data.report_type === 'semester') return;

        printWindow.document.write(`<h2 class="semester-header">${semester}</h2>`);
        printWindow.document.write('<table>');
        printWindow.document.write(`
            <thead>
                <tr>
                    <th rowspan="2" class="text-center">Month</th>
                    <th rowspan="2" class="text-center">Tenants</th>
                    <th colspan="2" class="text-center">Income</th>
                    <th colspan="2" class="text-center">Expenses</th>
                    <th rowspan="2" class="text-center">Total Expenses</th>
                </tr>
                <tr>
                    <th class="text-center">Monthly Payment</th>
                    <th class="text-center">Charges/Appliances</th>
                    <th class="text-center">Electric Bill</th>
                    <th class="text-center">Water Bill</th>
                </tr>
            </thead>
        `);
        printWindow.document.write('<tbody>');
        semesterData.forEach(row => {
            printWindow.document.write(`
                <tr>
                    <td>${row.month}</td>
                    <td class="text-center">${row.tenants}</td>
                    <td class="text-right">₱${parseFloat(row.monthly_payment).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="text-right">₱${parseFloat(row.charges_appliances_income).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="text-right">₱${parseFloat(row.electric_bill).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="text-right">₱${parseFloat(row.water_bill).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="text-right">₱${parseFloat(row.total_expenses).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                </tr>
            `);
        });
        printWindow.document.write('</tbody>');
        printWindow.document.write('</table>');
    });

    printWindow.document.write('<table><tfoot>');
    printWindow.document.write(`
        <tr class="total-row-print">
            <td>TOTAL</td>
            <td class="text-center">${data.annual_totals.total_tenants}</td>
            <td class="text-right">₱${parseFloat(data.annual_totals.total_monthly_payment).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
            <td class="text-right">₱${parseFloat(data.annual_totals.total_charges_appliances_income).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
            <td class="text-right"></td>
            <td class="text-right"></td>
            <td class="text-right">₱${parseFloat(data.annual_totals.grand_total_expenses).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
        </tr>
    `);
    printWindow.document.write('</tfoot></table>');

    printWindow.document.write('<div class="net-income-section-print">');
    printWindow.document.write('<h3>C. Net Income</h3>');
    printWindow.document.write(`<p><strong class="label">${data.report_type === 'year' ? 'Annual' : 'Semester'} Rental Income:</strong> ₱${parseFloat(data.annual_net_income.annual_rental_income).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</p>`);
    printWindow.document.write(`<p><strong class="label">Total Expenses:</strong> ₱${parseFloat(data.annual_net_income.total_expenses).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</p>`);
    printWindow.document.write(`<p><strong class="label">Net Profit:</strong> ₱${parseFloat(data.annual_net_income.net_profit).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</p>`);
    printWindow.document.write('</div>');

    printWindow.document.write('</div>');
    printWindow.document.write('</body></html>');
    printWindow.document.close();
}

function openGeneralPaymentModal() { // Existing
    alert("General payment modal functionality to be implemented. Typically, select a tenant first from the list.");
}
</script>

<style>
/* Modal styles (Existing) */
.modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background-color: rgba(0,0,0,0.4); }
.modal-content { background-color:#1F1F3A; margin: 15% auto; padding: 20px; border: 1px solid #888; width: 80%; max-width: 500px; border-radius: 8px; }
.close { color: #aaa; float: right; font-size: 28px; font-weight: bold; cursor: pointer; }
.close:hover, .close:focus { color: #000; text-decoration: none; cursor: pointer; }
#reportFilterForm { display: flex; flex-direction: column; gap: 15px; }
#reportFilterForm label { font-weight: bold; }
#reportFilterForm select, #reportFilterForm button { padding: 10px; border-radius: 4px; border: 1px solid #ccc; font-size: 16px; }
#reportFilterForm button { background-color: #004A99; color: white; border: none; cursor: pointer; }
#reportFilterForm button:hover { background-color: #003880; }

/* Styles for chart containers if needed */
.chart-container.small-chart {
    height: 300px; /* Adjust as needed for pie chart */
}
.chart-container.medium-chart {
    height: 350px; /* Adjust as needed for line charts */
}
.stats-grid { /* Ensure it can handle 6 items, e.g., 3x2 or wrap */
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); /* Example for responsiveness */
    gap: 20px; /* Adjust gap as in your original CSS */
}
.content-grid { /* Assuming this is already styled for 2 columns or similar */
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); /* Example for 2 columns, adjust minmax */
    gap: 20px; /* Adjust gap */
    margin-bottom: 20px; /* Spacing between chart rows */
}

</style>
<?php
include 'footer.php';
?>