<?php
// tenant_profile.php
error_reporting(E_ALL);
ini_set('display_errors', 1); // Set to 0 for production

include 'header.php'; // Includes DB connection ($conn), session_start(), and header HTML

// --- Get Tenant ID ---
$tenant_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$tenant = null;
$error_message = '';
$success_message = '';

if (isset($_SESSION['profile_message'])) {
    $success_message = htmlspecialchars($_SESSION['profile_message']);
    unset($_SESSION['profile_message']);
}
if (isset($_SESSION['profile_error'])) {
    $error_message = htmlspecialchars($_SESSION['profile_error']);
    unset($_SESSION['profile_error']);
}

if ($tenant_id <= 0) {
    $error_message = "Invalid Tenant ID provided.";
} else {
    $latestBoardInfoSubquery = "SELECT tenant_id, MAX(date_boarded) as latest_date_boarded FROM board_info GROUP BY tenant_id";
    $latestPaymentSubquery = "
        SELECT p1.tenant_id, p1.payment_date AS latest_payment_date, p1.monthly_bill
        FROM payment p1
        INNER JOIN ( SELECT tenant_id, MAX(payment_id) AS max_payment_id FROM payment GROUP BY tenant_id ) p2
        ON p1.tenant_id = p2.tenant_id AND p1.payment_id = p2.max_payment_id
    ";

    // SQL Query: c.termination_reason is REMOVED from this query's SELECT list
    $sql = "SELECT
                t.*,
                CONCAT(t.first_name, ' ', IFNULL(CONCAT(t.middle_name, ' '), ''), t.last_name) AS full_name,
                bi.date_boarded,
                r.room_num,
                f.floor_num,
                b.bed_num,
                b.deck_level,
                sy_main.academic_year,
                sem_tbl.semester_label AS semester,
                lp.latest_payment_date,
                lp.monthly_bill,
                c.contract_id, c.contract_date, c.status AS contract_status, c.witness1_name, c.witness2_name, c.year_sem_id AS contract_year_sem_id,
                c_ys_acad.academic_year AS contract_academic_year,
                c_sem_label.semester_label AS contract_semester,
                s.student_id, s.year_level,
                sch.school_name,
                co.course_name,
                m.major_name,
                g.guardian_name, g.mobile_num AS guardian_mobile, g.relationship AS guardian_relationship
            FROM
                tenants t
            LEFT JOIN ($latestBoardInfoSubquery) lbi ON t.tenant_id = lbi.tenant_id
            LEFT JOIN board_info bi ON t.tenant_id = bi.tenant_id AND bi.date_boarded = lbi.latest_date_boarded
            LEFT JOIN room_beds rb ON bi.room_bed_id = rb.room_bed_id
            LEFT JOIN rooms r ON rb.room_id = r.room_id
            LEFT JOIN floors f ON r.floor_id = f.floor_id
            LEFT JOIN beds b ON rb.bed_id = b.bed_id
            LEFT JOIN year_sem ys ON bi.year_sem_id = ys.year_sem_id
            LEFT JOIN school_year sy_main ON ys.sy_id = sy_main.sy_id
            LEFT JOIN semesters sem_tbl ON ys.semester_id = sem_tbl.semester_id
            LEFT JOIN ($latestPaymentSubquery) lp ON t.tenant_id = lp.tenant_id
            LEFT JOIN contracts c ON c.contract_id = (
                SELECT contract_id FROM contracts c_sub
                WHERE c_sub.tenant_id = t.tenant_id
                ORDER BY c_sub.status = 'Active' DESC, c_sub.contract_date DESC, c_sub.contract_id DESC
                LIMIT 1
            )
            LEFT JOIN year_sem ys_contract ON c.year_sem_id = ys_contract.year_sem_id
            LEFT JOIN school_year c_ys_acad ON ys_contract.sy_id = c_ys_acad.sy_id
            LEFT JOIN semesters c_sem_label ON ys_contract.semester_id = c_sem_label.semester_id
            LEFT JOIN students s ON t.tenant_id = s.tenant_id
            LEFT JOIN schools sch ON s.school_id = sch.school_id
            LEFT JOIN courses co ON s.course_id = co.course_id
            LEFT JOIN majors m ON s.major_id = m.major_id
            LEFT JOIN guardians g ON g.guardian_id = (
                SELECT guardian_id FROM guardians g_sub
                WHERE g_sub.tenant_id = t.tenant_id
                ORDER BY g_sub.guardian_id DESC LIMIT 1
            )
            WHERE
                t.tenant_id = ?
            LIMIT 1";

    $stmt = $conn->prepare($sql);

    if ($stmt) {
        $stmt->bind_param("i", $tenant_id);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            if ($result->num_rows === 1) {
                $tenant = $result->fetch_assoc();
            } else {
                $error_message = "Tenant with ID " . htmlspecialchars($tenant_id) . " not found.";
            }
        } else {
             $error_message = "Error executing query: " . $stmt->error;
             error_log("Tenant Profile SQL Execute Error for tenant ID $tenant_id: " . $stmt->error);
        }
        $stmt->close();
    } else {
        $error_message = "Database error preparing statement: " . $conn->error;
        error_log("Tenant Profile SQL Prepare Error: " . $conn->error);
    }
}
?>

