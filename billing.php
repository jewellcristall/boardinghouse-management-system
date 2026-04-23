<?php
include 'header.php';
if (!isset($_SESSION['username'])) {
    header("Location: landing.php");
    exit();
}
$current_page = basename($_SERVER['PHP_SELF']);

  // Accept Payment Handler
  if (isset($_POST['accept_payment'])) { 
      $tenant_id = intval($_POST['tenant_id']);
      $payment_type = $_POST['payment_type'];
      $other_details = isset($_POST['other_details']) ? trim($conn->real_escape_string($_POST['other_details'])) : '';
      $amount = floatval($_POST['amount']);
      $num_months = intval($_POST['num_months']) ?: 1;
      $mode_of_payment = $_POST['mode_of_payment'];
      $tender = floatval($_POST['tender']);
      $remarks = isset($_POST['remarks']) ? $conn->real_escape_string($_POST['remarks']) : '';

      // Require details for 'Other' payment type
      if ($payment_type === 'Other' && $other_details === '') {
          $_SESSION['error_message'] = "Please provide details for 'Other' payment type.";
          header("Location: billing.php");
          exit();
      }

      // Validate tender amount
      if ($tender < $amount * $num_months && $mode_of_payment !== 'pending') {
          $_SESSION['error_message'] = "Tendered amount must be equal to or greater than the payment amount";
          header("Location: billing.php");
          exit();
      }

      $desc = $payment_type == 'Other' ? $other_details : $payment_type;
      $total_payment = $amount * $num_months;
      $payment_change = max($tender - $total_payment, 0);
      // Remove tenant_app_id, add total_payment and payment_change
      $sql = "INSERT INTO payment (mode_of_payment, monthly_bill, num_of_months, total_payment, tender, payment_change, tenant_id, payment_date) VALUES ('$mode_of_payment', $amount, $num_months, $total_payment, $tender, $payment_change, $tenant_id, NOW())";
      
      if ($conn->query($sql)) {
          $payment_id = $conn->insert_id;
          // Insert receipt
          $receipt_no = 'RCPT-' . date('Ymd') . '-' . str_pad($payment_id, 5, '0', STR_PAD_LEFT);
          $conn->query("INSERT INTO receipts (payment_id, receipt_no, remarks, description, created_at) VALUES ($payment_id, '$receipt_no', '$remarks', '$desc', NOW())");
          // Store receipt URL in session and redirect
          $_SESSION['last_receipt_url'] = "print_receipt_bill.php?receipt_no=$receipt_no";
          header("Location: billing.php?show_receipt=1");
          exit();
      } else {
          $_SESSION['error_message'] = "Error processing payment: " . $conn->error;
          header("Location: billing.php");
          exit();
      }
  }

  // Update Payment Handler
  if (isset($_POST['update_payment'])) {
      $pid = intval($_POST['update_payment_id']);
      $mbill = floatval($_POST['update_monthly_bill']);
      $nmonths = intval($_POST['update_num_months']);
      $tender = floatval($_POST['update_tender']);
      $reason = $conn->real_escape_string($_POST['update_reason']);
      $ptype = isset($_POST['update_payment_type']) ? $conn->real_escape_string($_POST['update_payment_type']) : '';
      $other_details = isset($_POST['update_other_details']) ? trim($conn->real_escape_string($_POST['update_other_details'])) : '';
      $total_payment = $mbill * $nmonths;
      $payment_change = max($tender - $total_payment, 0);

      // Require details for 'Other' payment type
      if ($ptype === 'Other' && $other_details === '') {
          $_SESSION['error_message'] = "Please provide details for 'Other' payment type.";
          header("Location: billing.php");
          exit();
      }

      // Validate tender amount
      $current_payment = $conn->query("SELECT mode_of_payment FROM payment WHERE payment_id = $pid")->fetch_assoc();
      if ($tender < $total_payment && $current_payment['mode_of_payment'] !== 'pending') {
          $_SESSION['error_message'] = "Tendered amount must be equal to or greater than the payment amount";
          header("Location: billing.php");
          exit();
      } else {
          // Update payment record (now includes total_payment and payment_change)
          $conn->query("UPDATE payment SET monthly_bill=$mbill, num_of_months=$nmonths, total_payment=$total_payment, tender=$tender, payment_change=$payment_change WHERE payment_id=$pid");
          // Log update in receipts table as a note
          $desc = $ptype === 'Other' ? $other_details : $ptype;
          $conn->query("INSERT INTO receipts (payment_id, receipt_no, remarks, description, created_at) VALUES ($pid, '', '$reason', 'UPDATE: $desc', NOW())");
          $_SESSION['success_message'] = "Payment record updated.";
          header("Location: billing.php");
          exit();
      }
  }

  // Delete Payment Handler
  if (isset($_POST['delete_payment_id'])) {
      $delete_id = intval($_POST['delete_payment_id']);
      // Optionally delete related receipts first if needed
      $conn->query("DELETE FROM receipts WHERE payment_id = $delete_id");
      $conn->query("DELETE FROM payment WHERE payment_id = $delete_id");
      $_SESSION['success_message'] = "Payment record deleted.";
      header("Location: billing.php");
      exit();
  }
  ?>
  <link rel="stylesheet" href="billing.css" />
  <style>
    body {
      max-width: 100vw;
      overflow-x: hidden;
    }
    .main-content, .content-section {
      max-width: 1600px;
      margin: 0 auto;
      width: 100%;
      margin-left: 260px; /* Add space for sidebar */
      transition: margin-left 0.3s;
    }
    .header {
      width: 100%;
      box-sizing: border-box;
    }
    .header-actions {
      flex: 1 1 350px;
      justify-content: flex-end;
    }
    @media (max-width: 1200px) {
      .main-content, .content-section {
        max-width: 100%;
      }
    }
    @media (max-width: 900px) {
      .header, .header-actions {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
      }
      .main-content, .content-section {
        padding: 0 10px;
        margin-left: 0; /* Remove sidebar space on mobile */
      }
    }

    /* Payment Modal Styles */
    .payment-modal {
      position: fixed;
      top: 0; left: 0; right: 0; bottom: 0;
      z-index: 1000;
      display: none;
      align-items: center;
      justify-content: center;
      background: rgba(30, 24, 60, 0.85);
    }
    .payment-modal .modal-container {
      max-width: 500px;
      width: 150vw;
      min-width: 0;
      background: #232347;
      border-radius: 14px;
      box-shadow: 0 8px 32px 0 rgba(80,60,180,0.18);
      display: flex;
      flex-direction: column;
      max-height: 90vh;
      height: auto;
      overflow: visible;
    }
    /* Make modal body scrollable if content is too tall */
    .payment-modal .modal-body, .payment-modal form {
      flex: 1 1 auto;
      min-height: 0;
      max-height: 65vh;
      overflow-y: auto;
      padding: 0 32px 0 32px;
    }
    /* Ensure form-actions stays sticky at the bottom */
    .payment-modal .form-actions {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
      padding: 16px;
      border-top: 1px solid #3d3d6b;
      position: sticky;
      bottom: 0;
      background: #232347;
      z-index: 2;
    }
    .payment-modal .modal-header {
      background: linear-gradient(90deg, #8367C7 0%, #b7aaff 100%);
      padding: 16px 20px 10px 20px; /* Reduced padding */
      border-radius: 18px 18px 0 0;
      display: flex;
      align-items: center;
      justify-content: space-between;
      box-shadow: 0 2px 12px 0 rgba(131,103,199,0.08);
      position: sticky;
      top: 0;
      z-index: 2;
    }
    .payment-modal h2 {
      margin: 0;
      font-size: 1.1em; /* Reduced font size */
      font-weight: 700;
      color: #fff;
      letter-spacing: 0.5px;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .payment-modal .close-btn {
      background: none;
      border: none;
      color: #fff;
      font-size: 1.5em; /* Reduced close button size */
      cursor: pointer;
      transition: color 0.2s;
      margin-left: 10px;
    }
    .payment-modal .close-btn:hover {
      color: #232347;
    }
    .payment-modal .form-group {
      margin-bottom: 16px;
    }
    .payment-modal label {
      font-weight: 500;
      margin-bottom: 8px;
      display: block;
      color: #e0d7fa;
    }
    .payment-modal input,
    .payment-modal select,
    .payment-modal textarea {
      width: 100%;
      padding: 10px;
      border: 1px solid #b7aaff;
      border-radius: 8px;
      font-size: 14px;
      background: #232347;
      color: #f5f5f5;
    }
    .payment-modal .form-actions {
      display: flex;
      justify-content: flex-end;
      gap: 10px;
      padding: 16px;
      border-top: 1px solid #3d3d6b;
    }
    .payment-modal .btn {
      flex: 1;
      padding: 12px;
      font-size: 16px;
      border-radius: 8px;
      cursor: pointer;
    }
    .payment-modal .btn-primary {
      background: linear-gradient(90deg, #8367C7 0%, #b7aaff 100%);
      color: #fff;
      border: none;
    }
    .payment-modal .btn-outline {
      background: transparent;
      color: #b7aaff;
      border: 1.5px solid #b7aaff;
    }
    .payment-modal .btn-primary:hover {
      background: linear-gradient(90deg, #b7aaff 0%, #8367C7 100%);
      color: #232347;
    }
    .payment-modal .btn-outline:hover {
      background: #b7aaff22;
      color: #fff;
    }
    .payment-modal .error-message {
      color: #ff6b6b;
      font-size: 12px;
      margin-top: 4px;
    }
    .payment-modal .success-message {
      color: #4caf50;
      font-size: 14px;
      margin-top: 8px;
    }

    /* Landscape Form Styles */
    .landscape-form {
      display: flex;
      gap: 24px;
      flex-wrap: wrap;
    }
    .form-fields {
      flex: 2 1 340px;
      min-width: 260px;
    }
    .form-summary {
      flex: 1 1 220px;
      min-width: 200px;
      max-width: 260px;
      align-self: flex-start;
    }
    @media (max-width: 600px) {
      .landscape-form {
        flex-direction: column;
        gap: 16px;
      }
      .form-fields,
      .form-summary {
        flex: 1 1 100%;
        max-width: 100%;
      }
    }

    /* Add this CSS to the <style> section */
.payment-darkbox {
  background: #26254a !important;
  color: #fff !important;
  border: 1.5px solid #b7aaff !important;
  border-radius: 12px !important;
  font-size: 1.08em;
  font-weight: 400;
  box-shadow: none;
  outline: none;
  transition: border 0.2s;
}
.payment-darkbox:focus {
  border: 2px solid #8367C7 !important;
  background: #2e2c5a !important;
}

/* Custom dropdown styles */
.dropdown-list {
  display: none;
  position: absolute;
  z-index: 10;
  background: #232347;
  border: 1px solid #b7aaff;
  border-radius: 0 0 8px 8px;
  width: 100%;
  max-height: 180px;
  overflow-y: auto;
}
.dropdown-list div {
  padding: 8px 12px;
  cursor: pointer;
}
.dropdown-list div:hover {
  background: #2e2c5a;
}

.btn-receipt {
  background: linear-gradient(90deg, #8367C7 0%, #b7aaff 100%) !important;
  color: #fff !important;
  border: none !important;
  border-radius: 8px !important;
  padding: 6px 18px !important;
  font-size: 15px !important;
  line-height: 1.1 !important;
  display: inline-flex !important;
  align-items: center !important;
  gap: 8px !important;
  min-width: 0 !important;
  box-shadow: 0 2px 8px 0 rgba(131,103,199,0.08);
  transition: background 0.2s;
  font-weight: 600;
}
.btn-receipt:hover {
  background: linear-gradient(90deg, #b7aaff 0%, #8367C7 100%) !important;
  color: #232347 !important;
}

/* Table and cell alignment */
table {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
}
th, td {
  text-align: center !important;
  vertical-align: middle;
  padding: 10px 12px;
}

/* Remove flex and centering from receipt cell */
td:last-child {
  display: table-cell !important;
  text-align: left !important;
  vertical-align: middle;
  gap: 0 !important;
}

/* Make .btn-receipt and .btn-receipt:focus, .btn-receipt:active {
  background: none !important;
  color: #b7aaff !important;
  border: none !important;
  border-radius: 0 !important;
  padding: 0 !important;
  min-width: 0 !important;
  box-shadow: none !important;
  font-size: 1.3em !important;
  display: inline-flex !important;
  align-items: center !important;
  justify-content: flex-start !important;
  transition: color 0.2s;
}
.btn-receipt:hover {
  color: #8367C7 !important;
  background: none !important;
}
.btn-reason, .btn-reason:focus, .btn-reason:active {
  background: none !important;
  color: #8367C7 !important;
  border: none !important;
  border-radius: 0 !important;
  padding: 0 !important;
  min-width: 0 !important;
  box-shadow: none !important;
  font-size: 1.1em !important;
  display: inline-flex !important;
  align-items: center !important;
  justify-content: flex-start !important;
  margin-left: 8px !important;
  transition: color 0.2s;
}
.btn-reason:hover {
  color: #b7aaff !important;
}

/* Remove any flex/centering from table action/receipt columns */
td[style*='display:flex'], td[style*='display: flex'] {
  display: table-cell !important;
  text-align: left !important;
  vertical-align: middle;
  gap: 0 !important;
}

/* Custom Scrollbar Styling for .content-section */
.content-section::-webkit-scrollbar {
  height: 6px;
  background: #232347;
  border-radius: 5px;
}
.content-section::-webkit-scrollbar-thumb {
  background: #8367C7;
  border-radius: 8px;
}
.content-section::-webkit-scrollbar-thumb:hover {
  background: #b7aaff;
}
/* For Firefox */
.content-section {
  scrollbar-color: #8367C7 #232347;
  scrollbar-width: thin;
}
  </style>
</head>

          <div class="header">
            <div>
              <h1>Billing & Payments</h1>
              <p>Manage and track tenant payments</p>
            </div>
            <div class="header-actions" style="display: flex; align-items: center; gap: 18px;">
              <form method="get" class="search-bar-header" style="display: flex; align-items: center; gap: 0; margin-right: 10px;">
                <div class="status-filter" style="margin-left: 8px;">
                  <select name="status" onchange="this.form.submit()">
                    <option value="" <?php if(empty($_GET['status'])) echo 'selected'; ?>>All Statuses</option>
                    <option value="Paid" <?php if(isset($_GET['status']) && $_GET['status']=='Paid') echo 'selected'; ?>>Paid</option>
                    <option value="Overdue" <?php if(isset($_GET['status']) && $_GET['status']=='Overdue') echo 'selected'; ?>>Overdue</option>
                  </select>
                </div>
                <div class="status-filter" style="margin-left: 8px;">
                  <select name="year" onchange="this.form.submit()">
                    <option value="">All Years</option>
                    <?php
                      // Dynamically get the oldest and latest year from the payment table
                      $yearRangeResult = $conn->query("SELECT MIN(YEAR(payment_date)) AS min_year, MAX(YEAR(payment_date)) AS max_year FROM payment");
                      $currentYear = date('Y');
                      $yearStart = $currentYear;
                      $yearEnd = $currentYear;
                      if ($yearRangeResult && $yearRangeRow = $yearRangeResult->fetch_assoc()) {
                        if (!empty($yearRangeRow['min_year'])) {
                          $yearStart = intval($yearRangeRow['min_year']);
                        }
                        if (!empty($yearRangeRow['max_year'])) {
                          $yearEnd = intval($yearRangeRow['max_year']);
                        }
                      }
                      $selectedYear = isset($_GET['year']) ? intval($_GET['year']) : '';
                      for ($y = $yearStart; $y <= $yearEnd; $y++) {
                        $sel = ($selectedYear == $y) ? 'selected' : '';
                        echo "<option value='$y' $sel>$y</option>";
                      }
                    ?>
                  </select>
                </div>
                <div class="status-filter" style="margin-left: 8px;">
                  <select name="month" onchange="this.form.submit()">
                    <option value="">All Months</option>
                    <?php
                      $selectedMonth = isset($_GET['month']) ? intval($_GET['month']) : '';
                      for ($m = 1; $m <= 12; $m++) {
                        $monthName = date('F', mktime(0, 0, 0, $m, 10));
                        $sel = ($selectedMonth == $m) ? 'selected' : '';
                        echo "<option value='$m' $sel>$monthName</option>";
                      }
                    ?>
                  </select>
                </div>
              </form>
              <button class="btn btn-primary" id="accept-payment-btn">
                <i class="fas fa-cash-register"></i> Add Payment
              </button>
            </div>
          </div>
          
          
          <div class="content-section" style="overflow-x:auto;">
            <!-- Success/Error Messages (handled by JS popup instead) -->

            <!-- Payments Content -->
            <div id="payments-content">
              <div class="stats-grid">
                <?php
                  $currentMonth = date('Y-m');
                  $sqlMonth = "SELECT SUM(total_payment) as revenue FROM payment WHERE DATE_FORMAT(payment_date, '%Y-%m') = '$currentMonth'";
                  $resMonth = $conn->query($sqlMonth);
                  $rowMonth = $resMonth ? $resMonth->fetch_assoc() : [];
                  $thisMonth = $rowMonth['revenue'] ?? 0;

                  $sqlOverdue = "SELECT SUM(total_payment) as overdue, COUNT(DISTINCT tenant_id) as tenants FROM payment WHERE tender < total_payment AND payment_date < NOW()";
                  $resOverdue = $conn->query($sqlOverdue);
                  $rowOverdue = $resOverdue ? $resOverdue->fetch_assoc() : [];
                  $overdue = $rowOverdue['overdue'] ?? 0;
                  $overdueTenants = $rowOverdue['tenants'] ?? 0;

                  $currentYear = date('Y');

                  $currentYear = date('Y');
                  $sqlYear = "SELECT SUM(total_payment) as yearly FROM payment WHERE YEAR(payment_date) = '$currentYear'";
                  $resYear = $conn->query($sqlYear);
                  $rowYear = $resYear ? $resYear->fetch_assoc() : [];
                  $yearly = $rowYear['yearly'] ?? 0;
                ?>
                <div class="stat-card">
                  <h3>This Month</h3>
                  <div class="amount">₱<?php echo number_format($thisMonth, 2); ?></div>
                  <div class="change">&nbsp;</div>
                </div>
                <div class="stat-card">
                  <h3>Overdue</h3>
                  <div class="amount">₱<?php echo number_format($overdue, 2); ?></div>
                  <div class="change"><?php echo $overdueTenants; ?> tenants with overdue payments</div>
                </div>
                <div class="stat-card">
                  <h3>Yearly Total</h3>
                  <div class="amount">₱<?php echo number_format($yearly, 2); ?></div>
                  <div class="change">&nbsp;</div>
                </div>
              </div>
            
            <table>
              <thead>
                <tr>
                  <th>Tenant</th>
                  <th>Date <span class="sort-indicator">↓</span></th>
                  <th>Amount</th>
                  <th>Method</th>
                  <th>Type</th>
                  <th>Status</th>
                  <th>Action</th>
                  <th>Receipt</th>
                  <!-- Removed Update Reason column -->
                </tr>
              </thead>
              <tbody>
                <?php
                  $where = [];
                  if (!empty($_GET['status'])) {
                    if ($_GET['status'] == 'Paid') {
                      $where[] = "p.tender >= p.total_payment";
                    } elseif ($_GET['status'] == 'Overdue') {
                      $where[] = "p.tender < p.total_payment AND p.payment_date < NOW()";
                    } elseif ($_GET['status'] == 'Pending') {
                      $where[] = "p.tender < p.total_payment AND p.payment_date >= NOW()";
                    }
                  }
                  // Year filter
                  if (!empty($_GET['year'])) {
                    $year = intval($_GET['year']);
                    $where[] = "YEAR(p.payment_date) = $year";
                  }
                  // Month filter
                  if (!empty($_GET['month'])) {
                    $month = intval($_GET['month']);
                    $where[] = "MONTH(p.payment_date) = $month";
                  }
                  if (!empty($_GET['search'])) {
                    $search = $conn->real_escape_string($_GET['search']);
                    $where[] = "(t.first_name LIKE '%$search%' OR t.last_name LIKE '%$search%' OR p.payment_id LIKE '%$search%' OR r.receipt_no LIKE '%$search%')";
                  }
                  $whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';
                  
                  $sql = "SELECT p.*, t.first_name, t.last_name, r.description AS payment_type, r.receipt_no,
        (
          SELECT remarks FROM receipts 
          WHERE payment_id = p.payment_id AND receipt_no = '' 
          ORDER BY created_at DESC LIMIT 1
        ) AS last_update_reason
      FROM payment p
      JOIN tenants t ON p.tenant_id = t.tenant_id
      LEFT JOIN receipts r ON r.payment_id = p.payment_id AND r.created_at = (
        SELECT MAX(created_at) FROM receipts WHERE payment_id = p.payment_id AND receipt_no != ''
      )
      $whereSQL
      ORDER BY p.payment_date DESC";
                  
                  $result = $conn->query($sql);
                  
                  if ($result && $result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()) {
                      $tenant = htmlspecialchars($row['first_name'] . " " . $row['last_name']);
                      $date = date('M d, Y', strtotime($row['payment_date']));
                      
                      // Calculate total amount paid (rent + appliances)
$appliance_total = 0;
$appliance_query = $conn->prepare("SELECT a.amount FROM tenant_appliances ta JOIN appliances a ON ta.appliance_id = a.appliance_id WHERE ta.tenant_id = ? AND ta.status = 'Active'");
if ($appliance_query) {
    $appliance_query->bind_param("i", $row['tenant_id']);
    if ($appliance_query->execute()) {
        $appliance_result = $appliance_query->get_result();
        while ($app = $appliance_result->fetch_assoc()) {
            if ($row['payment_type'] !== 'Other') {
                $appliance_total += ((float)$app['amount']) * (int)$row['num_of_months'];
            }
        }
    }
    $appliance_query->close();
}
// Detect if this is the first payment for the tenant
$first_payment = false;
$first_payment_query = $conn->prepare("SELECT payment_id FROM payment WHERE tenant_id = ? ORDER BY payment_date ASC, payment_id ASC LIMIT 1");
if ($first_payment_query) {
    $first_payment_query->bind_param("i", $row['tenant_id']);
    if ($first_payment_query->execute()) {
        $fp_result = $first_payment_query->get_result();
        if ($fp = $fp_result->fetch_assoc()) {
            if ($fp['payment_id'] == $row['payment_id']) {
                $first_payment = true;
            }
        }
    }
    $first_payment_query->close();
}
if ($row['payment_type'] === 'Other') {
    $total_paid = $row['total_payment'];
    $change = $row['tender'] - $row['total_payment'];
} else if ($first_payment) {
    $total_paid = $row['total_payment'];
    $change = $row['tender'] - $row['total_payment'];
} else {
    $total_paid = $row['total_payment'] + $appliance_total;
    $change = $row['tender'] - ($row['total_payment'] + $appliance_total);
}
$amount = "₱" . number_format($total_paid, 2);
$change_display = "₱" . number_format(max($change, 0), 2);
                      $method = ucfirst($row['mode_of_payment']);
                      $type = !empty($row['payment_type']) ? htmlspecialchars($row['payment_type']) : 'Boarding Fee';
                      $receipt = $row['receipt_no'] ?? '';
                      $updateReason = htmlspecialchars($row['last_update_reason'] ?? '');
                      

                      if ($row['tender'] >= $row['total_payment']) {
                        $status = '<span class="status paid">Paid</span>';
                      } elseif (strtotime($row['payment_date']) < time()) {
                        $status = '<span class="status overdue">Overdue</span>';
                      } else {
                        $status = '<span class="status">Pending</span>';
                      }
                      

                      $actionBtns = '';
                      if (!empty($row['payment_id'])) {
                        $js_payment_type = addslashes($row['payment_type'] ?? '');
                        $js_other_details = isset($row['other_details']) ? addslashes($row['other_details']) : '';
                        $actionBtns = "
                          <div style='display: flex; gap: 5px; justify-content: center;'>
                            <form method='post' action='' style='margin:0;' onsubmit=\"return confirm('Are you sure you want to update this payment?');\">
                              <button type='button' class='btn btn-outline' style='padding:2px 8px;font-size:12px;'
                                onclick=\"openUpdatePayment('{$row['payment_id']}', '{$row['monthly_bill']}', '{$row['num_of_months']}', '{$row['tender']}', '{$js_payment_type}', '{$js_other_details}')\">
                                <i class='fas fa-edit'></i> Edit
                              </button>
                            </form>
                            <form method='post' action='' style='margin:0;' onsubmit=\"return confirm('Are you sure you want to delete this payment?');\">
                              <input type='hidden' name='delete_payment_id' value='{$row['payment_id']}'>
                              <button type='submit' class='btn btn-outline' style='padding:2px 8px;font-size:12px;color:#F44336;border-color:#F44336;'>
                                <i class='fas fa-trash'></i> Delete
                              </button>
                            </form>
                          </div>
                        ";
                      }
                      $receiptBtn = '';
                      if (!empty($row['receipt_no'])) {
                        $receiptBtn = "<a href='print_receipt_bill.php?receipt_no={$row['receipt_no']}' target='_blank' class='btn btn-receipt' title='Print Receipt'><i class='fas fa-print'></i></a>";
                      } else {
                        $receiptBtn = "<a href='print_receipt_bill.php?tenant_id={$row['tenant_id']}&payment_id={$row['payment_id']}' target='_blank' class='btn btn-receipt' title='Print Receipt'><i class='fas fa-print'></i></a>";
                      }
                      // Add info icon for update reason (if exists)
                      $infoBtn = '';
                      if (!empty($row['last_update_reason'])) {
                        $infoBtn = "<button type='button' class='btn btn-outline btn-reason' title='View Reason for Update' style='padding:2px 8px;font-size:12px;border-color:#8367C7;color:#8367C7;min-width:28px;width:28px;margin-left:6px;position:relative;top:1px;' onclick=\"showUpdateReasonModal('" . htmlspecialchars(addslashes($row['last_update_reason'])) . "')\"><i class='fas fa-info-circle'></i></button>";
                      }
                      echo "<tr>
                              <td>$tenant</td>
                              <td>$date</td>
                              <td>$amount</td>
                              <td>$method</td>
                              <td>$type</td>
                              <td>$status</td>
                              <td>$actionBtns</td>
                              <td style='text-align:center;display:flex;align-items:center;justify-content:center;gap:0;'>$receiptBtn$infoBtn</td>
                            </tr>";
                    }
                  } else {
                    $msg = 'No payment records found.';
                    if (!empty($_GET['status'])) {
                      $msg = "No {$_GET['status']} payments found.";
                    }
                    echo '<tr><td colspan="7" style="text-align:center;">' . $msg . '</td></tr>';
                  }
                ?>
              </tbody>
            </table>

            <!-- Update Reason Modal -->
<div id="update-reason-modal" style="display:none;position:fixed;top:0;left:0;width:100vw;height:100vh;background:rgba(30,24,60,0.7);z-index:2000;align-items:center;justify-content:center;">
  <div style="background:#232347;padding:32px 24px 24px 24px;border-radius:14px;max-width:400px;width:90vw;box-shadow:0 8px 32px 0 rgba(80,60,180,0.18);color:#fff;position:relative;">
    <button onclick="document.getElementById('update-reason-modal').style.display='none'" style="position:absolute;top:10px;right:16px;background:none;border:none;color:#fff;font-size:1.5em;cursor:pointer;">&times;</button>
    <h3 style='margin-top:0;margin-bottom:12px;font-size:1.1em;color:#8367C7;'><i class='fas fa-info-circle'></i> Reason for Update</h3>
    <div id="update-reason-content" style="white-space:pre-line;word-break:break-word;font-size:1.05em;color:#e0d7fa;"></div>
  </div>
</div>
<script>
function showUpdateReasonModal(reason) {
  document.getElementById('update-reason-content').textContent = reason;
  document.getElementById('update-reason-modal').style.display = 'flex';
}
</script>
          </div>
        </div>
      </div>

      <!-- Add Payment Modal -->
<div id="accept-payment-modal" class="payment-modal">
  <div class="modal-container">
    <div class="modal-header">
      <h2><i class="fas fa-cash-register"></i> Process Payment</h2>
      <button class="close-btn" onclick="closeModal('accept-payment-modal')">&times;</button>
    </div>
    <form method="post" action="" id="payment-form" onsubmit="return validatePaymentForm()">
      <div class="form-grid" style="margin-bottom: 0;">
        <!-- Tenant Selection -->
        <div class="form-group">
          <label for="tenant_id"><i class="fas fa-user"></i> Tenant</label>
          <div style="max-width: 320px; position: relative;">
            <input type="text" id="tenant-search" placeholder="Type to search tenant..." class="form-control" style="position: absolute; top: 2px; left: 2px; width: calc(100% - 4px); z-index: 3; background: #232347; color: #fff; border: none; outline: none; height: 36px; padding-left: 10px; pointer-events: auto;" onfocus="this.style.background='#2e2c5a'" onblur="this.style.background='#232347'" autocomplete="off">
            <select name="tenant_id" id="tenant_id" required class="form-control" style="width: 100%; display: none;">
              <option value="" disabled selected>Select tenant</option>
              <?php
                $tenants = $conn->query("SELECT tenant_id, first_name, last_name FROM tenants ORDER BY last_name, first_name");
                $tenantCount = 0;
                while ($t = $tenants->fetch_assoc()) {
                  $tenantCount++;
                  echo '<option value="'.$t['tenant_id'].'">'.htmlspecialchars($t['first_name'].' '.$t['last_name']).'</option>';
                }
                if ($tenantCount === 0) {
                  echo '<option value="" disabled>No records found</option>';
                }
              ?>
            </select>
            <div id="tenant-dropdown-list" class="dropdown-list" style="display:none; position:absolute; top:40px; left:0; width:100%; background:#232347; border:1px solid #b7aaff; border-radius:0 0 8px 8px; z-index:10; max-height:180px; overflow-y:auto;"></div>
          </div>
          <div id="tenant-no-records" style="display:none;color:#F44336;text-align:center;font-size:15px;margin-top:6px;">No records found</div>
        </div>
        <!-- Appliance -->
        <div class="form-group">
          <label><i class="fas fa-plug"></i> Appliance</label>
          <div id="appliance-info" style="font-weight:600; color:#b7aaff; min-height:24px;">No appliance selected</div>
          <input type="hidden" name="tenant_app_id" id="tenant_app_id" required>
        </div>
        <!-- Payment Type and Months (side by side, but months hidden for Monthly Rent) -->
        <div style="display: flex; gap: 12px;">
          <div class="form-group" style="flex: 2; margin-bottom: 0;">
            <label for="payment_type"><i class="fas fa-list"></i> Payment Type</label>
            <select name="payment_type" id="payment_type" required class="form-control" onchange="togglePaymentFields()">
              <option value="" disabled selected>Select type</option>
              <option value="Monthly">Monthly Rent</option>
              <option value="Advance">Advance Payment</option>
              <option value="Other">Other Payment</option>
            </select>
          </div>
        </div>
        <!-- Months (Conditional, shown first for Advance Payment) -->
        <div class="form-group" id="months-group" style="display: none;">
          <label for="num_months"><i class="fas fa-calendar-alt"></i> Months</label>
          <input type="number" min="1" name="num_months" id="num_months" value="1" class="form-control" oninput="calculateTotal()">
        </div>
        <!-- Other Details (Conditional) -->
        <div class="form-group" id="other-details" style="display:none;">
          <label for="other_details"><i class="fas fa-info-circle"></i> Payment Details</label>
          <input type="text" name="other_details" id="other_details" placeholder="Enter description" class="form-control">
        </div>
        <!-- Monthly Bill / Amount -->
        <div class="form-group" id="amount-group">
          <label for="amount" id="amount-label"><i class="fas fa-coins"></i> Monthly Bill</label>
          <input type="number" step="0.01" min="0" name="amount" id="amount" required class="form-control" oninput="calculateTotal();">
        </div>
        <!-- Payment Method -->
        <div class="form-group">
          <label for="mode_of_payment"><i class="fas fa-wallet"></i> Payment Method</label>
          <select name="mode_of_payment" id="mode_of_payment" required class="form-control">
            <option value="cash" selected>Cash</option>
          </select>
        </div>
        <!-- Amount Received -->
        <div class="form-group">
          <label for="tender"><i class="fas fa-money-bill-wave"></i> Amount Received</label>
          <input type="number" step="0.01" min="0" name="tender" id="tender" required class="form-control payment-darkbox" placeholder="Amount Received" oninput="calculateTotal();">
          <div class="error-message" id="tender-error" style="margin-top:6px;">Amount received must cover total payment. </div>
        </div>
      </div>
      <!-- Payment Summary -->
      <div class="payment-summary" style="margin-top:0;">
        <div class="summary-item">
          <span style="display:inline-block; min-width:70px;">Monthly Bill:</span>
          <span id="summary-amount">₱0.00</span>
        </div>
        <div class="summary-item" id="summary-months-row">
          <span style="display:inline-block; min-width:70px;">Months:</span>
          <span id="summary-months">1</span>
        </div>
        <div class="summary-total">
          <span style="display:inline-block; min-width:70px;">Total Due:</span>
          <span id="summary-total">₱0.00</span>
        </div>
        <div class="summary-total">
          <span style="display:inline-block; min-width:70px;">Change:</span>
          <span id="summary-change">₱0.00</span>
        </div>
      </div>
      <!-- Form Actions -->
      <div class="form-actions">
        <button type="button" class="btn btn-outline" onclick="closeModal('accept-payment-modal')">
          <i class="fas fa-times"></i> Cancel
        </button>
        <button type="submit" class="btn btn-primary" name="accept_payment">
          <i class="fas fa-check-circle"></i> Process Payment
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Update Payment Modal -->
<div id="update-payment-modal" class="payment-modal">
  <div class="modal-container">
    <div class="modal-header">
      <h2><i class="fas fa-edit"></i> Update Payment</h2>
      <button class="close-btn" onclick="closeModal('update-payment-modal')">&times;</button>
    </div>
    <form method="post" action="" id="update-payment-form" onsubmit="return validateUpdateForm()">
      <input type="hidden" name="update_payment_id" id="update_payment_id">
      <input type="hidden" name="update_payment_type" id="update_payment_type">
      <input type="hidden" name="update_other_details" id="update_other_details">
      <div class="form-grid" style="margin-bottom: 0; grid-template-columns: 1fr !important; gap: 10px !important;">
        <!-- Amount -->
        <div class="form-group">
          <label id="update-bill-label"><i class="fas fa-coins"></i> Monthly Bill</label>
          <input type="number" step="0.01" min="0" name="update_monthly_bill" id="update_monthly_bill" required oninput="calculateUpdateTotal()">
        </div>
        
        <!-- Months (Conditional) -->
        <div class="form-group" id="update-months-group">
          <label><i class="fas fa-calendar-alt"></i> Months</label>
          <input type="number" min="1" name="update_num_months" id="update_num_months" required oninput="calculateUpdateTotal()">
        </div>
      </div>
      
      <!-- Payment Summary -->
      <div class="payment-summary" style="margin-top:0;">
  <div class="summary-item">
    <span style="display:inline-block; min-width:70px;">Monthly Bill:</span>
    <span id="update-summary-amount">₱0.00</span>
  </div>
  <div class="summary-item" id="update-summary-months-row">
    <span style="display:inline-block; min-width:70px;">Months:</span>
    <span id="update-summary-months">1</span>
  </div>
  <div class="summary-total">
    <span style="display:inline-block; min-width:70px;">Total Due:</span>
    <span id="update-summary-total">₱0.00</span>
  </div>
</div>
      
      <!-- Amount Received -->
      <div class="form-group" style="margin-top: 18px;">
        <label for="update_tender"><i class="fas fa-money-bill-wave"></i> Amount Received</label>
        <input type="number" step="0.01" min="0" name="update_tender" id="update_tender" required oninput="validateUpdateTender()">
        <div class="error-message" id="update-tender-error">Amount received must cover total payment</div>
      </div>
      
      <!-- Update Reason -->
      <div class="form-group">
        <label for="update_reason"><i class="fas fa-comment-dots"></i> Reason for Update</label>
        <textarea name="update_reason" id="update_reason" required placeholder="Explain the changes"></textarea>
      </div>
      
      <!-- Form Actions -->
      <div class="form-actions">
        <button type="button" class="btn btn-outline" onclick="closeModal('update-payment-modal')">
          <i class="fas fa-times"></i> Cancel
        </button>
        <button type="submit" class="btn btn-primary" name="update_payment">
          <i class="fas fa-save"></i> Save Changes
        </button>
      </div>
    </form>
  </div>
</div>

      <!-- Toast Notification Popup -->
<div id="toast-popup" style="display:none;position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);z-index:9999;min-width:220px;max-width:80vw;padding:16px 32px;background:#fff;color:#232347;border-radius:12px;box-shadow:0 4px 24px rgba(80,60,180,0.18);font-size:1.05em;font-weight:500;transition:opacity 0.3s;opacity:0;text-align:center;line-height:1.5;letter-spacing:0.01em;">
  <span id="toast-message"></span>
  <button onclick="hideToast()" style="background:none;border:none;color:#8367C7;font-size:1.3em;position:absolute;top:8px;right:16px;cursor:pointer;">&times;</button>
</div>
<script>
function showToast(message, type = 'success') {
  const toast = document.getElementById('toast-popup');
  const msg = document.getElementById('toast-message');
  toast.style.background = type === 'error' ? '#fff6f6' : '#f8f7ff';
  toast.style.color = type === 'error' ? '#c62828' : '#232347';
  toast.style.border = type === 'error' ? '2px solid #c62828' : '2px solid #8367C7';
  msg.textContent = message;
  toast.style.display = 'block';
  setTimeout(() => { toast.style.opacity = 1; }, 10);
  setTimeout(hideToast, 3500);
}
function hideToast() {
  const toast = document.getElementById('toast-popup');
  toast.style.opacity = 0;
  setTimeout(() => { toast.style.display = 'none'; }, 300);
}
document.addEventListener('DOMContentLoaded', function() {
  <?php if (isset($_SESSION['success_message'])): ?>
    showToast(<?php echo json_encode($_SESSION['success_message']); ?>, 'success');
    <?php unset($_SESSION['success_message']); ?>
  <?php endif; ?>
  <?php if (isset($_SESSION['error_message'])): ?>
    showToast(<?php echo json_encode($_SESSION['error_message']); ?>, 'error');
    <?php unset($_SESSION['error_message']); ?>
  <?php endif; ?>
  <?php if (isset($_GET['show_receipt']) && isset($_SESSION['last_receipt_url'])): ?>
    window.open(<?php echo json_encode($_SESSION['last_receipt_url']); ?>, '_blank');
  <?php unset($_SESSION['last_receipt_url']); endif; ?>
});
</script>

      <script>
        // Tab switching functionality
        document.querySelectorAll('.nav-tabs a').forEach(tab => {
          tab.addEventListener('click', function(e) {
            e.preventDefault();
            document.querySelectorAll('.nav-tabs a').forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            document.getElementById('payments-content').style.display = 'block';
          });
        });

        // Button interactions
        document.querySelectorAll('.btn').forEach(btn => {
          btn.addEventListener('mouseenter', () => btn.style.transform = 'translateY(-1px)');
          btn.addEventListener('mouseleave', () => btn.style.transform = '');
          btn.addEventListener('mousedown', () => btn.style.transform = 'translateY(1px)');
          btn.addEventListener('mouseup', () => btn.style.transform = 'translateY(-1px)');
        });

        // Table sorting functionality 
        document.querySelectorAll('th').forEach(header => {
          header.addEventListener('click', () => {
            const indicator = header.querySelector('.sort-indicator');
            if (indicator) {
              indicator.textContent = indicator.textContent === '↓' ? '↑' : '↓';
            }
          });
        });

        // Modal functions
        function closeModal(modalId) {
          const modal = document.getElementById(modalId);
          modal.style.display = 'none';
          document.body.style.overflow = 'auto'; // Re-enable scrolling
          // Reset form fields if it's the payment modal
          if (modalId === 'accept-payment-modal') {
            const form = document.getElementById('payment-form');
            if (form) {
              form.reset();
              // Reset custom fields and summary
              document.getElementById('summary-amount').textContent = '₱0.00';
              document.getElementById('summary-months').textContent = '1';
              document.getElementById('summary-total').textContent = '₱0.00';
              document.getElementById('tender-error').classList.remove('active');
              document.getElementById('tender-error').style.display = 'none';
              // Hide months row if needed
              const summaryMonthsRow = document.getElementById('summary-months-row');
              if (summaryMonthsRow) summaryMonthsRow.style.display = 'flex';
              // Hide payment summary if needed
              const paymentSummary = document.querySelector('.payment-summary');
              if (paymentSummary) paymentSummary.style.display = 'block';
              // Hide other details field
              const otherDetails = document.getElementById('other-details');
              if (otherDetails) otherDetails.style.display = 'none';
              // Also clear tenant search input
              const tenantSearch = document.getElementById('tenant-search');
              if (tenantSearch) tenantSearch.value = '';
              // Reset tenant dropdown
              const tenantSelect = document.getElementById('tenant_id');
              if (tenantSelect) tenantSelect.value = '';
              // Reset payment type dropdown
              const paymentType = document.getElementById('payment_type');
              if (paymentType) paymentType.value = '';
              // Reset months to 1
              const numMonths = document.getElementById('num_months');
              if (numMonths) numMonths.value = '1';
              // Reset amount and tender
              const amount = document.getElementById('amount');
              if (amount) amount.value = '';
              const tender = document.getElementById('tender');
              if (tender) tender.value = '';
              // Hide error messages
              const errorMessages = form.querySelectorAll('.error-message');
              errorMessages.forEach(e => { e.classList.remove('active'); e.style.display = 'none'; });
              // Reset appliance info
              const applianceInfo = document.getElementById('appliance-info');
              if (applianceInfo) applianceInfo.textContent = 'No appliance selected';
              const tenantAppIdInput = document.getElementById('tenant_app_id');
              if (tenantAppIdInput) tenantAppIdInput.value = '';
            }
          }
        }
        
        // Accept Payment button
document.addEventListener('DOMContentLoaded', function() {
  const acceptPaymentBtn = document.getElementById('accept-payment-btn');
  if (acceptPaymentBtn) {
    acceptPaymentBtn.addEventListener('click', function(e) {
      e.preventDefault();
      document.getElementById('accept-payment-modal').style.display = 'flex';
      document.body.style.overflow = 'hidden'; // Prevent scrolling when modal is open
    });
  }
});

        // Toggle fields based on payment type
        function togglePaymentFields() {
          const paymentType = document.getElementById('payment_type').value;
          const otherDetails = document.getElementById('other-details');
          const monthsGroup = document.getElementById('months-group');
          const amountGroup = document.getElementById('amount-group');
          const amountLabel = document.getElementById('amount-label');
          const summaryMonthsRow = document.getElementById('summary-months-row');
          const paymentSummary = document.querySelector('.payment-summary');
          const applianceGroup = document.querySelector('.form-group label[for^="tenant_id"]').parentElement.nextElementSibling;
          const amountInput = document.getElementById('amount');

          if (paymentType === 'Other') {
            monthsGroup.style.display = 'none';
            amountGroup.style.display = 'block';
            amountLabel.innerHTML = '<i class="fas fa-coins"></i> Amount';
            amountInput.value = '';
            amountInput.readOnly = false;
            if (summaryMonthsRow) summaryMonthsRow.style.display = 'none';
            // Hide appliance section
            if (applianceGroup) applianceGroup.style.display = 'none';
          } else if (paymentType === 'Advance') {
            monthsGroup.style.display = 'block';
            amountGroup.style.display = 'block';
            amountLabel.innerHTML = '<i class="fas fa-coins"></i> Monthly Bill';
            amountInput.readOnly = true;
            if (summaryMonthsRow) summaryMonthsRow.style.display = 'flex';
            // Show appliance section
            if (applianceGroup) applianceGroup.style.display = '';
            // Fetch and set monthly rate from settings (same as Monthly)
            fetch('get_monthly_rate.php')
              .then(response => response.json())
              .then(data => {
                if (data.monthly_rate !== undefined && data.monthly_rate !== null) {
                  amountInput.value = parseFloat(data.monthly_rate);
                  calculateTotal();
                }
              });
          } else if (paymentType === 'Monthly') {
            monthsGroup.style.display = 'none';
            amountGroup.style.display = 'block';
            amountLabel.innerHTML = '<i class="fas fa-coins"></i> Monthly Bill';
            amountInput.readOnly = true;
            if (summaryMonthsRow) summaryMonthsRow.style.display = 'none';
            // Show appliance section
            if (applianceGroup) applianceGroup.style.display = '';
            // Fetch and set monthly rate from settings
            fetch('get_monthly_rate.php')
              .then(response => response.json())
              .then(data => {
                if (data.monthly_rate !== undefined && data.monthly_rate !== null) {
                  amountInput.value = parseFloat(data.monthly_rate);
                  calculateTotal();
                }
              });
          } else {
            monthsGroup.style.display = 'none';
            amountGroup.style.display = 'block';
            amountLabel.innerHTML = '<i class="fas fa-coins"></i> Monthly Bill';
            amountInput.readOnly = true;
            if (summaryMonthsRow) summaryMonthsRow.style.display = 'none';
            // Show appliance section
            if (applianceGroup) applianceGroup.style.display = '';
          }

          otherDetails.style.display = paymentType === 'Other' ? 'block' : 'none';

          if (paymentType) {
            paymentSummary.style.display = 'block';
            calculateTotal();
          } else {
            paymentSummary.style.display = 'none';
          }
        }
        
        function calculateTotal() {
          const paymentType = document.getElementById('payment_type').value;
          const amount = parseFloat(document.getElementById('amount').value) || 0;
          let months = parseInt(document.getElementById('num_months').value) || 1;
          const summaryAmount = document.getElementById('summary-amount');
          const summaryMonths = document.getElementById('summary-months');
          const summaryTotal = document.getElementById('summary-total');
          const summaryChange = document.getElementById('summary-change');
          const summaryMonthsRow = document.getElementById('summary-months-row');
          const tender = parseFloat(document.getElementById('tender').value) || 0;

          // Appliance calculation
          let applianceTotal = 0;
          if (window.selectedAppliances && Array.isArray(window.selectedAppliances)) {
            for (const app of window.selectedAppliances) {
              applianceTotal += (parseFloat(app.amount) || 0) * months;
            }
          }

          let total = 0;
          if (paymentType === 'Other') {
            total = amount;
            if (summaryAmount) summaryAmount.parentElement.style.display = 'none';
          } else {
            total = (amount * months) + applianceTotal;
            if (summaryAmount) summaryAmount.parentElement.style.display = '';
          }

          if (summaryAmount) summaryAmount.textContent = '₱' + amount.toFixed(2);
          if (summaryMonths) summaryMonths.textContent = months;
          if (summaryTotal) summaryTotal.textContent = '₱' + total.toFixed(2);
          if (summaryChange) summaryChange.textContent = '₱' + Math.max(tender - total, 0).toFixed(2);
          if (summaryMonthsRow) summaryMonthsRow.style.display = (paymentType === 'Advance') ? 'flex' : 'none';

          validateTender();
        }
          // Validate tender amount
        function validateTender() {
          const paymentType = document.getElementById('payment_type').value;
          const amount = parseFloat(document.getElementById('amount').value) || 0;
          let months = parseInt(document.getElementById('num_months').value) || 1;
          const tender = parseFloat(document.getElementById('tender').value) || 0;
          let total = 0;
          if (paymentType === 'Other') {
            total = amount;
          } else {
            total = amount * months;
          }
          const tenderError = document.getElementById('tender-error');
          if (tender < total) {
            tenderError.style.display = 'block';
          } else {
            tenderError.style.display = 'none';
          }
        }
        
        // Validate payment form
        function validatePaymentForm() {
          const paymentType = document.getElementById('payment_type').value;
          if (paymentType === 'Other') {
            const otherDetails = document.getElementById('other_details').value.trim();
            if (!otherDetails) {
              document.getElementById('other_details').focus();
              alert('Please provide details for Other payment type.');
              return false;
            }
          }
          return validateTender();
        }
        
        // Open update modal and fill fields
        window.openUpdatePayment = function(payment_id, monthly_bill, num_months, tender, payment_type, other_details = '') {
          document.getElementById('update_payment_id').value = payment_id;
          document.getElementById('update_monthly_bill').value = monthly_bill;
          document.getElementById('update_num_months').value = num_months;
          document.getElementById('update_tender').value = tender;
          document.getElementById('update_reason').value = '';
          document.getElementById('update_payment_type').value = payment_type;
          document.getElementById('update_other_details').value = other_details || '';
          var billLabel = document.getElementById('update-bill-label');
          var monthsGroup = document.getElementById('update-months-group');
          var monthsRow = document.querySelector('#update-payment-summary .summary-row:nth-child(2)');
          if (payment_type === 'Monthly') {
            billLabel.innerHTML = '<i class="fas fa-coins"></i> Monthly Bill';
            monthsGroup.style.display = 'block';
            if (monthsRow) monthsRow.style.display = 'flex';
          } else if (payment_type === 'Advance') {
            billLabel.innerHTML = '<i class="fas fa-coins"></i> Advance Payment';
            monthsGroup.style.display = 'block';
            if (monthsRow) monthsRow.style.display = 'flex';
          } else if (payment_type && payment_type.toLowerCase() !== 'monthly' && payment_type.toLowerCase() !== 'advance') {
            billLabel.innerHTML = '<i class="fas fa-coins"></i> Amount (' + payment_type + ')';
            monthsGroup.style.display = 'none';
            if (monthsRow) monthsRow.style.display = 'none';
          } else {
            billLabel.innerHTML = '<i class="fas fa-coins"></i> Amount';
            monthsGroup.style.display = 'none';
            if (monthsRow) monthsRow.style.display = 'none';
          }
          document.getElementById('update-payment-modal').style.display = 'flex';
          document.body.style.overflow = 'hidden';
          calculateUpdateTotal();
        }
        
        // Calculate total for update form
        function calculateUpdateTotal() {
          const paymentType = document.getElementById('update_payment_type').value;
          let amount = parseFloat(document.getElementById('update_monthly_bill').value) || 0;
          let months = parseInt(document.getElementById('update_num_months').value) || 1;
          let total = amount * months;
          if (paymentType === 'Other') {
            months = 1;
            total = amount;
          }
          // If user changes months, keep amount as per-month value, update total
          document.getElementById('update-summary-amount').textContent = '₱' + amount.toFixed(2);
          document.getElementById('update-summary-months').textContent = months;
          document.getElementById('update-summary-total').textContent = '₱' + total.toFixed(2);
          validateUpdateTender();
        }
        
        // When months changes, update total and keep amount as per-month value
        const updateMonthsInput = document.getElementById('update_num_months');
        if (updateMonthsInput) {
          updateMonthsInput.addEventListener('input', function() {
            calculateUpdateTotal();
          });
        }

        // When amount changes, update total
        const updateAmountInput = document.getElementById('update_monthly_bill');
        if (updateAmountInput) {
          updateAmountInput.addEventListener('input', function() {
            calculateUpdateTotal();
          });
        }
        
        // Validate tender amount in update form
        function validateUpdateTender() {
          const amount = parseFloat(document.getElementById('update_monthly_bill').value) || 0;
          const months = parseInt(document.getElementById('update_num_months').value) || 1;
          const total = amount * months;
          const tender = parseFloat(document.getElementById('update_tender').value) || 0;
          const errorElement = document.getElementById('update-tender-error');
          
          if (tender < total) {
            errorElement.style.display = 'block';
            return false;
          } else {
            errorElement.style.display = 'none';
            return true;
          }
        }
        
        // Validate update form
        function validateUpdateForm() {
          const paymentType = document.getElementById('update_payment_type').value;
          if (paymentType === 'Other') {
            const otherDetails = document.getElementById('update_other_details').value.trim();
            if (!otherDetails) {
              alert('Please provide details for Other payment type.');
              return false;
            }
          }
          return validateUpdateTender();
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
          if (event.target.className === 'payment-modal') {
            event.target.style.display = 'none';
            document.body.style.overflow = 'auto'; // Re-enable scrolling
          }
        }
        
        // Initialize payment summary when page loads
        document.addEventListener('DOMContentLoaded', function() {
          togglePaymentFields();
        });
        
        // Add this script after your other JS functions
function fetchTenantMonthlyBill(tenantId, callback) {
  if (!tenantId) return;
  var xhr = new XMLHttpRequest();
  xhr.open('GET', 'get_tenant_rent.php?tenant_id=' + encodeURIComponent(tenantId), true);
  xhr.onreadystatechange = function() {
    if (xhr.readyState === 4 && xhr.status === 200) {
      var rent = parseFloat(xhr.responseText);
      if (!isNaN(rent)) {
        callback(rent);
      }
    }
  };
  xhr.send();
}

function autoFillMonthlyBill() {
  var tenantId = document.getElementById('tenant_id').value;
  if (tenantId) {
    fetchTenantMonthlyBill(tenantId, function(rent) {
      document.getElementById('amount').value = rent;
      calculateTotal();
    });
  }
}

document.getElementById('tenant_id').addEventListener('change', function() {
  autoFillMonthlyBill();
});

// --- Tenant Search Filter for Dropdown ---
const tenantSearchInput = document.getElementById('tenant-search');
const tenantSelect = document.getElementById('tenant_id');
const tenantNoRecords = document.getElementById('tenant-no-records');
const tenantDropdownList = document.getElementById('tenant-dropdown-list');

if (tenantSearchInput && tenantSelect && tenantDropdownList) {
  // Build a JS array of tenants for fast search
  const tenantOptions = Array.from(tenantSelect.options)
    .filter(option => option.value)
    .map(option => ({ value: option.value, text: option.textContent }));

  tenantSearchInput.addEventListener('input', function() {
    const search = this.value.trim().toLowerCase();
    let matches = [];
    if (search.length > 0) {
      matches = tenantOptions.filter(opt => opt.text.toLowerCase().includes(search));
    }
    tenantDropdownList.innerHTML = '';
    if (matches.length > 0) {
      tenantDropdownList.style.display = 'block';
      matches.forEach(opt => {
        const item = document.createElement('div');
        item.textContent = opt.text;
        item.setAttribute('data-value', opt.value);
        item.style.padding = '8px 12px';
        item.style.cursor = 'pointer';
        // Use click instead of mousedown to avoid blocking other click events
        item.addEventListener('click', function(e) {
          tenantSelect.value = opt.value;
          tenantSearchInput.value = opt.text;
          tenantDropdownList.style.display = 'none';
          tenantNoRecords.style.display = 'none';
          tenantSelect.dispatchEvent(new Event('change'));
        });
        item.addEventListener('mouseover', function() {
          item.style.background = '#2e2c5a';
        });
        item.addEventListener('mouseout', function() {
          item.style.background = '';
        });
        tenantDropdownList.appendChild(item);
      });
      tenantNoRecords.style.display = 'none';
    } else if (search.length > 0) {
      tenantDropdownList.style.display = 'none';
      tenantNoRecords.style.display = 'block';
      tenantSelect.value = '';
    } else {
      tenantDropdownList.style.display = 'none';
      tenantNoRecords.style.display = 'none';
      tenantSelect.value = '';
    }
  });
  // Hide dropdown on blur (with slight delay for click)
  tenantSearchInput.addEventListener('blur', function() {
    setTimeout(() => { tenantDropdownList.style.display = 'none'; }, 150);
  });
  // Show dropdown on focus if there are matches
  tenantSearchInput.addEventListener('focus', function() {
    if (tenantDropdownList.innerHTML.trim() !== '') {
      tenantDropdownList.style.display = 'block';
    }
  });
  // When dropdown changes, update search box to show selected name
  tenantSelect.addEventListener('change', function() {
    const selectedOption = tenantSelect.options[tenantSelect.selectedIndex];
    if (selectedOption && selectedOption.value) {
      tenantSearchInput.value = selectedOption.textContent;
    }
  });
}

// Display appliance for selected tenant (auto, not dropdown)
function loadTenantAppliances(tenantId) {
  var applianceInfo = document.getElementById('appliance-info');
  var tenantAppIdInput = document.getElementById('tenant_app_id');
  applianceInfo.textContent = 'Loading...';
  tenantAppIdInput.value = '';
  window.selectedAppliances = [];
  if (!tenantId) {
    applianceInfo.textContent = 'No appliance selected';
    calculateTotal();
    return;
  }
  var xhr = new XMLHttpRequest();
  xhr.open('GET', 'get_tenant_appliances.php?tenant_id=' + encodeURIComponent(tenantId), true);
  xhr.onreadystatechange = function() {
    if (xhr.readyState === 4 && xhr.status === 200) {
      var data = JSON.parse(xhr.responseText);
      if (Array.isArray(data) && data.length > 0) {
        window.selectedAppliances = data;
        let appList = data.map(app => app.appliance_type + ' (₱' + parseFloat(app.amount).toFixed(2) + '/mo)').join(', ');
        applianceInfo.textContent = appList;
        tenantAppIdInput.value = data.map(app => app.tenant_app_id).join(',');
      } else {
        window.selectedAppliances = [];
        applianceInfo.textContent = 'No appliance selected';
        tenantAppIdInput.value = '';
      }
      calculateTotal();
    }
  };
  xhr.send();
}
document.getElementById('tenant_id').addEventListener('change', function() {
  loadTenantAppliances(this.value);
  autoFillMonthlyBill();
});
      </script>
    </body>
    </html>