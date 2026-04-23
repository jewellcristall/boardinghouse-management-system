<?php
ini_set('log_errors', 1);
ini_set('error_log', 'error.log');
ob_start();

include 'header.php';
header('Content-Type: application/json');

// Test database connection
if (!isset($conn) || $conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    echo json_encode(['error' => 'Database connection failed']);
    exit;
}

// Log POST data for debugging
error_log("POST data: " . print_r($_POST, true));

// Get filter inputs
$report_year = isset($_POST['school_year']) ? (int)$_POST['school_year'] : null;
$report_semester = isset($_POST['semester']) ? (int)$_POST['semester'] : 0;
$report_type = $report_semester == 0 ? 'year' : 'semester';

if (!$report_year) {
    error_log("School year not provided");
    echo json_encode(['error' => 'School year is required']);
    exit;
}

// Check session
if (!isset($_SESSION['user_id'])) {
    error_log("Session user_id not set");
    echo json_encode(['error' => 'User session not found']);
    exit;
}

// Fetch school year details
$sy_query = "SELECT academic_year FROM school_year WHERE sy_id = ?";
$sy_stmt = $conn->prepare($sy_query);
$sy_stmt->bind_param("i", $report_year);
$sy_stmt->execute();
$sy_result = $sy_stmt->get_result();
if ($sy_result->num_rows == 0) {
    error_log("Invalid school year ID: $report_year");
    echo json_encode(['error' => 'Invalid school year']);
    exit;
}
$academic_year = $sy_result->fetch_assoc()['academic_year'];
$sy_stmt->close();

// Fetch semester label if specific semester is selected
$semester_label = 'Entire Year';
if ($report_semester != 0) {
    $sem_query = "SELECT semester_label FROM semesters WHERE semester_id = ?";
    $sem_stmt = $conn->prepare($sem_query);
    $sem_stmt->bind_param("i", $report_semester);
    $sem_stmt->execute();
    $sem_result = $sem_stmt->get_result();
    if ($sem_result->num_rows == 0) {
        error_log("Invalid semester ID: $report_semester");
        echo json_encode(['error' => 'Invalid semester']);
        exit;
    }
    $semester_label = $sem_result->fetch_assoc()['semester_label'];
    $sem_stmt->close();
}

// Define semester month mappings
$semester_months = [
    4 => ['August', 'September', 'October', 'November', 'December'], // First Semester
    5 => ['January', 'February', 'March', 'April', 'May'], // Second Semester
    6 => ['June', 'July'] // Summer
];

// All months for annual reports
$all_months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

// Determine semesters to process
$semesters_to_process = $report_semester != 0 ? [$report_semester] : [4, 5, 6];

// Split academic year
$year_parts = explode('-', $academic_year);
$start_year = (int)$year_parts[0];
$end_year = (int)$year_parts[1];

// Initialize report data
$annual_report_data = [];
$annual_totals = [
    'total_tenants' => 0,
    'total_monthly_payment' => 0,
    'total_charges_appliances_income' => 0,
    'total_electric_bill' => 0,
    'total_water_bill' => 0,
    'grand_total_expenses' => 0
];
$data_exists = false;

