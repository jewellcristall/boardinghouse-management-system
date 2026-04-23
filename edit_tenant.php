<?php
// edit_tenant.php
error_reporting(E_ALL);
ini_set('display_errors', 1); // Set to 0 for production

include 'header.php'; // Should start session and include connection.php

// --- Initialize Variables ---
$tenant_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$tenantData = null; // Will hold data for the form (either from DB or POST on error)
$error_message_display = ''; // For displaying errors to the user
$page_title = "Edit Tenant Details"; // Default page title

// --- Fetch Current Tenant Data for the Form (if not a POST request with validation errors) ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $tenant_id > 0) {
    $stmt = $conn->prepare("SELECT tenant_id, last_name, first_name, middle_name, birthday, address, gender, mobile_num, email FROM tenants WHERE tenant_id = ?");
    if ($stmt) {
        $stmt->bind_param("i", $tenant_id);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            if ($result->num_rows === 1) {
                $tenantData = $result->fetch_assoc();
                $page_title = "Edit: " . htmlspecialchars($tenantData['first_name'] . ' ' . $tenantData['last_name']);
            } else {
                // Tenant not found, set error and clear data
                $_SESSION['profile_error'] = "Tenant with ID " . htmlspecialchars($tenant_id) . " not found. Cannot edit.";
                header("Location: tenants.php"); // Redirect to tenant list if tenant doesn't exist
                exit;
            }
        } else {
            $error_message_display = "Error executing query: " . $stmt->error;
            error_log("DB Execute Error (Fetch tenant for edit): " . $stmt->error);
        }
        $stmt->close();
    } else {
        $error_message_display = "Database error preparing statement: " . $conn->error;
        error_log("DB Prepare Error (Fetch tenant for edit): " . $conn->error);
    }
} elseif ($_SERVER['REQUEST_METHOD'] !== 'POST' && $tenant_id <= 0) {
    $_SESSION['profile_error'] = "Invalid Tenant ID provided for editing.";
    header("Location: tenants.php"); // Redirect if no valid ID on GET
    exit;
}


