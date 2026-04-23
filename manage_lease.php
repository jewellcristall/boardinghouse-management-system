<?php
// manage_lease.php

// --- AJAX ACTION HANDLER ---
if (isset($_POST['action']) && isset($_POST['is_ajax_request']) && $_POST['is_ajax_request'] === 'true') {
    header('Content-Type: application/json');
    ob_start(); 
    
    include 'header.php'; 

    $response = ['success' => false, 'message' => 'Invalid action specified for AJAX.'];

    if (!$conn) {
        $response['message'] = 'Database connection failed for AJAX: ' . mysqli_connect_error();
        error_log("AJAX manage_lease.php - DB Connection Error: " . mysqli_connect_error());
        ob_end_clean(); 
        echo json_encode($response);
        exit;
    }

    switch ($_POST['action']) {
        case 'get_year_sem_id_for_lease': 
            if (isset($_POST['sy_id']) && isset($_POST['semester_id'])) {
                $sy_id = (int)$_POST['sy_id'];
                $semester_id = (int)$_POST['semester_id'];

                if ($sy_id <= 0 || $semester_id <= 0) {
                    $response['message'] = 'Invalid School Year or Semester ID.';
                } else {
                    $stmt = mysqli_prepare($conn, "SELECT year_sem_id FROM year_sem WHERE sy_id = ? AND semester_id = ?");
                    if ($stmt) {
                        mysqli_stmt_bind_param($stmt, "ii", $sy_id, $semester_id);
                        if (mysqli_stmt_execute($stmt)) {
                            $result_ys = mysqli_stmt_get_result($stmt);
                            $row_ys = mysqli_fetch_assoc($result_ys);
                            if ($row_ys) {
                                $response = ['success' => true, 'year_sem_id' => $row_ys['year_sem_id']];
                            } else {
                                $response['message'] = 'Year/Semester combination not found in database.';
                            }
                        } else {
                            $response['message'] = 'Statement execution failed: ' . mysqli_stmt_error($stmt);
                        }
                        mysqli_stmt_close($stmt);
                    } else {
                        $response['message'] = 'Database prepare failed: ' . mysqli_error($conn);
                    }
                }
            } else {
                $response['message'] = 'Missing School Year or Semester ID for get_year_sem_id_for_lease action.';
            }
            break;

        case 'get_available_beds_for_term':
            if (isset($_POST['year_sem_id']) && is_numeric($_POST['year_sem_id'])) {
                $year_sem_id = (int)$_POST['year_sem_id'];
                
                $sql_beds = "SELECT
                                rb.room_bed_id, b.bed_num, b.deck_level,
                                r.room_id, r.room_num, r.room_type,
                                f.floor_id, f.floor_num
                            FROM room_beds rb
                            JOIN beds b ON rb.bed_id = b.bed_id
                            JOIN rooms r ON rb.room_id = r.room_id
                            JOIN floors f ON r.floor_id = f.floor_id
                            WHERE rb.room_bed_id NOT IN (
                                SELECT DISTINCT bi.room_bed_id
                                FROM board_info bi
                                WHERE bi.year_sem_id = ? AND bi.room_bed_id IS NOT NULL
                            )
                            ORDER BY f.floor_id, r.room_num, b.bed_num";

                $stmt_beds = mysqli_prepare($conn, $sql_beds);
                if ($stmt_beds) {
                    mysqli_stmt_bind_param($stmt_beds, "i", $year_sem_id);
                    if (mysqli_stmt_execute($stmt_beds)) {
                        $result_beds = mysqli_stmt_get_result($stmt_beds);
                        $beds_data = mysqli_fetch_all($result_beds, MYSQLI_ASSOC);
                        if (!empty($beds_data)) {
                             $response = ['success' => true, 'beds' => $beds_data];
                        } else {
                            $response = ['success' => true, 'beds' => [], 'message' => 'No available beds found for this term.'];
                        }
                    } else {
                        $response['message'] = 'Bed Query execution failed: ' . mysqli_stmt_error($stmt_beds);
                        error_log("AJAX manage_lease - get_available_beds_for_term SQL Error: " . mysqli_stmt_error($stmt_beds));
                    }
                    mysqli_stmt_close($stmt_beds);
                } else {
                    $response['message'] = 'Bed Database prepare failed: ' . mysqli_error($conn);
                    error_log("AJAX manage_lease - get_available_beds_for_term Prepare Error: " . mysqli_error($conn));
                }
            } else {
                $response['message'] = 'Missing or invalid year_sem_id for get_available_beds_for_term action.';
            }
            break;
        
        default:
            $response['message'] = 'Unknown AJAX action requested in manage_lease.php: ' . htmlspecialchars($_POST['action'] ?? 'Not set');
    }

    ob_end_clean(); 
    echo json_encode($response);
    exit; 
}
// --- END OF AJAX ACTION HANDLER ---