// Process each semester
foreach ($semesters_to_process as $semester_id) {
    $months = $semester_months[$semester_id] ?? [];
    foreach ($months as $month_name) {
        $month_num = str_pad(array_search($month_name, $all_months) + 1, 2, '0', STR_PAD_LEFT);
        $report_year_date = ($month_num >= 8 && $semester_id != 5) ? $start_year : $end_year;
        $current_month_start = "$report_year_date-$month_num-01";
        $current_month_end = date('Y-m-t', strtotime($current_month_start));

        // Fetch active tenants
        $active_tenants = 0;
        $tenant_query = "
            SELECT COUNT(DISTINCT bi.tenant_id) as count
            FROM board_info bi
            JOIN contracts c ON bi.tenant_id = c.tenant_id
            WHERE bi.num_of_months_stay > 0
              AND c.status = 'Active'
              AND bi.date_boarded <= ?
              AND DATE_ADD(bi.date_boarded, INTERVAL bi.num_of_months_stay MONTH) >= ?";
        if ($report_semester != 0) {
            $tenant_query .= " AND bi.year_sem_id IN (SELECT year_sem_id FROM year_sem WHERE semester_id = ? AND sy_id = ?)";
        }
        $stmt_tenants = $conn->prepare($tenant_query);
        if ($report_semester != 0) {
            $stmt_tenants->bind_param("ssii", $current_month_end, $current_month_start, $semester_id, $report_year);
        } else {
            $stmt_tenants->bind_param("ss", $current_month_end, $current_month_start);
        }
        $stmt_tenants->execute();
        if ($stmt_tenants->error) {
            error_log("Tenant query error for $month_name: " . $stmt_tenants->error);
            echo json_encode(['error' => 'Tenant query failed']);
            exit;
        }
        $result_tenants = $stmt_tenants->get_result();
        if ($row_tenants = $result_tenants->fetch_assoc()) {
            $active_tenants = (int)$row_tenants['count'];
        }
        $stmt_tenants->close();

        // Fetch monthly payment income
        $monthly_payment = 0;
        $payment_query = "
            SELECT COALESCE(SUM(p.tender - p.payment_change), 0) as total
            FROM payment p
            JOIN board_info bi ON p.tenant_id = bi.tenant_id
            WHERE p.payment_date BETWEEN ? AND ?";
        if ($report_semester != 0) {
            $payment_query .= " AND bi.year_sem_id IN (SELECT year_sem_id FROM year_sem WHERE semester_id = ? AND sy_id = ?)";
        }
        $stmt_payment = $conn->prepare($payment_query);
        if ($report_semester != 0) {
            $stmt_payment->bind_param("ssii", $current_month_start, $current_month_end, $semester_id, $report_year);
        } else {
            $stmt_payment->bind_param("ss", $current_month_start, $current_month_end);
        }
        $stmt_payment->execute();
        if ($stmt_payment->error) {
            error_log("Payment query error for $month_name: " . $stmt_payment->error);
            echo json_encode(['error' => 'Payment query failed']);
            exit;
        }
        $result_payment = $stmt_payment->get_result();
        if ($row_payment = $result_payment->fetch_assoc()) {
            $monthly_payment = (float)$row_payment['total'];
        }
        $stmt_payment->close();

        // Fetch other income (charges + appliances)
        $charges_appliances_income = 0;

        // Charges
        $charge_query = "
            SELECT COALESCE(SUM(c.amount), 0) as total
            FROM charge c
            JOIN board_info bi ON c.tenant_id = bi.tenant_id
            WHERE c.date_charge BETWEEN ? AND ?";
        if ($report_semester != 0) {
            $charge_query .= " AND bi.year_sem_id IN (SELECT year_sem_id FROM year_sem WHERE semester_id = ? AND sy_id = ?)";
        }
        $stmt_charges = $conn->prepare($charge_query);
        if ($report_semester != 0) {
            $stmt_charges->bind_param("ssii", $current_month_start, $current_month_end, $semester_id, $report_year);
        } else {
            $stmt_charges->bind_param("ss", $current_month_start, $current_month_end);
        }
        $stmt_charges->execute();
        if ($stmt_charges->error) {
            error_log("Charge query error for $month_name: " . $stmt_charges->error);
            echo json_encode(['error' => 'Charge query failed']);
            exit;
        }
        $result_charges = $stmt_charges->get_result();
        if ($row_charges = $result_charges->fetch_assoc()) {
            $charges_appliances_income += (float)$row_charges['total'];
        }
        $stmt_charges->close();

        // Appliances
        $appliance_query = "
            SELECT COALESCE(SUM(appl.amount), 0) as total
            FROM tenant_appliances ta
            JOIN appliances appl ON ta.appliance_id = appl.appliance_id
            JOIN board_info bi ON ta.tenant_id = bi.tenant_id
            WHERE appl.amount > 0
              AND ta.status IN ('Active', 'Fully Paid')
              AND bi.date_boarded <= ?
              AND DATE_ADD(bi.date_boarded, INTERVAL bi.num_of_months_stay MONTH) >= ?
              AND ta.date_added <= ?
              AND DATE_ADD(ta.date_added, INTERVAL ta.intended_duration_months MONTH) >= ?";
        if ($report_semester != 0) {
            $appliance_query .= " AND bi.year_sem_id IN (SELECT year_sem_id FROM year_sem WHERE semester_id = ? AND sy_id = ?)";
        }
        $stmt_appliances = $conn->prepare($appliance_query);
        if ($report_semester != 0) {
            $stmt_appliances->bind_param("ssssii", $current_month_end, $current_month_start, $current_month_end, $current_month_start, $semester_id, $report_year);
        } else {
            $stmt_appliances->bind_param("ssss", $current_month_end, $current_month_start, $current_month_end, $current_month_start);
        }
        $stmt_appliances->execute();
        if ($stmt_appliances->error) {
            error_log("Appliance query error for $month_name: " . $stmt_appliances->error);
            echo json_encode(['error' => 'Appliance query failed']);
            exit;
        }
        $result_appliances = $stmt_appliances->get_result();
        if ($row_appliances = $result_appliances->fetch_assoc()) {
            $charges_appliances_income += (float)$row_appliances['total'];
        }
        $stmt_appliances->close();

        // Fetch expenses
        $electric_bill = 0;
        $water_bill = 0;
        $expense_query = "
            SELECT COALESCE(SUM(CASE WHEN e.name_of_expense LIKE '%Electric%' THEN e.amount ELSE 0 END), 0) AS electric,
                   COALESCE(SUM(CASE WHEN e.name_of_expense LIKE '%Water%' THEN e.amount ELSE 0 END), 0) AS water
            FROM expenses e
            WHERE e.expense_date BETWEEN ? AND ?";
        $stmt_expenses = $conn->prepare($expense_query);
        $stmt_expenses->bind_param("ss", $current_month_start, $current_month_end);
        $stmt_expenses->execute();
        if ($stmt_expenses->error) {
            error_log("Expense query error for $month_name: " . $stmt_expenses->error);
            echo json_encode(['error' => 'Expense query failed']);
            exit;
        }
        $result_expenses = $stmt_expenses->get_result();
        if ($row_expenses = $result_expenses->fetch_assoc()) {
            $electric_bill = (float)$row_expenses['electric'];
            $water_bill = (float)$row_expenses['water'];
        }
        $stmt_expenses->close();

        // Total expenses (exclude other expenses to match printDashboardReport)
        $total_expenses = $electric_bill + $water_bill;

        // Store monthly data
        $annual_report_data[] = [
            'month' => $month_name,
            'tenants' => $active_tenants,
            'monthly_payment' => number_format($monthly_payment, 2, '.', ''),
            'charges_appliances_income' => number_format($charges_appliances_income, 2, '.', ''),
            'electric_bill' => number_format($electric_bill, 2, '.', ''),
            'water_bill' => number_format($water_bill, 2, '.', ''),
            'total_expenses' => number_format($total_expenses, 2, '.', '')
        ];

        // Update totals
        $annual_totals['total_tenants'] += $active_tenants;
        $annual_totals['total_monthly_payment'] += $monthly_payment;
        $annual_totals['total_charges_appliances_income'] += $charges_appliances_income;
        $annual_totals['total_electric_bill'] += $electric_bill;
        $annual_totals['total_water_bill'] += $water_bill;
        $annual_totals['grand_total_expenses'] += $total_expenses;

        // Check if any data exists
        if ($active_tenants > 0 || $monthly_payment > 0 || $charges_appliances_income > 0 || $total_expenses > 0) {
            $data_exists = true;
        }
    }
}

// Check if any data was found
if (!$data_exists) {
    error_log("No data found for school year $academic_year, semester $semester_label");
    echo json_encode(['error' => 'No data found for the selected school year/semester']);
    exit;
}

// Calculate net income
$annual_net_income = [
    'annual_rental_income' => $annual_totals['total_monthly_payment'] + $annual_totals['total_charges_appliances_income'],
    'total_expenses' => $annual_totals['grand_total_expenses'],
    'net_profit' => ($annual_totals['total_monthly_payment'] + $annual_totals['total_charges_appliances_income']) - $annual_totals['grand_total_expenses']
];

ob_end_clean();
echo json_encode([
    'report_type' => $report_type,
    'academic_year' => $academic_year,
    'semester_label' => $semester_label,
    'annual_report_data' => $annual_report_data,
    'annual_totals' => $annual_totals,
    'annual_net_income' => $annual_net_income
]);

$conn->close();
?>