// --- Handle Form Submission (Update Logic) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted_tenant_id = isset($_POST['tenant_id']) ? intval($_POST['tenant_id']) : 0;
    // Retrieve original tenant_id from GET for comparison, as POST might be tampered
    $original_tenant_id_from_url = isset($_GET['id']) ? intval($_GET['id']) : 0;


    // Security check: Ensure submitted ID matches the ID from GET parameter
    if ($submitted_tenant_id !== $original_tenant_id_from_url || $original_tenant_id_from_url <= 0) {
        $error_message_display = "Tenant ID mismatch or invalid ID. Update aborted.";
        // Repopulate form with POST data, but ensure the form action uses the original URL ID
        $tenantData = $_POST;
        $tenant_id = $original_tenant_id_from_url; // Use original ID for form action safety
    } else {
        $tenant_id = $original_tenant_id_from_url; // Use the validated ID from URL for processing

        // 1. Retrieve and sanitize submitted data (using trim and basic sanitization)
        $first_name = trim($_POST['first_name'] ?? '');
        $middle_name = trim($_POST['middle_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $birthday_str = trim($_POST['birthday'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $gender = trim($_POST['gender'] ?? '');
        $mobile_num_raw = trim($_POST['mobile_num'] ?? '');
        $mobile_num = preg_replace('/[^0-9+]/', '', $mobile_num_raw); // Allow digits and '+'
        $email = trim(filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL));


        // 2. **VALIDATE DATA**
        $errors = [];
        if (empty($first_name)) $errors[] = "First name is required.";
        elseif (strlen($first_name) > 100) $errors[] = "First name is too long (max 100 characters).";

        if (empty($last_name)) $errors[] = "Last name is required.";
        elseif (strlen($last_name) > 100) $errors[] = "Last name is too long (max 100 characters).";

        if (!empty($middle_name) && strlen($middle_name) > 100) $errors[] = "Middle name is too long (max 100 characters).";

        $birthday_sql_val = null;
        if (!empty($birthday_str)) {
            try {
                $birthday_obj = new DateTime($birthday_str);
                // Check if the created date matches the input string to catch invalid dates like "2023-02-30"
                if ($birthday_obj->format('Y-m-d') !== $birthday_str) {
                    throw new Exception("Invalid date components.");
                }
                $today = new DateTime();
                if ($birthday_obj > $today) {
                    $errors[] = "Birthday cannot be in the future.";
                } else {
                    $birthday_sql_val = $birthday_obj->format('Y-m-d');
                }
            } catch (Exception $e) {
                $errors[] = "Invalid birthday format or date (use YYYY-MM-DD).";
            }
        }

        if (empty($address)) $errors[] = "Address is required.";
        elseif (strlen($address) > 100) $errors[] = "Address is too long (max 100 characters).";

        $allowedGenders = ['male', 'female'];
        if (empty($gender)) {
            $errors[] = "Gender is required.";
        } elseif (!in_array(strtolower($gender), $allowedGenders)) {
            $errors[] = "Invalid gender selected.";
        }

        if (empty($mobile_num_raw)) { // Validate against raw input for presence
            $errors[] = "Mobile number is required.";
        } elseif (!preg_match('/^\+?[0-9]{10,15}$/', $mobile_num)) { // Allow optional '+' and typical lengths
            $errors[] = "Invalid mobile number format (e.g., +639171234567 or 09171234567).";
        }
        
        if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format.";
        } elseif (strlen($email) > 255) {
             $errors[] = "Email is too long (max 255 characters).";
        }


        if (empty($errors)) {
            // 3. Prepare UPDATE statement
            $updateStmt = $conn->prepare("UPDATE tenants SET
                first_name = ?, middle_name = ?, last_name = ?,
                birthday = ?, address = ?, gender = ?, mobile_num = ?, email = ?
                WHERE tenant_id = ?");

            if ($updateStmt) {
                $middle_name_sql = !empty($middle_name) ? $middle_name : null;
                $email_sql = !empty($email) ? $email : null;

                $updateStmt->bind_param("ssssssssi",
                    $first_name, $middle_name_sql, $last_name,
                    $birthday_sql_val,
                    $address, $gender, $mobile_num, $email_sql,
                    $tenant_id
                );

                if ($updateStmt->execute()) {
                    $_SESSION['profile_message'] = "Tenant details for <strong>" . htmlspecialchars($first_name . ' ' . $last_name) . "</strong> updated successfully!";
                    $updateStmt->close();
                    header("Location: tenant_profile.php?id=" . $tenant_id); // Redirect to profile page
                    exit;
                } else {
                    $error_message_display = "Error updating tenant: " . $updateStmt->error;
                    error_log("DB Execute Error (Update tenant): " . $updateStmt->error);
                }
                $updateStmt->close(); // Close statement even on execute error
            } else {
                 $error_message_display = "Database error preparing update statement: " . $conn->error;
                 error_log("DB Prepare Error (Update tenant): " . $conn->error);
            }
        } else {
            $error_message_display = "Please correct the following errors:<br>" . implode("<br>", array_map('htmlspecialchars', $errors));
        }
        // If errors occurred (validation or DB), repopulate $tenantData with submitted values
        $tenantData = $_POST;
        // Ensure tenant_id in $tenantData is the one from URL to prevent form action tampering
        $tenantData['tenant_id'] = $tenant_id;
        $page_title = "Edit: " . htmlspecialchars(($_POST['first_name'] ?? '') . ' ' . ($_POST['last_name'] ?? ''));
    }
}
?>

