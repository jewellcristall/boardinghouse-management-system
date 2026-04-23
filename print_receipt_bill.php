<?php
// print_receipt.php
include 'connection.php'; // Ensure this path is correct and establishes $conn

// Support both receipt_no and payment_id as GET parameters
if (isset($_GET['receipt_no']) && !empty($_GET['receipt_no'])) {
    $receipt_no = $conn->real_escape_string($_GET['receipt_no']);
    $result = $conn->query("SELECT payment_id FROM receipts WHERE receipt_no = '$receipt_no' LIMIT 1");
    if ($result && $row = $result->fetch_assoc()) {
        $_GET['payment_id'] = $row['payment_id'];
    } else {
        die("Invalid or missing Receipt No.");
    }
}

if (!isset($_GET['payment_id']) || !is_numeric($_GET['payment_id'])) {
    die("Invalid or missing Payment ID.");
}
$payment_id = (int)$_GET['payment_id'];
$tenant_id_filter = null;

if (isset($_GET['tenant_id']) && is_numeric($_GET['tenant_id'])) {
    $tenant_id_filter = (int)$_GET['tenant_id'];
}

// --- Detect if this is the tenant's first payment ---
$is_first_payment = false;
$first_payment_monthly_rate = null;
$tenant_id_for_check = null;

// Get tenant_id for this payment
$tenant_id_stmt = $conn->prepare("SELECT tenant_id FROM payment WHERE payment_id = ? LIMIT 1");
$tenant_id_stmt->bind_param("i", $payment_id);
$tenant_id_stmt->execute();
$tenant_id_stmt->bind_result($tenant_id_for_check);
$tenant_id_stmt->fetch();
$tenant_id_stmt->close();

if ($tenant_id_for_check) {
    // Find the earliest payment_id for this tenant
    $first_payment_stmt = $conn->prepare("SELECT payment_id FROM payment WHERE tenant_id = ? ORDER BY payment_date ASC, payment_id ASC LIMIT 1");
    $first_payment_stmt->bind_param("i", $tenant_id_for_check);
    $first_payment_stmt->execute();
    $first_payment_stmt->bind_result($first_payment_id);
    $first_payment_stmt->fetch();
    $first_payment_stmt->close();
    if ($first_payment_id == $payment_id) {
        $is_first_payment = true;
        // Fetch the current monthly_rate from settings
        $settings_stmt = $conn->prepare("SELECT monthly_rate FROM settings ORDER BY user_id ASC LIMIT 1");
        $settings_stmt->execute();
        $settings_stmt->bind_result($first_payment_monthly_rate);
        $settings_stmt->fetch();
        $settings_stmt->close();
    }
}

// Fetch payment data
$sql = "
    SELECT 
        t.tenant_id, t.first_name, t.last_name,
        p.payment_id, p.payment_date, p.mode_of_payment, 
        p.monthly_bill, p.num_of_months, 
        p.total_payment, 
        p.tender, 
        p.payment_change as 'change',        
        p.credit_charge, 
        r.room_num, b.bed_num, f.floor_num,
        rc.description as receipt_description
    FROM payment p
    INNER JOIN tenants t ON p.tenant_id = t.tenant_id
    LEFT JOIN board_info bi ON t.tenant_id = bi.tenant_id 
        AND bi.board_id = (
            SELECT MAX(bi2.board_id) 
            FROM board_info bi2 
            WHERE bi2.tenant_id = t.tenant_id 
            AND bi2.date_boarded <= p.payment_date
        ) -- Gets the board_info active at or before payment date
    LEFT JOIN room_beds rb ON bi.room_bed_id = rb.room_bed_id
    LEFT JOIN rooms r ON rb.room_id = r.room_id
    LEFT JOIN beds b ON rb.bed_id = b.bed_id
    LEFT JOIN floors f ON r.floor_id = f.floor_id
    LEFT JOIN receipts rc ON rc.payment_id = p.payment_id
    WHERE p.payment_id = ?
";

$params = [$payment_id];
$types = "i";

if ($tenant_id_filter) {
    $sql .= " AND t.tenant_id = ?";
    array_push($params, $tenant_id_filter);
    $types .= "i";
}

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die("Failed to prepare statement: " . $conn->error);
}

