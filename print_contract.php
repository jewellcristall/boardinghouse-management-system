<?php
session_start();
// print_contract.php
include 'connection.php'; // Ensure this path is correct and file establishes $conn

if (!isset($_GET['tenant_id']) || !is_numeric($_GET['tenant_id'])) {
    die("Invalid Tenant ID provided.");
}
$tenant_id = (int)$_GET['tenant_id'];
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
$stmt = $conn->prepare("
    SELECT 
        t.first_name, t.last_name, t.middle_name, t.address AS tenant_home_address,
        r.room_num,
        b.bed_num, b.deck_level,
        fl.floor_num,
        c.contract_date, c.witness1_name, c.witness2_name,
        bi.date_boarded, bi.num_of_months_stay, 
        sy.academic_year,                           
        sem.semester_label,
        pmnt.monthly_bill AS total_monthly_bill                   
    FROM tenants t
    LEFT JOIN contracts c ON t.tenant_id = c.tenant_id 
        AND c.contract_id = (SELECT MAX(c2.contract_id) FROM contracts c2 WHERE c2.tenant_id = t.tenant_id)
    LEFT JOIN board_info bi ON t.tenant_id = bi.tenant_id
        AND bi.board_id = (SELECT MAX(bi2.board_id) FROM board_info bi2 WHERE bi2.tenant_id = t.tenant_id)
    LEFT JOIN room_beds rb ON bi.room_bed_id = rb.room_bed_id
    LEFT JOIN rooms r ON rb.room_id = r.room_id
    LEFT JOIN beds b ON rb.bed_id = b.bed_id
    LEFT JOIN floors fl ON r.floor_id = fl.floor_id
    LEFT JOIN year_sem ys ON bi.year_sem_id = ys.year_sem_id 
    LEFT JOIN school_year sy ON ys.sy_id = sy.sy_id         
    LEFT JOIN semesters sem ON ys.semester_id = sem.semester_id 
    JOIN payment pmnt on t.tenant_id = pmnt.tenant_id
    WHERE t.tenant_id = ?
    LIMIT 1 
");

if (!$stmt) {
    die("Failed to prepare statement: " . $conn->error);
}

$stmt->bind_param("i", $tenant_id);
$stmt->execute();
$result = $stmt->get_result();
$data = $result->fetch_assoc();

if (!$data) {
    die("Contract data not found for Tenant ID: " . htmlspecialchars($tenant_id));
}

$student_name_full = strtoupper(trim(
    htmlspecialchars($data['first_name'] ?? '') . ' ' . 
    htmlspecialchars($data['middle_name'] ?? '') . ' ' . 
    htmlspecialchars($data['last_name'] ?? '')
));
$student_name_full = preg_replace('/\s+/', ' ', $student_name_full); // Remove extra spaces

$room_number = htmlspecialchars($data['room_num'] ?? 'N/A');
$bed_number = htmlspecialchars($data['bed_num'] ?? 'N/A');
$deck_level = htmlspecialchars($data['deck_level'] ?? 'N/A');
$floor_num = htmlspecialchars($data['floor_num'] ?? 'N/A'); 
$tenant_home_address = htmlspecialchars($data['tenant_home_address'] ?? '[Tenant Home Address]');


$contract_date_str = $data['contract_date'] ?? date('Y-m-d');
$contract_date_obj = new DateTime($contract_date_str);
$contract_day_ordinal = $contract_date_obj->format('jS'); 
$contract_month_year_full = $contract_date_obj->format('F Y'); 

$witness1_name = htmlspecialchars($data['witness1_name'] ?? 'N/A');
$witness2_name = htmlspecialchars($data['witness2_name'] ?? 'N/A');

// Data from new joins
$academic_year = htmlspecialchars($data['academic_year'] ?? 'N/A');
$semester_label = htmlspecialchars($data['semester_label'] ?? 'N/A'); // e.g., "First Semester"

$date_boarded_str = $data['date_boarded'] ?? null;
$lease_start_date_display = "N/A";
if ($date_boarded_str) {
    try {
        $date_boarded_obj = new DateTime($date_boarded_str);
        $lease_start_date_display = $date_boarded_obj->format('F j, Y'); // e.g., "August 20, 2024"
    } catch (Exception $e) {
        $lease_start_date_display = "Invalid Date";
    }
}

$num_of_months_stay = isset($data['num_of_months_stay']) ? (int)$data['num_of_months_stay'] : 0;
$lease_term_duration_display = "the duration of the " . $semester_label;
if ($num_of_months_stay > 0) {
    $lease_term_duration_display = $num_of_months_stay . " month" . ($num_of_months_stay > 1 ? "s" : "") . " (for " . $semester_label . ", S.Y. " . $academic_year . ")";
}

// Calculate Lease End Date (approximate)
$lease_end_date_display = "N/A";
if ($date_boarded_str && $num_of_months_stay > 0) {
    try {
        $lease_start_obj_for_end_calc = new DateTime($date_boarded_str);
        // Add months. Note: PHP's DateTime::add can be tricky with "months" if days exceed month end.
        // A more robust way might be to add days if exactness is critical, or set day to 1st before adding months.
        // For display, this is usually sufficient.
        $lease_start_obj_for_end_calc->modify("+" . $num_of_months_stay . " months");
        // Optionally, adjust to end of that month or a specific day.
        // For simplicity, we'll use the date after adding months.
        // $lease_start_obj_for_end_calc->modify('last day of this month'); // Example to set to month end
        $lease_end_date_display = $lease_start_obj_for_end_calc->format('F j, Y');
    } catch (Exception $e) {
        $lease_end_date_display = "Error calculating";
    }
}


$total_monthly_bill_display = $data['total_monthly_bill']; // This should ideally be fetched or calculated if it includes appliance fees
                                         // For now, using the base rent as per your existing code.
                                         // If you want to show actual bill including appliances, you'd need another query.
$boarding_house_address = $address; // Replace with actual

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Boarding House Contract - <?= $student_name_full ?></title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; line-height: 1.5; font-size: 11pt; }
        .contract-container { max-width: 700px; margin: auto; padding: 20px; border: 1px solid #000;}
        h2, h3 { text-align: center; margin-bottom: 15px; margin-top:20px; }
        .contract-section { margin-bottom: 15px; }
        .terms-list { list-style-type: decimal; padding-left: 40px; margin-top: 5px;}
        .terms-list li { margin-bottom: 8px; }
        .signature-section { margin-top: 40px; }
        .signature-block { width: 48%; display: inline-block; vertical-align: top; text-align: center; }
        .signature-line { border-bottom: 1px solid #000; height: 20px; margin-top: 50px; margin-bottom:5px; }
        .witness-block { margin-top:30px; }
        .clear { clear: both; }
        p { margin: 5px 0; }
        .header-date { text-align: right; margin-bottom: 20px; font-style: italic;}

        @media print {
            body { margin: 0.5in; font-size:10pt; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .contract-container { border: none; box-shadow: none; width:100%; margin:0; padding:0;}
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <button onclick="window.print()" class="no-print" style="position:fixed; top:10px; right:130px; padding: 10px 15px; background-color:#007bff; color:white; border:none; border-radius:5px; cursor:pointer;">Print Contract</button>
    <button onclick="window.close()" class = "no-print" style="position:fixed; top:10px; right:10px; padding: 10px 15px; background-color:#007bff; color:white; border:none; border-radius:5px; cursor:pointer;">Close Window</button>
    <div class="contract-container">
        <div class="header-date">
          Contract Date: <?php echo $contract_date_obj->format('F j, Y'); ?>
        </div>
        
        <h2>BOARDING HOUSE CONTRACT AGREEMENT</h2>
          
        <div class="contract-section">
            <p>This Boarding House Contract Agreement (this "Agreement") is made and entered into this <?php echo $contract_day_ordinal; ?> day of <?php echo $contract_month_year_full; ?>, by and between:</p>
            <p style="margin-left:20px;"><strong><?php echo strtoupper($biz_name)?></strong>, located at <?php echo htmlspecialchars($boarding_house_address); ?>, herein represented by its Proprietor, <strong><?php echo "MR/S ".strtoupper($owner)?></strong>, (hereinafter referred to as the "Landlord");</p>
            <p>-AND-</p>
            <p style="margin-left:20px;"><strong><?php echo $student_name_full; ?></strong>, of legal age, Filipino, and with permanent address at <?php echo $tenant_home_address; ?>, (hereinafter referred to as the "Boarder").</p>
        </div>
          
        <div class="contract-section">
            <h3>TERMS AND CONDITIONS:</h3>
            <ol class="terms-list">
                <li><strong>LEASED PREMISES:</strong> The Landlord agrees to lease to the Boarder, and the Boarder agrees to lease from the Landlord, a bed space located at: Floor <?php echo $floor_num; ?>, Room <?php echo $room_number; ?>, Bed <?php echo $bed_number; ?> (<?php echo $deck_level; ?>) (the "Premises").</li>
                <li><strong>RENTAL PAYMENT:</strong> The Boarder shall pay a monthly rental fee of PHP <?php echo $total_monthly_bill_display; ?> (Philippine Pesos). 
                    (Note: This amount represents the base rent. Additional fees for appliances, if any, are billed separately or as agreed upon).
                </li>
                <li><strong>TERM:</strong> This Agreement shall be effective for a period of <?php echo $lease_term_duration_display; ?>, commencing on <?php echo $lease_start_date_display; ?> and estimated to end on or around <?php echo $lease_end_date_display; ?>, unless earlier terminated or extended by mutual written agreement.</li>
                <li><strong>HOUSE RULES:</strong> The Boarder agrees to abide by all house rules and regulations set forth by the Landlord (a copy of which is attached hereto or has been provided separately), including but not limited to:
                    <ul style="list-style-type:lower-alpha; padding-left:20px; margin-top:5px;">
                        <li>Observance of quiet hours from 10:00 PM to 6:00 AM daily.</li>
                        <li>No overnight guests are permitted without prior written approval from the Landlord. Guest fees may apply.</li>
                        <li>Maintenance of cleanliness and orderliness of the assigned bed space and shared common areas.</li>
                        <li>Prohibition of smoking, illegal drugs, gambling, and excessive alcohol consumption within the premises.</li>
                        <li>Proper disposal of garbage in designated bins.</li>
                    </ul>
                </li>
                <li><strong>CARE OF PREMISES:</strong> The Boarder shall keep the Premises in good, clean, and sanitary condition. Any damages to the Premises or property of the Landlord caused by the Boarder or their guests, beyond normal wear and tear, shall be repaired or paid for by the Boarder.</li>
                <li><strong>INSPECTION:</strong> The Landlord or his authorized representative reserves the right to enter and inspect the Premises at reasonable hours with prior notice to the Boarder, except in cases of emergency.</li>
                <li><strong>TERMINATION:</strong> This Agreement may be terminated by either party by giving at least thirty (30) days written notice to the other party. Early termination by the Boarder without valid cause (as determined by the Landlord) may result in forfeiture of the security deposit (if any).</li>
                <li><strong>ENTIRE AGREEMENT:</strong> This Agreement constitutes the entire understanding between the parties and supersedes all prior discussions, negotiations, and agreements, whether oral or written.</li>
            </ol>
        </div>
          
        <div class="contract-section">
            <p>IN WITNESS WHEREOF, the parties have hereunto set their hands on the date and at the place first above written.</p>
        </div>
          
        <div class="signature-section">
            <div class="signature-block">
              <div class="signature-line"></div>
              <strong><?php echo $student_name_full; ?></strong><br>
              (Boarder)
            </div>
            
            <div class="signature-block">
              <div class="signature-line"></div>
              <strong><?php echo "MR/S ".strtoupper($owner); ?></strong><br>
              (Landlord/Proprietor)
            </div>
            <div class="clear"></div>
        </div>
            
        <div class="witness-block">
            <h4 style="text-align:left; margin-bottom:10px;">SIGNED IN THE PRESENCE OF:</h4>
            <div class="signature-block">
                <div class="signature-line"></div>
                <strong><?php echo $witness1_name; ?></strong><br>
                (Witness)
            </div>
            
            <div class="signature-block">
                <div class="signature-line"></div>
                <strong><?php echo $witness2_name; ?></strong><br>
                (Witness)
            </div>
            <div class="clear"></div>
        </div>
    </div>
</body>
</html>
<?php
$stmt->close();
$conn->close();
?>