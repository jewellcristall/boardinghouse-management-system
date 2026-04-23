<?php
session_start();
// print_receipt.php
include 'connection.php'; // Ensure this path is correct and establishes $conn

if (!isset($_GET['payment_id']) || !is_numeric($_GET['payment_id'])) {
    die("Invalid or missing Payment ID.");
}
$payment_id = (int)$_GET['payment_id'];
$tenant_id_filter = null;

if (isset($_GET['tenant_id']) && is_numeric($_GET['tenant_id'])) {
    $tenant_id_filter = (int)$_GET['tenant_id'];
}
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("SELECT biz_name, address, contact, owner FROM business_info WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
if ($stmt->execute()) {
    $stmt->bind_result($biz_name, $address, $contact, $owner);
    $stmt->fetch();
    $stmt->close();
} else {
    // Handle error if needed
    $biz_name = '';
    $address = '';
    $contact = '';
    $owner = '';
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
        r.room_num, b.bed_num, f.floor_num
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
$boarding_house_address_line1 = $address;
$boarding_house_contact = "Contact: " . htmlspecialchars($contact);
$received_by_name = $owner; // Configure this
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
                <h2><?php echo strtoupper($biz_name)?></h2>
                <p><?php echo $boarding_house_address_line1; ?></p>
                <p><?php echo $boarding_house_contact; ?></p>
                <p style="font-weight:bold; margin-top:10px; font-size:10pt;">OFFICIAL RECEIPT</p>
            </div>
            <div class="line"></div>
            <div class="receipt-details">
                <p><span class="label">Date:</span> <span class="value"><?= $payment_date_obj->format('m/d/Y') ?></span></p>
                <p><span class="label">Receipt No:</span> <span class="value"><?= str_pad($data['payment_id'], 8, '0', STR_PAD_LEFT) ?></span></p>
                <p><span class="label">Tenant:</span> <span class="value"><?= $tenant_name ?></span></p>
                <?php if (!empty($data['floor_num']) && !empty($data['room_num']) && !empty($data['bed_num'])): ?>
                <p><span class="label">Location:</span> <span class="value">Flr <?= htmlspecialchars($data['floor_num']) ?>, Rm <?= htmlspecialchars($data['room_num']) ?>, Bed <?= htmlspecialchars($data['bed_num']) ?></span></p>
                <?php endif; ?>
            </div>
            <div class="line"></div>
            <div class="receipt-details">
                <p><span class="label">Mode of Payment:</span> <span class="value"><?= ucfirst(htmlspecialchars($data['mode_of_payment'])) ?></span></p>
                <p><span class="label">Monthly Rate:</span> <span class="value">PHP <?= number_format($data['monthly_bill'], 2) ?></span></p>
                <p><span class="label">No. of Months:</span> <span class="value"><?= htmlspecialchars($data['num_of_months']) ?></span></p>
            </div>
            <div class="line"></div>
            <div class="receipt-details total-line">
                <p><span class="label">TOTAL AMOUNT DUE:</span> <span class="value">PHP <?= number_format($data['total_payment'], 2) ?></span></p>
            </div>
            <div class="receipt-details">
                <p><span class="label">Amount Tendered:</span> <span class="value">PHP <?= number_format($data['tender'], 2) ?></span></p>
                <?php if ($data['change'] > 0): ?>
                <p><span class="label">Change:</span> <span class="value">PHP <?= number_format($data['change'], 2) ?></span></p>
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