<div class="container edit-tenant-page">
    <div class="page-header">
        <h1><?php echo $page_title; ?></h1>
        <?php if ($tenant_id > 0): // Show cancel/back to profile only if we have a valid tenant context ?>
             <a href="tenant_profile.php?id=<?php echo htmlspecialchars($tenant_id); ?>" class="bttn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Profile</a>
        <?php else: ?>
            <a href="tenants.php" class="bttn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Tenant List</a>
        <?php endif; ?>
    </div>

    <?php if ($error_message_display): ?>
        <div class="alert alert-danger" role="alert"><?php echo $error_message_display; ?></div>
    <?php endif; ?>

    <?php if ($tenantData): ?>
        <form action="edit_tenant.php?id=<?php echo htmlspecialchars($tenant_id); ?>" method="POST" id="editTenantForm" novalidate>
            <input type="hidden" name="tenant_id" value="<?php echo htmlspecialchars($tenant_id); ?>">

            <fieldset>
                <legend><i class="fas fa-user-edit icon"></i> Personal Information</legend>
                <div class="form-row">
                    <div class="form-group col-md-4">
                        <label for="first_name">First Name <span class="required">*</span></label>
                        <input type="text" class="form-control" id="first_name" name="first_name" value="<?php echo htmlspecialchars($tenantData['first_name'] ?? ''); ?>" required maxlength="100">
                    </div>
                    <div class="form-group col-md-4">
                        <label for="middle_name">Middle Name</label>
                        <input type="text" class="form-control" id="middle_name" name="middle_name" value="<?php echo htmlspecialchars($tenantData['middle_name'] ?? ''); ?>" maxlength="100">
                    </div>
                    <div class="form-group col-md-4">
                        <label for="last_name">Last Name <span class="required">*</span></label>
                        <input type="text" class="form-control" id="last_name" name="last_name" value="<?php echo htmlspecialchars($tenantData['last_name'] ?? ''); ?>" required maxlength="100">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label for="birthday">Birthday</label>
                        <input type="date" class="form-control" id="birthday" name="birthday" value="<?php echo htmlspecialchars($tenantData['birthday'] ?? ''); ?>" >
                         <small class="form-text text-muted">Optional. Format: YYYY-MM-DD</small>
                    </div>
                     <div class="form-group col-md-6">
                        <label for="gender">Gender <span class="required">*</span></label>
                        <select id="gender" name="gender" class="form-control" required>
                            <option value="" disabled <?php echo empty($tenantData['gender'] ?? '') ? 'selected' : ''; ?>>Choose...</option>
                            <option value="male" <?php echo (isset($tenantData['gender']) && strtolower($tenantData['gender']) === 'male') ? 'selected' : ''; ?>>Male</option>
                            <option value="female" <?php echo (isset($tenantData['gender']) && strtolower($tenantData['gender']) === 'female') ? 'selected' : ''; ?>>Female</option>
                        </select>
                    </div>
                </div>
            </fieldset>

            <fieldset>
                 <legend><i class="fas fa-address-book icon"></i> Contact Information</legend>
                <div class="form-group">
                    <label for="address">Address <span class="required">*</span></label>
                    <input type="text" class="form-control" id="address" name="address" value="<?php echo htmlspecialchars($tenantData['address'] ?? ''); ?>" required maxlength="100">
                </div>
                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label for="mobile_num">Mobile Number <span class="required">*</span></label>
                        <input type="tel" class="form-control" id="mobile_num" name="mobile_num" value="<?php echo htmlspecialchars($tenantData['mobile_num'] ?? ''); ?>" required title="e.g., +639171234567 or 09171234567">
                         <small class="form-text text-muted">e.g., +639171234567 or 09171234567</small>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="email">Email Address</label>
                        <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($tenantData['email'] ?? ''); ?>" maxlength="255">
                        <small class="form-text text-muted">Optional.</small>
                    </div>
                </div>
            </fieldset>

            <hr style="border-color: #3a3a5a; margin: 30px 0;">
            <div class="form-actions">
                 <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Changes</button>
                 <a href="tenant_profile.php?id=<?php echo htmlspecialchars($tenant_id); ?>" class="btn btn-secondary"><i class="fas fa-times"></i> Cancel</a>
            </div>
        </form>
    <?php elseif (!$error_message_display && $tenant_id > 0): // This case should ideally be caught by redirect earlier ?>
        <div class="alert alert-warning">Tenant not found or an error occurred fetching data.</div>
    <?php endif; ?>

</div><!-- /.container -->

<?php include 'footer.php'; ?>