<div class="container tenant-profile">
    <?php if ($error_message): ?>
        <div class="alert alert-danger"><?php echo $error_message; ?></div>
        <a href="tenants.php" class="bttn btn-secondary">Back to Tenant List</a>
    <?php elseif ($success_message): ?>
        <div class="alert alert-success"><?php echo $success_message; ?></div>
    <?php endif; ?>

    <?php if ($tenant): ?>
        <div class="profile-header">
            <div>
                <h1><?php echo htmlspecialchars($tenant['full_name']); ?></h1>
                <p>Tenant ID: <?php echo htmlspecialchars($tenant['tenant_id']); ?></p>
            </div>
            <div class="profile-actions">
                 <a href="manage_lease.php?id=<?php echo $tenant_id; ?>" class="bttn btn-contract"><i class="fas fa-file-signature"></i> Manage Lease</a>
                 <a href="edit_tenant.php?id=<?php echo $tenant_id; ?>" class="bttn btn-edit"><i class="fas fa-edit"></i> Edit Info</a>
                 <a href="tenants.php" class="bttn btn-secondary"><i class="fas fa-arrow-left"></i> List</a>
            </div>
        </div>

        <hr class="profile-hr">

        <div class="profile-grid">
            <div class="profile-section">
                <h2><i class="fas fa-user-circle icon"></i> Personal Information</h2>
                <div class="details-grid-single">
                    <div><strong>Mobile:</strong> <?php echo htmlspecialchars($tenant['mobile_num'] ?? 'N/A'); ?></div>
                    <div><strong>Email:</strong> <?php echo htmlspecialchars($tenant['email'] ?? 'N/A'); ?></div>
                    <div><strong>Gender:</strong> <?php echo htmlspecialchars(ucfirst($tenant['gender'] ?? 'N/A')); ?></div>
                    <div><strong>Birthday:</strong> <?php echo htmlspecialchars(!empty($tenant['birthday']) ? date('F j, Y', strtotime($tenant['birthday'])) : 'N/A'); ?></div>
                    <div class="grid-span-2"><strong>Address:</strong> <?php echo htmlspecialchars($tenant['address'] ?? 'N/A'); ?></div>
                </div>
            </div>

            <div class="profile-section">
                <h2><i class="fas fa-door-open icon"></i> Boarding Details (Latest)</h2>
                <?php if (!empty($tenant['room_num'])): ?>
                    <div class="details-grid-single">
                        <div><strong>Floor:</strong> <?php echo htmlspecialchars($tenant['floor_num'] ?? 'N/A'); ?></div>
                        <div><strong>Room:</strong> <?php echo htmlspecialchars($tenant['room_num'] ?? 'N/A'); ?></div>
                        <div><strong>Bed:</strong> <?php echo htmlspecialchars($tenant['bed_num'] ?? 'N/A'); ?> (<?php echo htmlspecialchars(ucwords($tenant['deck_level'] ?? 'N/A')); ?>)</div>
                        <div><strong>Date Boarded:</strong> <?php echo htmlspecialchars(!empty($tenant['date_boarded']) ? date('F j, Y', strtotime($tenant['date_boarded'])) : 'N/A'); ?></div>
                        <div><strong>Academic Period:</strong> <?php echo htmlspecialchars($tenant['academic_year'] ?? 'N/A'); ?> - <?php echo htmlspecialchars(ucwords($tenant['semester'] ?? 'N/A')); ?></div>
                   </div>
                <?php else: ?>
                    <p class="no-data-sm">No current boarding information found.</p>
                <?php endif; ?>
            </div>

            <div class="profile-section">
                <h2><i class="fas fa-file-contract icon"></i> Contract (Latest)</h2>
                 <?php if (!empty($tenant['contract_id'])): ?>
                     <div class="details-grid-single">
                         <div><strong>Contract ID:</strong> <?php echo htmlspecialchars($tenant['contract_id']); ?></div>
                         <div><strong>Status:</strong> <span class="status-badge status-<?php echo strtolower(htmlspecialchars($tenant['contract_status'])); ?>"><?php echo htmlspecialchars(ucfirst($tenant['contract_status'])); ?></span></div>
                         <div><strong>Contract Date:</strong> <?php echo htmlspecialchars(!empty($tenant['contract_date']) ? date('F j, Y', strtotime($tenant['contract_date'])) : 'N/A'); ?></div>
                         <div><strong>Witness 1:</strong> <?php echo htmlspecialchars($tenant['witness1_name'] ?? 'N/A'); ?></div>
                         <div><strong>Witness 2:</strong> <?php echo htmlspecialchars($tenant['witness2_name'] ?? 'N/A'); ?></div>
                         <?php if($tenant['contract_year_sem_id']): ?>
                            <div><strong>Contract Period:</strong> <?php echo htmlspecialchars($tenant['contract_academic_year'] ?? 'N/A'); ?> - <?php echo htmlspecialchars($tenant['contract_semester'] ?? 'N/A'); ?></div>
                         <?php endif; ?>
                         <!-- Termination Reason Display is REMOVED -->
                     </div>
                 <?php else: ?>
                    <p class="no-data-sm">No contract information found.</p>
                <?php endif; ?>
            </div>

             <div class="profile-section">
                <h2><i class="fas fa-money-bill-wave icon"></i> Payment Overview</h2>
                 <?php
                    $payment_status_text = 'N/A';
                    $payment_status_class = 'inactive';
                    if (!empty($tenant['date_boarded']) && $tenant['contract_status'] === 'Active') {
                        if (!empty($tenant['latest_payment_date'])) {
                            $days_diff = floor((time() - strtotime($tenant['latest_payment_date'])) / (60 * 60 * 24));
                            if ($days_diff <= 30) {
                                $payment_status_text = 'Paid';
                                $payment_status_class = 'paid';
                            } else {
                                $payment_status_text = 'Overdue';
                                $payment_status_class = 'overdue';
                            }
                        } else {
                            $payment_status_text = 'Overdue (No Payment Record)';
                            $payment_status_class = 'overdue';
                        }
                    } elseif ($tenant['contract_status'] !== 'Active' && !empty($tenant['contract_status'])) {
                         $payment_status_text = 'Lease Not Active';
                         $payment_status_class = 'inactive';
                    } else {
                         $payment_status_text = 'No Active Lease/Boarding';
                         $payment_status_class = 'inactive';
                    }
                 ?>
                 <div class="details-grid-single">
                     <div><strong>Monthly Rent:</strong> <?php echo !empty($tenant['monthly_bill']) ? ('₱' . number_format($tenant['monthly_bill'], 2)) : 'N/A'; ?></div>
                     <div><strong>Last Payment:</strong> <?php echo htmlspecialchars(!empty($tenant['latest_payment_date']) ? date('F j, Y', strtotime($tenant['latest_payment_date'])) : 'Never'); ?></div>
                     <div class="grid-span-2"><strong>Payment Status:</strong> <span class="status-badge status-<?php echo $payment_status_class; ?>"><?php echo $payment_status_text; ?></span></div>
                 </div>
            </div>

            <?php if (!empty($tenant['student_id'])): ?>
                <div class="profile-section">
                    <h2><i class="fas fa-user-graduate icon"></i> Student Information</h2>
                     <div class="details-grid-single">
                        <div><strong>Student ID:</strong> <?php echo htmlspecialchars($tenant['student_id']); ?></div>
                        <div><strong>Year Level:</strong> <?php echo htmlspecialchars(ucwords($tenant['year_level'] ?? 'N/A')); ?></div>
                        <div><strong>School:</strong> <?php echo htmlspecialchars($tenant['school_name'] ?? 'N/A'); ?></div>
                        <div><strong>Course:</strong> <?php echo htmlspecialchars($tenant['course_name'] ?? 'N/A'); ?></div>
                        <div class="grid-span-2"><strong>Major:</strong> <?php echo htmlspecialchars($tenant['major_name'] ?? 'N/A'); ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($tenant['guardian_name'])): ?>
                <div class="profile-section">
                    <h2><i class="fas fa-users icon"></i> Guardian Information</h2>
                    <div class="details-grid-single">
                        <div><strong>Name:</strong> <?php echo htmlspecialchars($tenant['guardian_name']); ?></div>
                        <div><strong>Mobile:</strong> <?php echo htmlspecialchars($tenant['guardian_mobile'] ?? 'N/A'); ?></div>
                        <div><strong>Relationship:</strong> <?php echo htmlspecialchars($tenant['guardian_relationship'] ?? 'N/A'); ?></div>
                    </div>
                </div>
            <?php endif; ?>
        </div> <!-- /.profile-grid -->

    <?php elseif (!$error_message):
         echo "<div class='alert alert-warning'>Could not load tenant data. The tenant may not exist or an issue occurred.</div>";
         echo "<a href='tenants.php' class='bttn btn-secondary'>Back to Tenant List</a>";
    endif; ?>