// Dynamically bind parameters
$stmt->bind_param($types, ...$params);

$stmt->execute();
$result = $stmt->get_result();
$data = $result->fetch_assoc();

if (!$data) {
    $error_msg = "Receipt data not found for Payment ID: " . htmlspecialchars($payment_id);
    if ($tenant_id_filter) {
        $error_msg .= " and Tenant ID: " . htmlspecialchars($tenant_id_filter);
    }
    die($error_msg);
}

$tenant_name = trim(htmlspecialchars($data['first_name']) . ' ' . htmlspecialchars($data['last_name']));
$payment_date_obj = new DateTime($data['payment_date']);
$boarding_house_address_line1 = "Your Boarding House St., City";
$boarding_house_contact = "Contact: 09xx-xxx-xxxx";
$received_by_name = "Admin/Staff Name"; // Configure this

// Fetch appliances for this tenant (active only)
$appliances = [];
$appliance_stmt = $conn->prepare("SELECT a.appliance_type, a.amount FROM tenant_appliances ta JOIN appliances a ON ta.appliance_id = a.appliance_id WHERE ta.tenant_id = ? AND ta.status = 'Active'");
if ($appliance_stmt) {
    $appliance_stmt->bind_param("i", $data['tenant_id']);
    if ($appliance_stmt->execute()) {
        $appliance_result = $appliance_stmt->get_result();
        while ($row = $appliance_result->fetch_assoc()) {
            $appliances[] = $row;
        }
    }
    $appliance_stmt->close();
}

// Determine payment for description
$payment_for = 'Boarding Fee';
$is_other_payment = false;
if (!empty($data['receipt_description'])) {
    $desc = strtolower(trim($data['receipt_description']));
    if ($desc === 'advance') {
        $payment_for = 'Advance payment';
    } elseif ($desc === 'other' || $desc === '') {
        $payment_for = 'Other';
        $is_other_payment = true;
    } else {
        $payment_for = $data['receipt_description'];
        // If the description is not 'advance' or blank, but is not a standard type, treat as 'Other'
        if ($desc !== 'boarding fee' && $desc !== 'monthly') {
            $is_other_payment = true;
        }
    }
}