<style>
    /* MOVE ALL THIS CSS TO style.css */
    body{font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;background-color:#1A1A2E;color:#e0e0e0;margin:0;padding:0;line-height:1.6}
    .container{max-width:900px;margin:30px auto;padding:30px;background-color:#161625;border-radius:10px;box-shadow:0 6px 20px rgba(0,0,0,.25)}

    .edit-tenant-page .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 30px;
        padding-bottom: 15px;
        border-bottom: 1px solid #3a3a5a;
    }
    .edit-tenant-page .page-header h1 {
        margin: 0; color: #fff; font-size: 26px; font-weight: 600;
    }

    fieldset { border: 1px solid #3a3a5a; padding: 25px; margin-bottom: 30px; border-radius: 8px; background-color: #1F1F3A;}
    legend {
        padding: 0 15px; width: auto; font-size: 1.2em; color: #c5c5e0;
        font-weight: 600; margin-bottom: 20px; display: flex; align-items: center;
    }
    legend .icon { margin-right: 10px; color: #8367C7; }

    .form-row{display:flex;flex-wrap:wrap;margin-right:-10px;margin-left:-10px}
    .form-row > .col-md-4, .form-row > .col-md-6 {position:relative;width:100%;padding-right:10px;padding-left:10px; margin-bottom:1rem;} /* Add margin-bottom here */
    @media (min-width:768px){.col-md-4{flex:0 0 33.333333%;max-width:33.333333%}.col-md-6{flex:0 0 50%;max-width:50%}}
    
    .form-group{margin-bottom:0;} /* Remove default margin if .form-row handles it */
    .form-group:last-child {margin-bottom: 0;} /* No margin for last group in a row block */

    .form-control{display:block;width:100%;padding:.6rem 1rem;font-size:1rem;line-height:1.5;color:#e0e0e0;background-color:#1A1A2E;background-clip:padding-box;border:1px solid #3a3a5a;border-radius:.3rem;transition:border-color .15s ease-in-out,box-shadow .15s ease-in-out;box-sizing:border-box}
    .form-control:focus{color:#e0e0e0;background-color:#2a2a4a;border-color:#8367C7;outline:0;box-shadow:0 0 0 .2rem rgba(131,103,199,.25)}
    label{display:inline-block;margin-bottom:.5rem;font-weight:500; color: #b0b0d0; font-size: 0.9em;}
    
    .alert{position:relative;padding:.75rem 1.25rem;margin-bottom:1.5rem;border:1px solid transparent;border-radius:.3rem; font-size: 0.95em;}
    .alert-danger{color:#f8d7da;background-color:rgba(231,76,60,.25);border-color:rgba(231,76,60,.5)} /* Made alerts a bit more subtle */
    .alert-success{color:#d4edda;background-color:rgba(46,204,113,.25);border-color:rgba(46,204,113,.5)}
    .alert-warning{color:#856404;background-color:rgba(243,156,18,.25);border-color:rgba(243,156,18,.5)}
    
    .form-actions{margin-top:20px;display:flex;gap:12px; padding-top: 20px; border-top: 1px solid #3a3a5a;}
    .btn{padding:10px 20px;border-radius:6px;cursor:pointer;font-size:14px;font-weight:500;display:inline-flex;align-items:center;gap:8px;transition:all .3s ease;text-decoration:none;border:none; line-height: 1.4;}
    .btn i { margin-right: 5px;}
    .btn-primary{background-color:#8367C7;color:#fff}
    .btn-primary:hover{background-color:#6a4fab;transform:translateY(-1px); box-shadow:0 4px 10px rgba(131,103,199,.3);}
    .btn-secondary{background-color:#4A4A6A;color:#ccc}
    .btn-secondary:hover{background-color:#5A5A7A;color:#fff;transform:translateY(-1px)}
    .required { color: #e74c3c; margin-left: 3px; font-weight: bold;}
    .form-text.text-muted { font-size: 0.8em; color: #888 !important; display: block; margin-top: .25rem;}
    select.form-control {-webkit-appearance:none;appearance:none;background-image:url('data:image/svg+xml;charset=US-ASCII,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22292.4%22%20height%3D%22292.4%22%3E%3Cpath%20fill%3D%22%23888888%22%20d%3D%22M287%2069.4a17.6%2017.6%200%200%200-13-5.4H18.4c-5%200-9.3%201.8-12.9%205.4A17.6%2017.6%200%200%200%200%2082.2c0%205%201.8%209.3%205.4%2012.9l128%20127.9c3.6%203.6%207.8%205.4%2012.8%205.4s9.2-1.8%2012.8-5.4L287%2095c3.5-3.5%205.4-7.8%205.4-12.8%200-5-1.9-9.2-5.5-12.8z%22%2F%3E%3C%2Fsvg%3E');background-repeat:no-repeat;background-position:right .9rem center;background-size:.55em auto;padding-right:2.5rem}
    select.form-control option { background-color: #1F1F3A; color: #e0e0e0; }
</style>