</div><!-- /.container -->


<?php include 'footer.php'; ?>

<style>
    /* MOVE ALL CSS TO style.css */
    body {font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;background-color:#1A1A2E;color:#e0e0e0;margin:0;padding:0;line-height:1.6}
    .container.tenant-profile {max-width:950px;margin:30px auto;padding:30px;background-color:#161625;border-radius:10px;box-shadow:0 6px 20px rgba(0,0,0,.25)}
    .profile-header { border-bottom: 1px solid #3a3a5a; padding-bottom: 20px; margin-bottom: 30px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap;}
    .profile-header h1 { color: #fff; margin:0 0 5px 0; font-size: 26px; line-height: 1.2; }
    .profile-header p { margin: 0; color: #a0a0a0; font-size: 0.95em;}
    .profile-actions { display: flex; gap: 10px; margin-top: 5px; flex-shrink: 0; }
    .profile-hr { border: 0; height: 1px; background-color: #3a3a5a; margin: 25px 0;}
    .profile-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 30px; }
    .profile-section { background-color: #1F1F3A; padding: 25px; border-radius: 8px; border: 1px solid #30304a; }
    .profile-section h2 { font-size: 1.3em; color: #c5c5e0; border-bottom: 1px solid #3a3a5a; padding-bottom: 12px; margin:0 0 20px 0; display: flex; align-items: center; }
    .profile-section h2 .icon { margin-right: 12px; color: #8367C7; font-size: 1.05em; width: 20px; text-align: center;}
    .details-grid-single { display: grid; grid-template-columns: 1fr; gap: 12px; font-size: 0.95em; }
    .details-grid-single div { line-height: 1.6; }
    .details-grid-single strong { color: #a0a0c0; margin-right: 8px; display: inline-block; min-width: 120px; }
    .no-data-sm { color: #888; font-style: italic; margin-top: 10px; padding: 10px; background-color: #161625; border-radius: 4px; text-align: center;}
    .status-badge{padding:4px 10px;border-radius:12px;color:#fff;font-size:0.8em;font-weight:600;text-transform:uppercase;letter-spacing:.5px;display:inline-block;min-width:60px;text-align:center;line-height:1.3}
    .status-badge.status-paid, .status-badge.status-active { background-color: #27ae60; }
    .status-badge.status-overdue, .status-badge.status-terminated { background-color: #c0392b; }
    .status-badge.status-inactive, .status-badge.status-expired { background-color: #7f8c8d; }
    .status-badge.status-superseded {background-color: #f39c12; color: #1F1F3A;}
    .alert{position:relative;padding:.75rem 1.25rem;margin-bottom:1rem;border:1px solid transparent;border-radius:.3rem}
    .alert-danger{color:#e74c3c;background-color:rgba(231,76,60,.15);border-color:rgba(231,76,60,.3)}
    .alert-success{color:#2ecc71;background-color:rgba(46,204,113,.15);border-color:rgba(46,204,113,.3)}
    .alert-warning{color:#f39c12;background-color:rgba(243,156,18,.15);border-color:rgba(243,156,18,.3)}
    .alert-info{color:#3498db;background-color:rgba(52,152,219,.15);border-color:rgba(52,152,219,.3)}
    .bttn{padding:8px 16px;border:none;border-radius:5px;cursor:pointer;font-size:13px;font-weight:500;display:inline-flex;align-items:center;gap:7px;transition:all .2s ease;text-decoration:none;line-height:1.4; letter-spacing: 0.3px;}
    .bttn i{font-size:1em}
    .btn-secondary{background-color:#4A4A6A;color:#ccc}
    .btn-secondary:hover{background-color:#5A5A7A; color: #fff; transform:translateY(-1px)}
    .btn-edit { background-color: #e67e22; color: white; } .btn-edit:hover { background-color: #d35400; transform:translateY(-1px)}
    .btn-contract { background-color: #3498db; color: white; } .btn-contract:hover { background-color: #2980b9; transform:translateY(-1px)}
    .btn-payment { background-color: #8367C7; color: white; } .btn-payment:hover { background-color: #6a4fab; transform:translateY(-1px)}
    .modal{display:none;position:fixed;z-index:1050;left:0;top:0;width:100%;height:100%;background-color:rgba(10,10,20,.85);backdrop-filter:blur(5px);overflow-y:auto;padding:20px 0}
    .modal-content{background:#1F1F3A;margin:5vh auto;padding:30px;width:90%;max-width:600px;border-radius:8px;box-shadow:0 10px 30px rgba(0,0,0,.3);border:1px solid #30304a;animation:modalSlideIn .3s ease-out}
    @keyframes modalSlideIn{from{opacity:0;transform:translateY(-20px)}to{opacity:1;transform:translateY(0)}}
    .modal-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:25px;padding-bottom:15px;border-bottom:1px solid #3a3a5a}
    .modal-title{font-size:20px;font-weight:600;color:#e0e0e0;margin:0}
    .close-modal{color:#a0a0a0;font-size:26px;font-weight:700;cursor:pointer;transition:color .2s ease;line-height:1;padding:0 5px}
    .close-modal:hover{color:#e74c3c;}
    .modal-body .form-group{margin-bottom:18px}
    .modal-body .form-group label{display:block;margin-bottom:7px;font-weight:500;font-size:13px;color:#b0b0d0}
    .modal-body .form-control{width:100%;padding:10px 12px;border:1px solid #3a3a5a;border-radius:5px;background-color:#161625;color:#e0e0e0;font-size:14px;box-sizing:border-box}
    .modal-body .form-control:focus{outline:0;border-color:#8367C7;box-shadow:0 0 0 2px rgba(131,103,199,.2)}
    .modal-body .form-control[readonly]{background-color:#2a2a4a;opacity:.8}
    .modal-actions{display:flex;justify-content:flex-end;margin-top:30px;padding-top:20px;border-top:1px solid #3a3a5a;gap:12px}
    .btn-modal{padding:10px 20px;border-radius:5px;font-weight:500;cursor:pointer;font-size:14px}
    .btn-modal-primary{background:#8367C7;color:#fff}.btn-modal-primary:hover{background:#6a4fab;}
    .btn-modal-secondary{background:#4A4A6A;color:#ccc}.btn-modal-secondary:hover{background-color:#5A5A7A;color:#fff}
    .appliances-display-box{max-height:120px;overflow-y:auto;border:1px solid #3a3a5a;padding:10px;border-radius:5px;background-color:#161625;margin-bottom:10px}
    .appliances-display-box ul{list-style-type:none;padding:0;margin:0}
    .appliances-display-box li{padding:4px 0;font-size:0.9em;color:#b0b0d0}
    .appliance-name{font-weight:500;color:#c5c5e0} .appliance-fee{color:#27ae60;} .appliance-duration{font-size:0.85em;color:#888;margin-left:5px;}
</style>

<script>
    let profilePageCurrentTenantAppliances = [];

    function closeProfilePaymentModal() {
        const modal = document.getElementById('profilePaymentModal');
        if (modal) {
            modal.style.display = 'none';
            document.getElementById('profilePaymentForm').reset();
            document.getElementById('profileTenantAppliancesContainer').innerHTML = '<p>Loading...</p>';
            document.getElementById('profileHiddenAppliances').innerHTML = '';
            profilePageCurrentTenantAppliances = [];
            const paymentDateInput = document.getElementById('profilePaymentDate');
            if (paymentDateInput) { paymentDateInput.value = new Date().toISOString().split('T')[0]; }
            calculateProfileTotalDue();
        }
    }

    function calculateProfileTotalDue() {
        const monthlyBill = parseFloat(document.getElementById('profileMonthlyBill').value) || 0;
        const months = parseInt(document.getElementById('profilePaymentMonths').value) || 1;
        let totalAppliancesFee = 0;
        profilePageCurrentTenantAppliances.forEach(app => {
            totalAppliancesFee += parseFloat(app.amount) || 0;
        });
        // Current logic: appliance fee is paid once per transaction, regardless of # of rent months.
        // If appliance fee is also per month being paid for rent, then: totalAppliancesFee *= months;
        const totalDue = (monthlyBill * months) + totalAppliancesFee;
        document.getElementById('profileTotalDue').value = totalDue.toFixed(2);
    }

    function openPaymentModalForTenant(tenantId) {
        if (!tenantId) { console.error("Tenant ID missing for payment modal."); return; }
        const tenantNameSpan = document.getElementById('paymentModalTenantName');
        const tenantFullName = <?php echo json_encode($tenant ? $tenant['full_name'] : 'Selected Tenant'); ?>;
        if(tenantNameSpan) tenantNameSpan.textContent = tenantFullName;

        document.getElementById('profilePaymentTenantId').value = tenantId;
        const monthlyBillInput = document.getElementById('profileMonthlyBill');
        const appliancesContainer = document.getElementById('profileTenantAppliancesContainer');
        const hiddenAppliancesContainer = document.getElementById('profileHiddenAppliances');
        const paymentModal = document.getElementById('profilePaymentModal');

        monthlyBillInput.value = "";
        appliancesContainer.innerHTML = '<p>Loading details...</p>';
        hiddenAppliancesContainer.innerHTML = '';
        profilePageCurrentTenantAppliances = [];

        fetch('get_tenant_rent.php?id=' + encodeURIComponent(tenantId))
            .then(response => {
                 if (!response.ok) throw new Error(`HTTP error! status: ${response.status} on get_tenant_rent.php`);
                 return response.json();
             })
            .then(data => {
                if (data && data.rent !== null) {
                    monthlyBillInput.value = parseFloat(data.rent).toFixed(2);
                } else {
                    monthlyBillInput.value = '0.00';
                    if (data.error_rent) console.warn(data.error_rent);
                }
                appliancesContainer.innerHTML = '';
                if (data && data.appliances && data.appliances.length > 0) {
                    profilePageCurrentTenantAppliances = data.appliances;
                    const ul = document.createElement('ul');
                    profilePageCurrentTenantAppliances.forEach(app => {
                        ul.innerHTML += `<li><span class="appliance-name">${app.appliance_type}</span> - <span class="appliance-fee">₱${parseFloat(app.amount).toFixed(2)}/mo</span></li>`;
                        hiddenAppliancesContainer.innerHTML += `<input type="hidden" name="appliance_ids[]" value="${app.appliance_id}">`;
                    });
                    appliancesContainer.appendChild(ul);
                } else {
                    appliancesContainer.innerHTML = '<p>No billable appliances found.</p>';
                }
                calculateProfileTotalDue();
                paymentModal.style.display = 'block';
            })
            .catch(error => {
                console.error('Error fetching payment details for modal:', error);
                alert('Error fetching payment details. Please check console.');
                monthlyBillInput.value = '0.00';
                appliancesContainer.innerHTML = '<p>Error loading details.</p>';
                calculateProfileTotalDue();
                paymentModal.style.display = 'block';
            });
    }

</script>