ob_start(); 
include 'header.php'; 

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['form_error'] = 'Invalid Tenant ID specified.';
    header('Location: tenants.php');
    exit;
}
$tenant_id = (int)$_GET['id'];

$rentStmt = $conn->prepare("SELECT monthly_rate FROM settings WHERE user_id = ?");
$rentStmt->bind_param('i', $_SESSION['user_id']);

if ($rentStmt->execute()) {
    $rentStmt->bind_result($base_rent_php_original);
    $rentStmt->fetch();
    $rentStmt->close();
} else {
    $base_rent_php_original = 1100; // Fallback
}
$page_load_base_rent_display = $base_rent_php_original; 

$tenant_info_php = null;
if ($conn) {
    $stmt_tenant = $conn->prepare("SELECT tenant_id, first_name, last_name FROM tenants WHERE tenant_id = ?");
    if ($stmt_tenant) {
        $stmt_tenant->bind_param("i", $tenant_id);
        $stmt_tenant->execute();
        $result_tenant = $stmt_tenant->get_result();
        $tenant_info_php = $result_tenant->fetch_assoc();
        $stmt_tenant->close();
    } else { 
        $_SESSION['form_error'] = ($_SESSION['form_error'] ?? '') . " Error preparing tenant fetch: " . $conn->error; 
    }
}

$contracts_history_php = [];
$current_contract_php = null;
if ($tenant_info_php && $conn) {
    $sql_contracts_history = "
        SELECT c.contract_id, c.contract_date, c.status, c.year_sem_id, c.witness1_name, c.witness2_name,
               c.termination_reason,
               ys_contract.sy_id as active_sy_id, ys_contract.semester_id as active_semester_id,
               sy.academic_year, s.semester_label AS sem_name,
               r.room_num, b.bed_num, b.deck_level
        FROM contracts c
        LEFT JOIN year_sem ys_contract ON c.year_sem_id = ys_contract.year_sem_id
        LEFT JOIN school_year sy ON ys_contract.sy_id = sy.sy_id
        LEFT JOIN semesters s ON ys_contract.semester_id = s.semester_id
        LEFT JOIN (
            SELECT bi_inner.tenant_id, bi_inner.year_sem_id, bi_inner.room_bed_id,
                   ROW_NUMBER() OVER(PARTITION BY bi_inner.tenant_id, bi_inner.year_sem_id ORDER BY bi_inner.date_boarded DESC, bi_inner.board_id DESC) as rn
            FROM board_info bi_inner WHERE bi_inner.tenant_id = ?
        ) bi_latest ON c.tenant_id = bi_latest.tenant_id AND c.year_sem_id = bi_latest.year_sem_id AND bi_latest.rn = 1
        LEFT JOIN room_beds rb ON bi_latest.room_bed_id = rb.room_bed_id
        LEFT JOIN rooms r ON rb.room_id = r.room_id
        LEFT JOIN beds b ON rb.bed_id = b.bed_id
        WHERE c.tenant_id = ? ORDER BY c.contract_date DESC, c.contract_id DESC ";

    $stmt_contracts = $conn->prepare($sql_contracts_history);
    if ($stmt_contracts) {
        $stmt_contracts->bind_param("ii", $tenant_id, $tenant_id);
        $stmt_contracts->execute(); 
        $result_contracts = $stmt_contracts->get_result();
        while ($row = $result_contracts->fetch_assoc()) { 
            $contracts_history_php[] = $row; 
        }
        $stmt_contracts->close();
    } else { 
        $_SESSION['form_error'] = ($_SESSION['form_error'] ?? '') . " Error preparing contracts history fetch: " . $conn->error;
    }

    if (!empty($contracts_history_php)) {
        foreach ($contracts_history_php as $contract_item) {
            if ($contract_item['status'] === 'Active') {
                $current_contract_php = $contract_item;
                break;
            }
        }
        if (!$current_contract_php) {
            $current_contract_php = $contracts_history_php[0];
        }
    }
}