// Compute total due: rent + appliances (if any)
$total_due = (float)$data['monthly_bill'] * (int)$data['num_of_months'];
$appliance_sum = 0;
if (!empty($appliances)) {
    foreach ($appliances as $app) {
        $appliance_sum += ((float)$app['amount']) * (int)$data['num_of_months'];
    }
    $total_due += $appliance_sum;
}
// Calculate accurate change for receipt display
$change = max($data['tender'] - $total_due, 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payment Receipt - <?= $tenant_name ?></title>
    <style>
        body { font-family: 'Consolas', 'Courier New', Courier, monospace; margin: 0; padding:0; font-size: 10pt; }
        .receipt-wrapper { display: flex; justify-content: center; padding: 20px;}
        .receipt-container { width: 320px; /* Approx receipt width */ padding: 15px; border: 1px dashed #777;}
        .receipt-header, .receipt-footer { text-align: center; }
        .receipt-header h2 { margin: 0 0 2px 0; font-size: 14pt; }
        .receipt-header p { margin: 0 0 3px 0; font-size: 8pt;}
        .receipt-details p { margin: 4px 0; display: flex; justify-content: space-between; font-size:9pt;}
        .receipt-details .label { font-weight: normal; flex-basis: 40%;}
        .receipt-details .value { text-align: right; flex-basis: 60%;}
        .line { border-top: 1px dashed #555; margin: 8px 0; }
        .total-line p .label, .total-line p .value {font-weight: bold; font-size: 10pt;}
        .receipt-footer p { margin: 3px 0; font-size: 8pt;}
        .balance-due { color: red; font-weight:bold; }
        @media print {
            body { font-size: 9pt; margin:0; padding:0; -webkit-print-color-adjust: exact; print-color-adjust: exact;}
            .receipt-wrapper {padding:0; display:block;}
            .receipt-container { margin: 0 auto; padding:0; border: none; width: 100%; max-width:320px; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="no-print" style="text-align:center; margin-bottom:15px;">
        <button onclick="window.print()" style="padding: 10px 15px; background-color:#007bff; color:white; border:none; border-radius:5px; cursor:pointer;">Print Receipt</button>
        <button onclick="window.close()" style="position:fixed; top:10px; right:10px; padding: 10px 15px; background-color:#007bff; color:white; border:none; border-radius:5px; cursor:pointer;">Close Window</button>
    </div>
    <div class="receipt-wrapper">
        <div class="receipt-container">
            <div class="receipt-header">
                <h2>RADYX BOARDING HOUSE</h2>
                <p><?php echo $boarding_house_address_line1; ?></p>
                <p><?php echo $boarding_house_contact; ?></p>
                <p style="font-weight:bold; margin-top:10px; font-size:10pt;">OFFICIAL RECEIPT</p>
            </div>
            <div class="line"></div>
            <div class="receipt-details">
                <p><span class="label">Date:</span> <span class="value"><?= $payment_date_obj->format('m/d/Y h:i A') ?></span></p>
                <p><span class="label">Receipt No:</span> <span class="value"><?= str_pad($data['payment_id'], 8, '0', STR_PAD_LEFT) ?></span></p>
                <p><span class="label">Tenant:</span> <span class="value"><?= $tenant_name ?></span></p>
                <?php if (!empty($data['floor_num']) && !empty($data['room_num']) && !empty($data['bed_num'])): ?>
                <p><span class="label">Location:</span> <span class="value">Flr <?= htmlspecialchars($data['floor_num']) ?>, Rm <?= htmlspecialchars($data['room_num']) ?>, Bed <?= htmlspecialchars($data['bed_num']) ?></span></p>
                <?php endif; ?>
            </div>
            <div class="line"></div>
            <div class="receipt-details">
                <p><span class="label">Payment For:</span> <span class="value"><?= htmlspecialchars($payment_for) ?></span></p>
                <p><span class="label">Mode of Payment:</span> <span class="value"><?= ucfirst(htmlspecialchars($data['mode_of_payment'])) ?></span></p>
                <?php if ($is_other_payment): ?>
                <p><span class="label">Amount:</span> <span class="value">PHP <?= number_format($data['total_payment'], 2) ?></span></p>
                <?php else: ?>
                <p><span class="label">Monthly Rate:</span> <span class="value">PHP <?= number_format(($is_first_payment && $first_payment_monthly_rate !== null) ? $first_payment_monthly_rate : $data['monthly_bill'], 2) ?></span></p>
                <p><span class="label">No. of Months:</span> <span class="value"><?= htmlspecialchars($data['num_of_months']) ?></span></p>
                <?php endif; ?>
                <?php if (!$is_other_payment && !empty($appliances)): ?>
                <p style="width:100%;font-weight:bold;margin-top:8px;">Appliances Used:</p>
                <?php foreach ($appliances as $app): ?>
                    <p><span class="label">- <?= htmlspecialchars($app['appliance_type']) ?>:</span> <span class="value">PHP <?= number_format($app['amount'], 2) ?>/mo</span></p>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <div class="line"></div>
            <div class="receipt-details total-line">
                <p><span class="label">TOTAL AMOUNT DUE:</span> <span class="value">PHP <?= number_format($total_due, 2) ?></span></p>
            </div>
            <div class="receipt-details">
                <p><span class="label">Amount Tendered:</span> <span class="value">PHP <?= number_format($data['tender'], 2) ?></span></p>
                <?php if ($change > 0): ?>
                <p><span class="label">Change:</span> <span class="value">PHP <?= number_format($change, 2) ?></span></p>
                <?php endif; ?>
                <?php if ($data['credit_charge'] > 0): ?>
                <p class="balance-due"><span class="label">BALANCE DUE:</span> <span class="value">PHP <?= number_format($data['credit_charge'], 2) ?></span></p>
                <?php endif; ?>
            </div>
            <div class="line"></div>
            <div class="receipt-footer">
                <p>This serves as your official receipt.</p>
                <p>Thank you for your payment!</p>
                <p style="margin-top:15px;">Received by: <?php echo $received_by_name; ?></p>
                <p style="margin-top:20px;">_________________________</p>
                <p>(Signature over printed name)</p>
            </div>
        </div>
    </div>
</body>
</html>
<?php
$stmt->close();
$conn->close();
?>