if (!$tenant_info_php && empty($_SESSION['form_error'])) {
    $_SESSION['form_error'] = 'Tenant not found.';
    header('Location: tenants.php');
    exit;
}

$form_action_message = $_SESSION['form_message'] ?? '';
$form_action_error = $_SESSION['form_error'] ?? '';
unset($_SESSION['form_message'], $_SESSION['form_error']);

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && !isset($_POST['is_ajax_request'])) { 
    $action = $_POST['action'];
    $form_action_error = '';

    if ($action === 'terminate_contract') {
        // Termination logic (unchanged)
        $contract_id_terminate = isset($_POST['contract_id_terminate']) ? (int)$_POST['contract_id_terminate'] : 0;
        $termination_reason = trim($_POST['termination_reason'] ?? '');

        if ($contract_id_terminate <= 0) {
            $form_action_error = "Invalid contract ID for termination.";
        } else {
            $conn->begin_transaction();
            try {
                $stmt_terminate = $conn->prepare("UPDATE contracts SET status = 'Terminated', termination_reason = ? WHERE contract_id = ? AND tenant_id = ? AND status = 'Active'");
                if (!$stmt_terminate) {
                    throw new Exception("Prepare termination failed: " . $conn->error);
                }
                $stmt_terminate->bind_param("sii", $termination_reason, $contract_id_terminate, $tenant_id);
                if (!$stmt_terminate->execute()) {
                    throw new Exception("Failed to terminate contract: " . $stmt_terminate->error);
                }
                if ($stmt_terminate->affected_rows === 0) {
                    throw new Exception("No active contract found with ID $contract_id_terminate for this tenant.");
                }
                $stmt_terminate->close();

                $stmt_deact_appliances = $conn->prepare("UPDATE tenant_appliances SET status = 'Inactive' WHERE tenant_id = ? AND status = 'Active'");
                if (!$stmt_deact_appliances) {
                    throw new Exception("Prepare deactivate appliances failed: " . $conn->error);
                }
                $stmt_deact_appliances->bind_param("i", $tenant_id);
                $stmt_deact_appliances->execute();
                $stmt_deact_appliances->close();

                $conn->commit();
                $_SESSION['form_message'] = "Contract ID $contract_id_terminate successfully terminated.";
                header("Location: manage_lease.php?id=$tenant_id&status=terminated");
                exit;
            } catch (Exception $e) {
                $conn->rollback();
                $form_action_error = "Termination failed: " . $e->getMessage();
            }
        }
    }
}
?>
<link rel="stylesheet" href="path/to/your/fontawesome/css/all.min.css"> 
<style>
    .lease-management { max-width: 800px; margin: 20px auto; padding: 20px; background-color: #fff; border-radius: 8px; box-shadow: 0 0 10px rgba(0,0,0,0.1); color: #333; }
    .lease-section { margin-bottom: 25px; padding:15px; background-color:#f9f9f9; border:1px solid #ddd; border-radius:5px;}
    .lease-section h3, .lease-section h4 { font-size: 1.3em; margin-top:0; margin-bottom: 15px; color: #2c3e50; border-bottom:1px solid #eee; padding-bottom:10px;}
    .lease-section h4 { font-size: 1.1em; margin-bottom: 10px; color: #34495e; border-bottom: none;}
    .form-group { margin-bottom: 1rem; } 
    .form-group label { color: #555; display: block; margin-bottom: .3rem; font-weight: 500;}
    .form-control { width: 100%; padding: .5rem .75rem; font-size: 1rem; line-height: 1.5; color: #495057; background-color: #fff; background-clip: padding-box; border: 1px solid #ced4da; border-radius: .25rem; transition: border-color .15s ease-in-out,box-shadow .15s ease-in-out; box-sizing: border-box; }
    .form-control:disabled, .form-control[readonly] { background-color: #e9ecef; opacity: 1; }
    .form-row { display: flex; flex-wrap: wrap; margin-right: -10px; margin-left: -10px; }
    .form-row > .form-group { padding-right: 10px; padding-left: 10px; flex-basis: 0; flex-grow: 1; max-width: 100%; }
    .dl-horizontal dt { float: left; width: 180px; overflow: hidden; clear: left; text-align: right; text-overflow: ellipsis; white-space: nowrap; font-weight: bold; margin-bottom: 8px; padding-right:10px;}
    .dl-horizontal dd { margin-left: 190px; margin-bottom: 8px; }
    .status-badge { padding: 3px 10px; border-radius: 12px; color: white; font-size: 0.9em; text-transform: capitalize;}
    .status-badge.active { background-color: #28a745; }
    .status-badge.terminated { background-color: #dc3545; }
    .status-badge.expired { background-color: #6c757d; }
    .status-badge.superseded { background-color: #ffc107; color:#212529;}
    .bttn { display:inline-block; padding: 8px 15px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; color: white; font-size: 0.9em; margin-right: 5px; transition: background-color 0.2s ease-in-out; }
    .btn-success { background-color: #28a745; } .btn-success:hover{background-color:#218838;}
    .btn-danger { background-color: #dc3545; } .btn-danger:hover{background-color:#c82333;}
    .btn-print { background-color: #007bff; } .btn-print:hover{background-color:#0069d9;}
    .btn-secondary { background-color: #6c757d; color:white; } .btn-secondary:hover{background-color:#5a6268;}
    .btn-xs { padding: 5px 10px; font-size: 0.8em;}
    .alert { padding: 1rem; margin-bottom: 1rem; border: 1px solid transparent; border-radius: .25rem; }
    .alert-success { color: #0f5132; background-color: #d1e7dd; border-color: #badbcc; }
    .alert-danger { color: #842029; background-color: #f8d7da; border-color: #f5c2c7; }
    .alert-info { color: #052c65; background-color: #cfe2ff; border-color: #b6d4fe; }
</style>

<div class="container lease-management">
    <?php if ($tenant_info_php): ?>
        <h2>Manage Lease for <?= htmlspecialchars($tenant_info_php['first_name'] . ' ' . $tenant_info_php['last_name']) ?></h2>
        <p style="margin-bottom:20px;">Tenant ID: <?= $tenant_id ?></p>
    <?php else: ?>
        <h2>Manage Lease</h2>
    <?php endif; ?>

    <?php if (!empty($form_action_message)): ?>
        <p class="alert alert-success"><?php echo htmlspecialchars($form_action_message); ?></p>
    <?php endif; ?>
    <?php if (!empty($form_action_error)): ?>
        <p class="alert alert-danger"><?php echo $form_action_error; ?></p>
    <?php endif; ?>

    <?php if (isset($_GET['status'])): ?>
        <?php if ($_GET['status'] == 'terminated'): ?>
            <p class="alert alert-info">The previous contract was terminated.</p>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($tenant_info_php): ?>
        <?php if ($current_contract_php): ?>
        <div class="lease-section current-lease">
            <h3>Current/Latest Contract Details (ID: <?= $current_contract_php['contract_id'] ?>)</h3>
            <dl class="dl-horizontal">
                <dt>Contract Date:</dt><dd><?= htmlspecialchars(date('F j, Y', strtotime($current_contract_php['contract_date']))) ?></dd>
                <dt>Status:</dt><dd><span class="status-badge <?= strtolower(htmlspecialchars($current_contract_php['status'])) ?>"><?= htmlspecialchars(ucfirst($current_contract_php['status'])) ?></span></dd>
                <dt>School Year:</dt><dd><?= htmlspecialchars($current_contract_php['academic_year'] ?? 'N/A') ?></dd>
                <dt>Semester:</dt><dd><?= htmlspecialchars($current_contract_php['sem_name'] ?? 'N/A') ?></dd>
                <?php if (!empty($current_contract_php['room_num'])): ?>
                     <dt>Boarding At:</dt><dd>Room <?= htmlspecialchars($current_contract_php['room_num']) ?>, Bed <?= htmlspecialchars($current_contract_php['bed_num']) ?> (<?= htmlspecialchars($current_contract_php['deck_level']) ?>)</dd>
                <?php else: ?>
                    <dt>Boarding At:</dt><dd>N/A</dd>
                <?php endif; ?>
                <dt>Witness 1:</dt><dd><?= htmlspecialchars($current_contract_php['witness1_name']) ?></dd>
                <dt>Witness 2:</dt><dd><?= htmlspecialchars($current_contract_php['witness2_name']) ?></dd>
                <?php if (isset($current_contract_php['termination_reason']) && !empty($current_contract_php['termination_reason'])): ?>
                    <dt>Termination Reason:</dt><dd><?= nl2br(htmlspecialchars($current_contract_php['termination_reason'])) ?></dd>
                <?php endif; ?>
            </dl>
            <div style="margin-top:15px;">
                <button class="bttn btn-print" onclick="window.open('print_contract.php?tenant_id=<?= $tenant_id ?>&contract_id=<?= $current_contract_php['contract_id'] ?>', '_blank')"><i class="fas fa-print"></i> Print This Contract</button>
            </div>
        </div>

        <?php if ($current_contract_php && $current_contract_php['status'] === 'Active'): ?>
        <div class="lease-section terminate-lease">
            <h3>Terminate Current Active Contract (ID: <?= $current_contract_php['contract_id'] ?>)</h3>
            <form action="manage_lease.php?id=<?= $tenant_id ?>" method="POST">
                <input type="hidden" name="action" value="terminate_contract">
                <input type="hidden" name="contract_id_terminate" value="<?= $current_contract_php['contract_id'] ?>">
                <div class="form-group">
                    <label for="termination_reason">Reason for Termination (Optional):</label>
                    <textarea class="form-control" id="termination_reason" name="termination_reason" rows="3" placeholder="Enter reason here..."></textarea>
                </div>
                <button type="submit" class="bttn btn-danger" onclick="return confirm('Are you sure you want to terminate this contract? This action cannot be undone easily.')"><i class="fas fa-times-circle"></i> Terminate Contract</button>
            </form>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <div class="lease-section contract-history">
            <h3>Contract History</h3>
            <?php if (count($contracts_history_php) > 0): ?>
                <table class="table" style="width:100%; border-collapse: collapse; margin-top:10px;">
                    <thead><tr style="background-color:#f2f2f2; text-align:left;">
                        <th style="padding:8px;">ID</th><th style="padding:8px;">Date</th><th style="padding:8px;">Status</th>
                        <th style="padding:8px;">Period</th><th style="padding:8px;">Room/Bed</th><th style="padding:8px;">Actions</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach($contracts_history_php as $ch_item): ?>
                        <tr>
                            <td style="padding:8px; border-bottom:1px solid #eee;"><?= $ch_item['contract_id'] ?></td>
                            <td style="padding:8px; border-bottom:1px solid #eee;"><?= date('M j, Y', strtotime($ch_item['contract_date'])) ?></td>
                            <td style="padding:8px; border-bottom:1px solid #eee;"><span class="status-badge <?= strtolower(htmlspecialchars($ch_item['status'])) ?>"><?= ucfirst(htmlspecialchars($ch_item['status'])) ?></span></td>
                            <td style="padding:8px; border-bottom:1px solid #eee;"><?= htmlspecialchars($ch_item['academic_year'] ?? 'N/A') ?> (<?= htmlspecialchars($ch_item['sem_name'] ?? 'N/A') ?>)</td>
                            <td style="padding:8px; border-bottom:1px solid #eee;"><?php echo ($ch_item['room_num'] && $ch_item['bed_num']) ? "Rm ".htmlspecialchars($ch_item['room_num'])." Bed ".htmlspecialchars($ch_item['bed_num']) : "N/A"; ?></td>
                            <td style="padding:8px; border-bottom:1px solid #eee;">
                                <button class="bttn btn-xs btn-print" onclick="window.open('print_contract.php?tenant_id=<?= $tenant_id ?>&contract_id=<?= $ch_item['contract_id'] ?>', '_blank')"><i class="fas fa-print"></i></button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?> 
                <p>No contract history found.</p> 
            <?php endif; ?>
        </div>
        <div style="margin-top: 30px; text-align: center;">
            <a href="tenant_profile.php?id=<?= $tenant_id ?>" class="bttn btn-secondary"><i class="fas fa-user-circle"></i> View Profile</a>
            <a href="tenants.php" class="bttn btn-secondary"><i class="fas fa-list"></i> Back to Tenant List</a>
        </div>
    <?php endif; ?>
</div>

<?php
ob_end_flush();
include 'footer.php';
?>