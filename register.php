<?php
//register.php
ob_start(); // Start output buffering
error_reporting(E_ALL);
ini_set('display_errors', 0); // Disable displaying errors to prevent JSON corruption
ini_set('log_errors', 1); // Log errors instead

// Assuming header.php includes your mysqli_connect script and defines $conn
// Also assuming session_start() is in header.php
include 'header.php';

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

// --- AJAX ACTION HANDLER ---
if (isset($_POST['action'])) {
    header('Content-Type: application/json');
    $response = ['success' => false, 'message' => 'Invalid action'];

    // Clear any buffered output to prevent JSON corruption
    ob_clean();

    if (!$conn) {
        $response['message'] = 'Database connection failed: ' . mysqli_connect_error();
        echo json_encode($response);
        ob_end_flush();
        exit;
    }

    switch ($_POST['action']) {
        case 'get_year_sem_id':
            if (isset($_POST['sy_id']) && isset($_POST['semester_id'])) {
                $sy_id = (int)$_POST['sy_id'];
                $semester_id = (int)$_POST['semester_id'];

                // Validate inputs
                if ($sy_id <= 0 || $semester_id <= 0) {
                    $response['message'] = 'Invalid School Year or Semester ID.';
                    echo json_encode($response);
                    ob_end_flush();
                    exit;
                }

                $stmt = mysqli_prepare($conn, "SELECT year_sem_id FROM year_sem WHERE sy_id = ? AND semester_id = ?");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "ii", $sy_id, $semester_id);
                    if (mysqli_stmt_execute($stmt)) {
                        $result = mysqli_stmt_get_result($stmt);
                        $row = mysqli_fetch_assoc($result);
                        if ($row) {
                            $response = ['success' => true, 'year_sem_id' => $row['year_sem_id']];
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
            } else {
                $response['message'] = 'Missing School Year or Semester ID for get_year_sem_id action.';
            }
            break;

        case 'get_available_rooms':
    if (isset($_POST['floor_id']) && isset($_POST['year_sem_id']) && isset($_POST['room_type'])) {
        $floor_id = (int)$_POST['floor_id'];
        $year_sem_id = (int)$_POST['year_sem_id'];
        $room_type = $_POST['room_type'] === 'studio' ? 'Studio Type' : 'Bed Spacer';

        if ($floor_id <= 0 || $year_sem_id <= 0) {
            $response['message'] = 'Invalid Floor ID or Term ID.';
            echo json_encode($response);
            ob_end_flush();
            exit;
        }

        $stmt_check = mysqli_prepare($conn, "SELECT COUNT(*) as count FROM floors WHERE floor_id = ?");
        mysqli_stmt_bind_param($stmt_check, "i", $floor_id);
        mysqli_stmt_execute($stmt_check);
        $result_check = mysqli_stmt_get_result($stmt_check);
        $row_check = mysqli_fetch_assoc($result_check);
        mysqli_stmt_close($stmt_check);
        if ($row_check['count'] == 0) {
            $response['message'] = 'Floor does not exist.';
            echo json_encode($response);
            ob_end_flush();
            exit;
        }

        $sql = "SELECT r.room_id as id, r.room_num, r.room_type
                FROM rooms r
                JOIN room_beds rb ON r.room_id = rb.room_id
                LEFT JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id AND bi.year_sem_id = ?
                WHERE r.floor_id = ? AND r.room_type = ?
                GROUP BY r.room_id, r.room_num, r.room_type
                ORDER BY r.room_num";
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "iis", $year_sem_id, $floor_id, $room_type);
            if (mysqli_stmt_execute($stmt)) {
                $result = mysqli_stmt_get_result($stmt);
                $rooms = mysqli_fetch_all($result, MYSQLI_ASSOC);
                $response = [
                    'success' => !empty($rooms),
                    'rooms' => $rooms,
                    'message' => empty($rooms) ? 'No available rooms found for this floor and term.' : ''
                ];
            } else {
                $response['message'] = 'Query execution failed: ' . mysqli_stmt_error($stmt);
                error_log("get_available_rooms error: " . mysqli_stmt_error($stmt));
            }
            mysqli_stmt_close($stmt);
        } else {
            $response['message'] = 'Query preparation failed: ' . mysqli_error($conn);
            error_log("get_available_rooms prepare error: " . mysqli_error($conn));
        }
    } else {
        $response['message'] = 'Missing Floor ID, Term ID or Room Type.';
    }
    break;
        case 'get_available_beds':
            if (isset($_POST['room_id']) && isset($_POST['year_sem_id'])) {
                $room_id = (int)$_POST['room_id'];
                $year_sem_id = (int)$_POST['year_sem_id'];

                // Validate inputs
                if ($room_id <= 0 || $year_sem_id <= 0) {
                    $response['message'] = 'Invalid Room ID or Term ID.';
                    echo json_encode($response);
                    ob_end_flush();
                    exit;
                }

                // Verify room_id exists
                $stmt_check = mysqli_prepare($conn, "SELECT COUNT(*) as count FROM rooms WHERE room_id = ?");
                mysqli_stmt_bind_param($stmt_check, "i", $room_id);
                mysqli_stmt_execute($stmt_check);
                $result_check = mysqli_stmt_get_result($stmt_check);
                $row_check = mysqli_fetch_assoc($result_check);
                mysqli_stmt_close($stmt_check);
                if ($row_check['count'] == 0) {
                    $response['message'] = 'Room does not exist.';
                    echo json_encode($response);
                    ob_end_flush();
                    exit;
                }

                // Use LEFT JOIN instead of NOT IN
                $sql = "SELECT rb.room_bed_id, b.bed_num, b.deck_level
                        FROM room_beds rb
                        JOIN beds b ON rb.bed_id = b.bed_id
                        LEFT JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id AND bi.year_sem_id = ?
                        WHERE rb.room_id = ? AND bi.room_bed_id IS NULL
                        ORDER BY b.bed_num";
                $stmt = mysqli_prepare($conn, $sql);
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, "ii", $year_sem_id, $room_id);
                    if (mysqli_stmt_execute($stmt)) {
                        $result = mysqli_stmt_get_result($stmt);
                        $beds = mysqli_fetch_all($result, MYSQLI_ASSOC);
                        $response = [
                            'success' => !empty($beds),
                            'beds' => $beds,
                            'message' => empty($beds) ? 'No available beds found for this room and term.' : ''
                        ];
                    } else {
                        $response['message'] = 'Query execution failed: ' . mysqli_stmt_error($stmt);
                        error_log("get_available_beds error: " . mysqli_stmt_error($stmt));
                    }
                    mysqli_stmt_close($stmt);
                } else {
                    $response['message'] = 'Query preparation failed: ' . mysqli_error($conn);
                    error_log("get_available_beds prepare error: " . mysqli_error($conn));
                }
            } else {
                $response['message'] = 'Missing Room ID or Term ID.';
            }
            break;

        default:
            $response['message'] = 'Unknown AJAX action: ' . htmlspecialchars($_POST['action'] ?? 'Not set');
    }

    echo json_encode($response);
    ob_end_flush();
    exit;
}
// --- END OF AJAX ACTION HANDLER ---


// --- REGULAR PAGE LOAD LOGIC ---
$form_data = $_SESSION['form_data'] ?? [];
$errors = $_SESSION['errors'] ?? [];
unset($_SESSION['form_data']);
unset($_SESSION['errors']);

$show_print_modal = $_SESSION['show_print_modal'] ?? false;
$modal_tenant_id = $_SESSION['modal_tenant_id'] ?? null;
$modal_payment_id = $_SESSION['modal_payment_id'] ?? null;
if ($show_print_modal) {
    unset($_SESSION['show_print_modal'], $_SESSION['modal_tenant_id'], $_SESSION['modal_payment_id']);
}

$rentStmt = $conn->prepare("SELECT monthly_rate FROM settings WHERE user_id = ?");
$rentStmt->bind_param('i', $_SESSION['user_id']);

if ($rentStmt->execute()) {
    $rentStmt->bind_result($base_monthly_rent);
    $rentStmt->fetch(); // Now $base_monthly_rent contains the value
    $rentStmt->close();
} else {
    // Handle error if needed
    $base_monthly_rent = 1100; // or some default/fallback
}


// --- Fetch data for dropdowns using mysqli ---
$year_levels_enum = $schools = $all_courses_for_js = $all_majors_for_js = $all_school_years = $all_semesters_with_months = $floors_data = $all_appliances = [];

if ($conn) {
    $year_levels_enum = ['first year', 'second year', 'third year', 'fourth year'];

    $result_schools = mysqli_query($conn, "SELECT school_id, school_name FROM schools ORDER BY school_name");
    if ($result_schools) $schools = mysqli_fetch_all($result_schools, MYSQLI_ASSOC); else $errors['db_fetch_schools'] = "Error fetching schools: " . mysqli_error($conn);

    $result_courses = mysqli_query($conn, "SELECT course_id, course_name, school_id FROM courses ORDER BY course_name");
    if ($result_courses) $all_courses_for_js = mysqli_fetch_all($result_courses, MYSQLI_ASSOC); else $errors['db_fetch_courses'] = "Error fetching courses: " . mysqli_error($conn);

    $result_majors = mysqli_query($conn, "SELECT major_id, major_name, course_id FROM majors ORDER BY major_name");
    if ($result_majors) $all_majors_for_js = mysqli_fetch_all($result_majors, MYSQLI_ASSOC); else $errors['db_fetch_majors'] = "Error fetching majors: " . mysqli_error($conn);

    $result_sy = mysqli_query($conn, "SELECT sy_id, academic_year FROM school_year ORDER BY academic_year DESC");
    if ($result_sy) $all_school_years = mysqli_fetch_all($result_sy, MYSQLI_ASSOC); else $errors['db_fetch_sy'] = "Error fetching school years: " . mysqli_error($conn);

    $result_sem = mysqli_query($conn, "SELECT semester_id, semester_label FROM semesters ORDER BY semester_id");
    $all_semesters_raw = [];
    if ($result_sem) $all_semesters_raw = mysqli_fetch_all($result_sem, MYSQLI_ASSOC); else $errors['db_fetch_sem'] = "Error fetching semesters: " . mysqli_error($conn);

    $current_year_for_sem_calc = date('Y');
    $semester_definitions = [
        'First Semester'  => ['start_month_index' => 7, 'end_month_index' => 11, 'total_months' => 5],
        'Second Semester' => ['start_month_index' => 0, 'end_month_index' => 4,  'total_months' => 5],
        'Summer'          => ['start_month_index' => 5, 'end_month_index' => 6,  'total_months' => 2]
    ];
    foreach ($all_semesters_raw as $sem) {
        $def = $semester_definitions[$sem['semester_label']] ?? ['start_month_index' => 0, 'end_month_index' => 0, 'total_months' => 0];
        $months_in_sem_array = [];
        if ($def['total_months'] > 0) {
            $start_loop_month = $def['start_month_index'];
            $end_loop_month = $def['end_month_index'];
            if ($end_loop_month >= $start_loop_month) {
                for ($m_idx = $start_loop_month; $m_idx <= $end_loop_month; $m_idx++) {
                    $months_in_sem_array[] = ['value' => $m_idx, 'name' => date('F', mktime(0, 0, 0, $m_idx + 1, 1, $current_year_for_sem_calc))];
                }
            } else {
                for ($m_idx = $start_loop_month; $m_idx < 12; $m_idx++) { $months_in_sem_array[] = ['value' => $m_idx, 'name' => date('F', mktime(0, 0, 0, $m_idx + 1, 1, $current_year_for_sem_calc))]; }
                for ($m_idx = 0; $m_idx <= $end_loop_month; $m_idx++) { $months_in_sem_array[] = ['value' => $m_idx, 'name' => date('F', mktime(0, 0, 0, $m_idx + 1, 1, $current_year_for_sem_calc + 1))]; }
            }
        }
        $all_semesters_with_months[] = array_merge($sem, $def, ['months_array_for_js' => $months_in_sem_array]);
    }

    $result_floors = mysqli_query($conn, "SELECT floor_id, floor_num FROM floors ORDER BY floor_id");
    if ($result_floors) $floors_data = mysqli_fetch_all($result_floors, MYSQLI_ASSOC); else $errors['db_fetch_floors'] = "Error fetching floors: " . mysqli_error($conn);

    $result_appliances = mysqli_query($conn, "SELECT appliance_id, appliance_type, amount FROM appliances WHERE amount > 0.00 ORDER BY appliance_type");
    if ($result_appliances) $all_appliances = mysqli_fetch_all($result_appliances, MYSQLI_ASSOC); else $errors['db_fetch_appliances'] = "Error fetching appliances: " . mysqli_error($conn);

} else {
    $errors['db_connection'] = "Database connection is not available for fetching form data.";
}


// --- FORM SUBMISSION HANDLING (Full POST request for registration) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['action'])) {
    if (!$conn) {
        $_SESSION['errors'] = ['db_connection' => 'Database connection failed. Cannot process registration.'];
        $_SESSION['form_data'] = $_POST;
        header('Location: register.php');
        exit;
    }

    // --- Start Server-Side Validation (placeholder - implement thoroughly) ---
    if (empty(trim($_POST['first_name'] ?? ''))) $errors['first_name'] = "First name is required.";
    if (empty(trim($_POST['last_name'] ?? ''))) $errors['last_name'] = "Last name is required.";
    if (empty($_POST['gender'] ?? '')) $errors['gender'] = "Gender is required.";
    if (empty(trim($_POST['phone'] ?? ''))) $errors['phone'] = "Phone number is required.";
    // Add regex validation for phone: preg_match('/^(09\d{9}|(\+63|0)9\d{9})$/', $_POST['phone'])
    if (empty(trim($_POST['address'] ?? ''))) $errors['address'] = "Address is required.";
    if (!isset($_POST['is_student']) || ($_POST['is_student'] !== '0' && $_POST['is_student'] !== '1')) $errors['is_student'] = "Please specify if tenant is a student.";

    if (($_POST['is_student'] ?? '') === '1') {
        if (empty(trim($_POST['student_id'] ?? ''))) $errors['student_id'] = "Student ID is required.";
        if (empty($_POST['year_level'] ?? '')) $errors['year_level'] = "Year level is required.";
        if (empty($_POST['school_id'] ?? '')) $errors['school_id'] = "School is required.";
        if (empty($_POST['course_id'] ?? '')) $errors['course_id'] = "Course is required.";
    }
    if (empty(trim($_POST['contact_person'] ?? ''))) $errors['contact_person'] = "Emergency contact person is required.";
    if (empty(trim($_POST['relationship'] ?? ''))) $errors['relationship'] = "Relationship to tenant is required.";
    if (empty(trim($_POST['emergency_phone'] ?? ''))) $errors['emergency_phone'] = "Emergency contact number is required.";

    if (empty($_POST['school_year_select'] ?? '')) $errors['school_year_select'] = "School year is required.";
    if (empty($_POST['semester_select'] ?? '')) $errors['semester_select'] = "Semester is required.";
    if (empty($_POST['month_to_board_select'] ?? '')) $errors['month_to_board_select'] = "Month to board is required.";
    if (empty($_POST['date_boarded'] ?? '')) $errors['date_boarded_hidden'] = "Boarding start date could not be determined (JS error?).";
    if (empty($_POST['num_of_months_stay'] ?? '') || !is_numeric($_POST['num_of_months_stay']) || (int)$_POST['num_of_months_stay'] < 1) $errors['num_of_months_stay_hidden'] = "Contractual stay duration is invalid or missing (JS error?).";
    if (empty($_POST['year_sem_id'] ?? '')) $errors['year_sem_id_hidden'] = "Academic term ID is missing (JS error?).";
    if (empty($_POST['floor_select_form'] ?? '')) $errors['floor_select_form'] = "Floor selection is required.";
    // room_select_form is the room_id, room_bed_id is the one to store
    if (empty($_POST['room_bed_id'] ?? '')) $errors['room_bed_id'] = "Bed selection is required."; // bed_select is named room_bed_id

    if (isset($_POST['appliances_selected']) && is_array($_POST['appliances_selected'])) {
        foreach (array_keys($_POST['appliances_selected']) as $app_id) {
            if (empty($_POST['appliance_duration'][$app_id] ?? '') || !is_numeric($_POST['appliance_duration'][$app_id]) || (int)$_POST['appliance_duration'][$app_id] < 1) {
                $errors['appliance_duration'][$app_id] = "Valid duration required for selected appliance.";
            }
        }
    }

    if (empty(trim($_POST['witness1_name'] ?? ''))) $errors['witness1_name'] = "Witness 1 name is required.";
    if (empty(trim($_POST['witness2_name'] ?? ''))) $errors['witness2_name'] = "Witness 2 name is required.";
    if (empty($_POST['contract_agree'] ?? '')) $errors['contract_agree'] = "You must agree to the terms.";

    if (empty($_POST['num_months_to_pay'] ?? '') || !is_numeric($_POST['num_months_to_pay']) || (int)$_POST['num_months_to_pay'] < 1) $errors['num_months_to_pay'] = "Number of months to pay is invalid.";
    if (empty($_POST['monthly_bill'] ?? '') || !is_numeric($_POST['monthly_bill'])) $errors['payment_calc'] = "Monthly bill calculation error (JS issue?).";
    $v_tender_amount = $_POST['tender_amount'] ?? '';
    if ($v_tender_amount === '' || !is_numeric($v_tender_amount) || (float)$v_tender_amount < 0) {
        $errors['tender_amount'] = "Valid tender amount is required.";
    } else {
        // Check if tender is less than total due (which JS calculates as monthly_bill * num_months_to_pay)
        $total_due_calc = (float)($_POST['monthly_bill'] ?? 0) * (int)($_POST['num_months_to_pay'] ?? 1);
        if ((float)$v_tender_amount < $total_due_calc) {
            $errors['tender_amount'] = "Tender amount cannot be less than the total due of ₱" . number_format($total_due_calc, 2);
        }
    }
    // --- End Server-Side Validation ---

    if (empty($errors)) {
        mysqli_begin_transaction($conn);
        $all_ok = true;
        $tenant_id = null;
        $payment_id = null;

        try {
            // 1. Insert into tenants
            $middle_name_val = !empty($_POST['middle_name']) ? $_POST['middle_name'] : null;
            $dob_val = !empty($_POST['dob']) ? $_POST['dob'] : null;
            $email_val = !empty($_POST['email']) ? $_POST['email'] : null;

            $stmt_tenant = mysqli_prepare($conn, "INSERT INTO tenants (first_name, last_name, middle_name, gender, birthday, address, mobile_num, email) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt_tenant, "ssssssss", $_POST['first_name'], $_POST['last_name'], $middle_name_val, $_POST['gender'], $dob_val, $_POST['address'], $_POST['phone'], $email_val);
            if (!mysqli_stmt_execute($stmt_tenant)) { $errors['db_insert_tenant'] = "Tenant: " . mysqli_stmt_error($stmt_tenant); $all_ok = false; }
            else { $tenant_id = mysqli_insert_id($conn); }
            mysqli_stmt_close($stmt_tenant);
            if (!$all_ok) throw new Exception("Tenant insert failed");

            // 2. Insert into students
            if ($all_ok && ($_POST['is_student'] ?? '') === '1') {
                $major_id_val = !empty($_POST['major_id']) ? $_POST['major_id'] : null;
                $stmt_student = mysqli_prepare($conn, "INSERT INTO students (student_id, year_level, tenant_id, school_id, course_id, major_id) VALUES (?, ?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt_student, "ssiiis", $_POST['student_id'], $_POST['year_level'], $tenant_id, $_POST['school_id'], $_POST['course_id'], $major_id_val);
                if (!mysqli_stmt_execute($stmt_student)) { $errors['db_insert_student'] = "Student: " . mysqli_stmt_error($stmt_student); $all_ok = false; }
                mysqli_stmt_close($stmt_student);
                if (!$all_ok) throw new Exception("Student insert failed");
            }

            // 3. Insert into guardians
            if ($all_ok) {
                $stmt_guardian = mysqli_prepare($conn, "INSERT INTO guardians (guardian_name, relationship, mobile_num, tenant_id) VALUES (?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt_guardian, "sssi", $_POST['contact_person'], $_POST['relationship'], $_POST['emergency_phone'], $tenant_id);
                if (!mysqli_stmt_execute($stmt_guardian)) { $errors['db_insert_guardian'] = "Guardian: " . mysqli_stmt_error($stmt_guardian); $all_ok = false; }
                mysqli_stmt_close($stmt_guardian);
                if (!$all_ok) throw new Exception("Guardian insert failed");
            }

            // 4. Insert into board_info
            if ($all_ok) {
                $stmt_board_info = mysqli_prepare($conn, "INSERT INTO board_info (date_boarded, tenant_id, room_bed_id, year_sem_id, num_of_months_stay) VALUES (?, ?, ?, ?, ?)");
                mysqli_stmt_bind_param($stmt_board_info, "siiii", $_POST['date_boarded'], $tenant_id, $_POST['room_bed_id'], $_POST['year_sem_id'], $_POST['num_of_months_stay']);
                if (!mysqli_stmt_execute($stmt_board_info)) { $errors['db_insert_board_info'] = "Board Info: " . mysqli_stmt_error($stmt_board_info); $all_ok = false; }
                mysqli_stmt_close($stmt_board_info);
                if (!$all_ok) throw new Exception("Board info insert failed");
            }

            // 5. Insert into tenant_appliances
            if ($all_ok && isset($_POST['appliances_selected']) && is_array($_POST['appliances_selected'])) {
                $stmt_tenant_app = mysqli_prepare($conn, "INSERT INTO tenant_appliances (tenant_id, appliance_id, date_added, intended_duration_months, status) VALUES (?, ?, CURDATE(), ?, 'Active')");
                foreach (array_keys($_POST['appliances_selected']) as $app_id_key) {
                    $duration = (int)($_POST['appliance_duration'][$app_id_key] ?? 1);
                    mysqli_stmt_bind_param($stmt_tenant_app, "iii", $tenant_id, $app_id_key, $duration); // duration is int
                    if (!mysqli_stmt_execute($stmt_tenant_app)) { $errors['db_insert_tenant_app'] = "Appliance $app_id_key: " . mysqli_stmt_error($stmt_tenant_app); $all_ok = false; break; }
                }
                mysqli_stmt_close($stmt_tenant_app);
                if (!$all_ok) throw new Exception("Tenant appliance insert failed");
            }

            // 6. Insert into contracts
            if ($all_ok) {
                $stmt_contract = mysqli_prepare($conn, "INSERT INTO contracts (tenant_id, contract_date, witness1_name, witness2_name, status, year_sem_id) VALUES (?, ?, ?, ?, 'Active', ?)");
                mysqli_stmt_bind_param($stmt_contract, "isssi", $tenant_id, $_POST['contract_date'], $_POST['witness1_name'], $_POST['witness2_name'], $_POST['year_sem_id']);
                if (!mysqli_stmt_execute($stmt_contract)) { $errors['db_insert_contract'] = "Contract: " . mysqli_stmt_error($stmt_contract); $all_ok = false; }
                mysqli_stmt_close($stmt_contract);
                if (!$all_ok) throw new Exception("Contract insert failed");
            }

            // 7. Insert into payment
            if ($all_ok) {
                $monthly_bill_val = (float)$_POST['monthly_bill'];
                $num_months_val = (int)$_POST['num_months_to_pay'];
                $total_due_val = (float)$_POST['total_due'];
                $tender_amount_val = (float)$_POST['tender_amount'];

                $change_val = $tender_amount_val - $total_due_val;
                if ($change_val < 0) {
                   $change_val = 0;
                }
                
                $stmt_payment = mysqli_prepare($conn, "INSERT INTO payment (mode_of_payment, monthly_bill, num_of_months, total_payment, tender, payment_change, tenant_id, payment_date) VALUES ('cash', ?, ?,?,?, ?, ?, NOW())");    
                mysqli_stmt_bind_param($stmt_payment, "dddddi", $monthly_bill_val, $num_months_val, $total_due_val, $tender_amount_val, $change_val, $tenant_id);
                if (!mysqli_stmt_execute($stmt_payment)) { $errors['db_insert_payment'] = "Payment: " . mysqli_stmt_error($stmt_payment); $all_ok = false; }
                else { $payment_id = mysqli_insert_id($conn); }
                mysqli_stmt_close($stmt_payment);
                if (!$all_ok) throw new Exception("Payment insert failed");
            }

            if ($all_ok) {
                mysqli_commit($conn);
                $_SESSION['show_print_modal'] = true;
                $_SESSION['modal_tenant_id'] = $tenant_id;
                $_SESSION['modal_payment_id'] = $payment_id;
                $_SESSION['success_message'] = "Tenant registered successfully!";
                unset($_SESSION['form_data'], $_SESSION['errors']); // Clear only on full success
                header('Location: register.php');
                exit;
            } else {
                throw new Exception("One or more database operations failed during registration (already logged).");
            }

        } catch (Exception $e) {
            mysqli_rollback($conn);
            // Errors should have been added to $errors array by the failing operations
            // If not, this general message will be used.
            if (empty($errors)) { // Should not happen if $all_ok was false
                 $errors['transaction_error'] = "Registration process failed: " . $e->getMessage();
            }
            $_SESSION['errors'] = $errors;
            $_SESSION['form_data'] = $_POST;
            header('Location: register.php');
            exit;
        }
    } else { // Initial server-side validation failed
        $_SESSION['errors'] = $errors;
        $_SESSION['form_data'] = $_POST;
        header('Location: register.php');
        exit;
    }
}
// --- END OF FORM SUBMISSION HANDLING ---

?>

<link rel="stylesheet" href="register.css" />
  <?php if (!empty($errors)): ?>
    <div class="alert alert-danger">
      <strong>Please correct the following errors:</strong><br>
      <?php foreach ($errors as $error_key => $error_message): ?>
        - <?php echo htmlspecialchars(is_array($error_message) ? implode(', ', $error_message) : $error_message); ?><br>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?php if (isset($_SESSION['success_message'])): ?>
    <div class="alert alert-success">
        <?php echo htmlspecialchars($_SESSION['success_message']); unset($_SESSION['success_message']); ?>
    </div>
  <?php endif; ?>

  <h2>Tenant Registration Form</h2>
  <div class="tabs">
    <div class="tab active" data-tab="personal"><i class="fas fa-user"></i> Personal</div>
    <div class="tab <?= (htmlspecialchars($form_data['is_student'] ?? '1') === '0') ? 'disabled' : '' ?>" data-tab="education"><i class="fas fa-graduation-cap"></i> Education</div>
    <div class="tab" data-tab="emergency"><i class="fas fa-phone-alt"></i> Emergency</div>
    <div class="tab" data-tab="board"><i class="fas fa-building"></i> Board Info</div>
    <div class="tab" data-tab="contract"><i class="fas fa-file-signature"></i> Contract</div>
    <div class="tab" data-tab="payment"><i class="fas fa-money-bill-wave"></i> Payment</div>
  </div>

  <form action="register.php" method="POST" id="registrationForm" novalidate>
    <input type="hidden" id="year_sem_id_hidden" name="year_sem_id" value="<?= htmlspecialchars($form_data['year_sem_id'] ?? '') ?>">
    <!-- PERSONAL TAB -->
    <div class="tab-content active" id="personal">
      <h4>Personal Information</h4>
      <div class="form-row">
        <div class="form-group col-md-6">
          <label for="first-name">First Name <span class="required-asterisk">*</span></label>
          <input type="text" id="first-name" name="first_name" value="<?= htmlspecialchars($form_data['first_name'] ?? '') ?>" required class="<?= isset($errors['first_name']) ? 'invalid' : '' ?>">
        </div>
        <div class="form-group col-md-6">
          <label for="last-name">Last Name <span class="required-asterisk">*</span></label>
          <input type="text" id="last-name" name="last_name" value="<?= htmlspecialchars($form_data['last_name'] ?? '') ?>" required class="<?= isset($errors['last_name']) ? 'invalid' : '' ?>">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group col-md-6">
            <label for="middle-name">Middle Name (Optional)</label>
            <input type="text" id="middle-name" name="middle_name" value="<?= htmlspecialchars($form_data['middle_name'] ?? '') ?>">
        </div>
        <div class="form-group col-md-6">
            <label for="gender">Gender <span class="required-asterisk">*</span></label>
            <select id="gender" name="gender" required class="<?= isset($errors['gender']) ? 'invalid' : '' ?>">
                <option value="" <?= (($form_data['gender'] ?? '') == '') ? 'selected' : '' ?> disabled>Select Gender</option>
                <option value="male" <?= (($form_data['gender'] ?? '') == 'male') ? 'selected' : '' ?>>Male</option>
                <option value="female" <?= (($form_data['gender'] ?? '') == 'female') ? 'selected' : '' ?>>Female</option>
            </select>
        </div>
      </div>
      <div class="form-row">
        <div class="form-group col-md-6">
            <label for="dob">Date of Birth</label>
            <input type="date" id="dob" name="dob" value="<?= htmlspecialchars($form_data['dob'] ?? '') ?>" max="<?php echo date('Y-m-d'); ?>" class="<?= isset($errors['dob']) ? 'invalid' : '' ?>">
        </div>
        <div class="form-group col-md-6">
            <label for="email">Email Address</label>
            <input type="email" id="email" name="email" value="<?= htmlspecialchars($form_data['email'] ?? '') ?>" placeholder="e.g. example@gmail.com" class="<?= isset($errors['email']) ? 'invalid' : '' ?>">
        </div>
      </div>
      <div class="form-row">
        <div class="form-group col-md-6">
            <label for="phone">Phone Number <span class="required-asterisk">*</span></label>
            <input type="tel" id="phone" name="phone" value="<?= htmlspecialchars($form_data['phone'] ?? '') ?>" required placeholder="e.g. 09123456789 or +639123456789" pattern="^(09\d{9}|(\+63|0)9\d{9})$" class="<?= isset($errors['phone']) ? 'invalid' : '' ?>">
        </div>
         <div class="form-group col-md-6">
            <label for="address">Current Address <span class="required-asterisk">*</span></label>
            <input type="text" id="address" name="address" value="<?= htmlspecialchars($form_data['address'] ?? '') ?>" required placeholder="Barangay, Town/City, Province" class="<?= isset($errors['address']) ? 'invalid' : '' ?>">
        </div>
      </div>
      <div class="form-group full-width <?= isset($errors['is_student']) ? 'invalid-radio-group' : '' ?>">
        <label>Are you a student? <span class="required-asterisk">*</span></label>
        <div class="radio-group">
          <label class="radio-label">
            <input type="radio" name="is_student" value="1" required
                   <?= (!isset($form_data['is_student']) || ($form_data['is_student'] ?? '') == '1' || ($form_data['is_student'] ?? '') == '') ? 'checked' : '' ?>> Yes
          </label>
          <label class="radio-label">
            <input type="radio" name="is_student" value="0"
                   <?= (isset($form_data['is_student']) && ($form_data['is_student'] ?? '') == '0') ? 'checked' : '' ?>> No
          </label>
        </div>
      </div>
      <div class="btns">
        <button type="button" class="next nav-btn"><i class="fas fa-arrow-right"></i> Next</button>
      </div>
    </div>

    <!-- EDUCATION TAB -->
    <div class="tab-content" id="education">
      <h4>Education Information <span class="conditional-text">(Required if Student)</span></h4>
      <div class="form-row">
        <div class="form-group col-md-6">
          <label for="student_id">Student ID Number</label>
          <input type="text" id="student_id" name="student_id" value="<?= htmlspecialchars($form_data['student_id'] ?? '') ?>" placeholder="e.g. 2320006-1" class="<?= isset($errors['student_id']) ? 'invalid' : '' ?>">
        </div>
        <div class="form-group col-md-6">
          <label for="year_level">Year Level</label>
          <select id="year_level" name="year_level" class="<?= isset($errors['year_level']) ? 'invalid' : '' ?>">
            <option value="" <?= (($form_data['year_level'] ?? '') == '') ? 'selected' : '' ?> disabled>Select Year Level</option>
            <?php foreach ($year_levels_enum as $level): ?>
            <option value="<?= $level ?>" <?= (($form_data['year_level'] ?? '') == $level) ? 'selected' : '' ?>><?= ucfirst($level) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="form-group full-width">
        <label for="school_id">School</label>
        <select id="school_id" name="school_id" class="<?= isset($errors['school_id']) ? 'invalid' : '' ?>">
          <option value="" <?= (($form_data['school_id'] ?? '') == '') ? 'selected' : '' ?> disabled>Select School</option>
          <?php foreach ($schools as $school): ?>
            <option value="<?= $school['school_id'] ?>"
              <?= (($form_data['school_id'] ?? '') == $school['school_id']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($school['school_name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group full-width">
        <label for="course_id">Course</label>
        <select id="course_id" name="course_id" disabled class="<?= isset($errors['course_id']) ? 'invalid' : '' ?>">
          <option value="">Select School First</option>
          <?php if(isset($form_data['course_id']) && isset($form_data['school_id'])): ?>
            <?php foreach ($all_courses_for_js as $course_item): ?>
                <?php if ($course_item['school_id'] == ($form_data['school_id'] ?? '')): ?>
                <option value="<?= $course_item['course_id'] ?>" data-school="<?= $course_item['school_id'] ?>" <?= ($course_item['course_id'] == ($form_data['course_id'] ?? '')) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($course_item['course_name']) ?>
                </option>
                <?php endif; ?>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>
      </div>
      <div class="form-group full-width">
        <label for="major_id">Major (if applicable)</label>
        <select id="major_id" name="major_id" disabled class="<?= isset($errors['major_id']) ? 'invalid' : '' ?>">
          <option value="">Select Course First</option>
           <?php if(isset($form_data['major_id']) && isset($form_data['course_id'])): ?>
            <?php foreach ($all_majors_for_js as $major_item): ?>
                <?php if ($major_item['course_id'] == ($form_data['course_id'] ?? '')): ?>
                <option value="<?= $major_item['major_id'] ?>" data-course="<?= $major_item['course_id'] ?>" <?= ($major_item['major_id'] == ($form_data['major_id'] ?? '')) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($major_item['major_name']) ?>
                </option>
                <?php endif; ?>
            <?php endforeach; ?>
          <?php endif; ?>
        </select>
      </div>
      <div class="btns">
        <button type="button" class="prev nav-btn"><i class="fas fa-arrow-left"></i> Previous</button>
        <button type="button" class="next nav-btn"><i class="fas fa-arrow-right"></i> Next</button>
      </div>
    </div>

    <!-- EMERGENCY -->
    <div class="tab-content" id="emergency">
      <h4>Emergency Contact Information</h4>
      <div class="form-group full-width">
        <label for="contact-person">Contact Person Name <span class="required-asterisk">*</span></label>
        <input type="text" id="contact-person" name="contact_person" value="<?= htmlspecialchars($form_data['contact_person'] ?? '') ?>" required class="<?= isset($errors['contact_person']) ? 'invalid' : '' ?>">
      </div>
      <div class="form-row">
        <div class="form-group col-md-6">
            <label for="relationship">Relationship to Tenant <span class="required-asterisk">*</span></label>
            <input type="text" id="relationship" name="relationship" value="<?= htmlspecialchars($form_data['relationship'] ?? '') ?>" required class="<?= isset($errors['relationship']) ? 'invalid' : '' ?>">
        </div>
        <div class="form-group col-md-6">
            <label for="emergency-phone">Emergency Contact Number <span class="required-asterisk">*</span></label>
            <input type="tel" id="emergency-phone" name="emergency_phone" value="<?= htmlspecialchars($form_data['emergency_phone'] ?? '') ?>" required placeholder="e.g. 09123456789" pattern="^(09\d{9}|(\+63|0)9\d{9})$" class="<?= isset($errors['emergency_phone']) ? 'invalid' : '' ?>">
        </div>
      </div>
      <div class="btns">
        <button type="button" class="prev nav-btn"><i class="fas fa-arrow-left"></i> Previous</button>
        <button type="button" class="next nav-btn"><i class="fas fa-arrow-right"></i> Next</button>
      </div>
    </div>

   <!-- BOARD INFO TAB -->
    <div class="tab-content" id="board">
        <h4>Boarding Information</h4>
         <?php if (isset($errors['year_sem_id_hidden'])): ?><p class="text-danger small"><?= htmlspecialchars($errors['year_sem_id_hidden']) ?></p><?php endif; ?>
        <div class="form-row">
            <div class="form-group col-md-6">
                <label for="school_year_select">School Year <span class="required-asterisk">*</span></label>
                <select id="school_year_select" name="school_year_select" required class="<?= isset($errors['school_year_select']) || isset($errors['year_sem_id_hidden']) ? 'invalid' : '' ?>">
                    <option value="" <?= (($form_data['school_year_select'] ?? '') == '') ? 'selected' : '' ?> disabled>Select School Year</option>
                    <?php foreach ($all_school_years as $sy): ?>
                    <option value="<?= $sy['sy_id'] ?>" <?= (($form_data['school_year_select'] ?? '') == $sy['sy_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($sy['academic_year']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group col-md-6">
                <label for="semester_select">Semester <span class="required-asterisk">*</span></label>
                <select id="semester_select" name="semester_select" required class="<?= isset($errors['semester_select']) || isset($errors['year_sem_id_hidden']) ? 'invalid' : '' ?>">
                    <option value="" data-startmonth="0" data-endmonth="0" data-totalmonths="0" data-label="N/A" data-monthsarray="[]" <?= (($form_data['semester_select'] ?? '') == '') ? 'selected' : '' ?> disabled>Select Semester</option>
                    <?php foreach ($all_semesters_with_months as $sem_detail): ?>
                    <option value="<?= $sem_detail['semester_id'] ?>"
                            data-startmonth="<?= $sem_detail['start_month_index'] ?>"
                            data-endmonth="<?= $sem_detail['end_month_index'] ?>"
                            data-totalmonths="<?= $sem_detail['total_months'] ?>"
                            data-monthsarray="<?= htmlspecialchars(json_encode($sem_detail['months_array_for_js'])) ?>"
                            data-label="<?= htmlspecialchars($sem_detail['semester_label']) ?>"
                            <?= (($form_data['semester_select'] ?? '') == $sem_detail['semester_id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($sem_detail['semester_label']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
         <?php if (isset($errors['date_boarded_hidden'])): ?><p class="text-danger small"><?= htmlspecialchars($errors['date_boarded_hidden']) ?></p><?php endif; ?>
         <?php if (isset($errors['num_of_months_stay_hidden'])): ?><p class="text-danger small"><?= htmlspecialchars($errors['num_of_months_stay_hidden']) ?></p><?php endif; ?>
        <div class="form-row">
            <div class="form-group col-md-6">
                <label for="month_to_board_select">Month to Board <span class="required-asterisk">*</span></label>
                <select id="month_to_board_select" name="month_to_board_select" required disabled class="<?= isset($errors['month_to_board_select']) || isset($errors['date_boarded_hidden']) ? 'invalid' : '' ?>">
                    <option value="">Select School Year & Semester First</option>
                </select>
                <input type="hidden" id="date_boarded_hidden" name="date_boarded" value="<?= htmlspecialchars($form_data['date_boarded'] ?? '') ?>">
            </div>
            <div class="form-group col-md-6">
                <label>Contractual Stay Duration (Calculated):</label>
                <input type="text" id="contractual_stay_duration_display" value="Select term and start month" readonly class="readonly-display <?= isset($errors['num_of_months_stay_hidden']) ? 'invalid' : '' ?>">
                 <input type="hidden" id="num_of_months_stay_hidden" name="num_of_months_stay" value="<?= htmlspecialchars($form_data['num_of_months_stay'] ?? '0') ?>">
            </div>
        </div>

        <!-- Add this near the top of your HTML, before the room selection section -->
        <div class="form-group full-width">
            <label for="room_type_select">Room Type <span class="required-asterisk">*</span></label>
            <select id="room_type_select" name="room_type_select" required class="<?= isset($errors['room_type_select']) ? 'invalid' : '' ?>">
                <option value="" selected disabled>Select Room Type</option>
                <option value="studio" <?= (($form_data['room_type_select'] ?? '') == 'studio') ? 'selected' : '' ?>>Studio Type</option>
                <option value="bed" <?= (($form_data['room_type_select'] ?? '') == 'bed') ? 'selected' : '' ?>>Bed Spacer</option>
            </select>
        </div>

        <!-- Modify the room selection row to include a data attribute for room type -->
        <div class="form-row" id="room_selection_row" style="display: none;">
            <div class="form-group col-md-4">
                <label for="floor_select">Floor <span class="required-asterisk">*</span></label>
                <select id="floor_select" name="floor_select_form" required disabled class="<?= isset($errors['floor_select_form']) ? 'invalid' : '' ?>">
                    <option value="" selected disabled>Select Term First</option>
                    <?php foreach ($floors_data as $floor): ?>
                    <option value="<?= $floor['floor_id'] ?>" <?= (($form_data['floor_select_form'] ?? '') == $floor['floor_id']) ? 'selected' : '' ?>>
                        Floor <?= htmlspecialchars($floor['floor_num']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group col-md-4">
                <label for="room_select">Room <span class="required-asterisk">*</span></label>
                <select id="room_select" name="room_select_form" disabled required class="<?= isset($errors['room_select_form']) ? 'invalid' : '' ?>">
                    <option value="">Select Floor & Term First</option>
                </select>
                <input type="hidden" id="room_num_select_display" name="room_num_select_display" value="<?= htmlspecialchars($form_data['room_num_select_display'] ?? '') ?>">
            </div>
            <div class="form-group col-md-4" id="bed_selection_group">
                <label for="bed_select">Bed <span class="required-asterisk">*</span></label>
                <select id="bed_select" name="room_bed_id" disabled required class="<?= isset($errors['bed_select']) || isset($errors['room_bed_id']) ? 'invalid' : '' ?>">
                    <option value="">Select Room & Term First</option>
                </select>
                <input type="hidden" id="bed_num_select_display" name="bed_num_select_display" value="<?= htmlspecialchars($form_data['bed_num_select_display'] ?? '') ?>">
            </div>
        </div>


        <h4>Appliances to Use <small>(Monthly fee applies per appliance)</small></h4>
        <div id="appliance_selection_area" class="appliance-selection <?= isset($errors['appliances_selected']) || isset($errors['appliance_duration']) ? 'invalid-border' : '' ?>">
             <?php if (isset($errors['appliance_duration']) && is_string($errors['appliance_duration'])): ?><p class="text-danger small"><?= htmlspecialchars($errors['appliance_duration']) ?></p><?php endif; ?>
            <?php if (!empty($all_appliances)): ?>
                <?php foreach ($all_appliances as $app):
                    $app_id_key = $app['appliance_id'];
                ?>
                    <div class="appliance-item">
                        <label class="checkbox-label" for="appliance_cb_<?= $app_id_key ?>">
                            <input type="checkbox" name="appliances_selected[<?= $app_id_key ?>]" class="appliance-checkbox"
                                   id="appliance_cb_<?= $app_id_key ?>"
                                   value="<?= $app_id_key ?>"
                                   data-fee="<?= htmlspecialchars($app['amount']) ?>"
                                   data-name="<?= htmlspecialchars($app['appliance_type']) ?>"
                                   <?= (isset($form_data['appliances_selected'][$app_id_key])) ? 'checked' : '' ?>>
                            <?= htmlspecialchars($app['appliance_type']) ?> (₱<?= number_format((float)$app['amount'], 2) ?>/month)
                        </label>
                        <div class="appliance-duration-selector" style="display:<?= (isset($form_data['appliances_selected'][$app_id_key])) ? 'flex' : 'none' ?>;">
                            <label for="appliance_duration_<?= $app_id_key ?>">Duration (months): <span class="required-asterisk">*</span></label>
                            <select name="appliance_duration[<?= $app_id_key ?>]" id="appliance_duration_<?= $app_id_key ?>" class="appliance-duration-months-select <?= isset($errors['appliance_duration'][$app_id_key]) ? 'invalid' : '' ?>" <?= (isset($form_data['appliances_selected'][$app_id_key])) ? '' : 'disabled' ?>>
                                <?php
                                $selected_app_duration = $form_data['appliance_duration'][$app_id_key] ?? 1;
                                $max_duration_app = max(1, (int)($form_data['num_of_months_stay'] ?? 1));
                                for ($m_app = 1; $m_app <= $max_duration_app; $m_app++) {
                                    echo "<option value='{$m_app}' " . ($selected_app_duration == $m_app ? 'selected' : '') . ">{$m_app} month" . ($m_app > 1 ? 's' : '') . "</option>";
                                }
                                if ($max_duration_app == 0) echo "<option value='1' selected>1 month</option>";
                                ?>
                            </select>
                        </div>
                         <?php if (isset($errors['appliance_duration'][$app_id_key])): ?><p class="text-danger small" style="width:100%; margin-left:25px;"><?= htmlspecialchars($errors['appliance_duration'][$app_id_key]) ?></p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p>No billable appliances currently available.</p>
            <?php endif; ?>
        </div>

        <div class="btns">
            <button type="button" class="prev nav-btn"><i class="fas fa-arrow-left"></i> Previous</button>
            <button type="button" class="next nav-btn"><i class="fas fa-arrow-right"></i> Next</button>
        </div>
    </div>

    <!-- CONTRACT TAB -->
    <div class="tab-content" id="contract">
      <h4>Contract Agreement</h4>
      <div class="contract-preview">
        <div class="contract-notice"><i class="fas fa-info-circle"></i> Please review the contract carefully. Input witness names below.</div>
        <div style="text-align: right; margin-bottom: 20px;">Date: <span id="contract_current_date_display"><?php echo date('F j, Y'); ?></span></div>
        <input type="hidden" name="contract_date" value="<?php echo date('Y-m-d'); ?>">
        <div class="contract-body">
          <h2 style="text-align: center;">BOARDING HOUSE CONTRACT AGREEMENT</h2>
          <div class="contract-section">
            <p>This Agreement is made this <strong> <?php echo date('jS'); ?> day of <?php echo date('F Y'); ?></strong>, between:</p>
            <p><strong><?php echo strtoupper($biz_name); ?></strong>, herein represented by the Landlord, <strong>Mr/s. <?php echo $owner; ?></strong>;</p>
            <p>AND</p>
            <p><strong><span id="contract-tenant-name-placeholder">[Tenant's Full Name]</span></strong>, herein referred to as the Boarder;</p>
          </div>
          <div class="contract-section">
            <h3>TERMS AND CONDITIONS:</h3>
            <ol class="terms-list">
              <li>The Boarder agrees to lease a bed space identified as <strong class="contract-room-bed-info-placeholder">[Room No., Bed No.]</strong> for the duration of <strong id="contract-duration-placeholder">[Duration of Stay]</strong>.</li>
              <li>The Boarder agrees to pay a monthly rental fee (inclusive of selected appliance fees, if any) on or before the 5th day of each month. The base monthly rent is <strong> PHP <span id="contract_base_rent_display"><?php echo number_format($base_monthly_rent, 2); ?></span> </strong>. Payment for the first month(s) and any appliance fees is due upon signing this contract.</li>
              <li>Quiet hours are from 10:00 PM to 6:00 AM daily. Excessive noise is prohibited.</li>
              <li>No overnight guests are permitted without prior written approval from management. A guest fee may apply.</li>
              <li>The Boarder shall maintain cleanliness and orderliness of their assigned space and common areas. Damages caused by negligence will be charged to the Boarder.</li>
              <li>Smoking, vaping, and consumption of illegal substances are strictly prohibited within the premises.</li>
              <li>The Landlord reserves the right to inspect the premises with reasonable notice.</li>
              <li>Any violation of these terms may result in termination of this agreement.</li>
            </ol>
          </div>
          <div class="contract-section"><p>IN WITNESS WHEREOF, the parties hereto have executed this Agreement on the date first above written.</p></div>
          <div class="signature-section">
            <div style="float: left; width: 45%; text-align: center;">
              <p style="margin-bottom:40px;"> </p>
              <div class="signature-line-preview"></div><p><strong id="contract-tenant-name-sig-placeholder">[TENANT'S FULL NAME]</strong></p><p>Boarder's Name & Signature</p>
            </div>
            <div style="float: right; width: 45%; text-align: center;">
              <p style="margin-bottom:40px;"> </p>
              <div class="signature-line-preview"></div><p><strong>MR/S. <?php echo strtoupper($owner);?></strong></p><p>Proprietor, Radyx Boarding House</p>
            </div>
            <div style="clear: both; height: 30px;"></div>
            <div style="margin-top: 20px;"><h4 style="text-align:center;">WITNESSED BY:</h4>
              <div class="form-row">
                <div class="form-group col-md-6">
                    <label for="witness1_name">Witness 1 Name <span class="required-asterisk">*</span></label>
                    <input type="text" id="witness1_name" name="witness1_name" class="witness_name_input_field <?= isset($errors['witness1_name']) ? 'invalid' : '' ?>" value="<?= htmlspecialchars($form_data['witness1_name'] ?? '') ?>" placeholder="Full Name of Witness 1" required>
                </div>
                <div class="form-group col-md-6">
                    <label for="witness2_name">Witness 2 Name <span class="required-asterisk">*</span></label>
                    <input type="text" id="witness2_name" name="witness2_name" class="witness_name_input_field <?= isset($errors['witness2_name']) ? 'invalid' : '' ?>" value="<?= htmlspecialchars($form_data['witness2_name'] ?? '') ?>" placeholder="Full Name of Witness 2" required>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="agree-section <?= isset($errors['contract_agree']) ? 'invalid-check-group' : '' ?>">
        <div class="form-check">
          <input class="form-check-input <?= isset($errors['contract_agree']) ? 'invalid' : '' ?>" type="checkbox" id="contract-agree" name="contract_agree" required <?= (isset($form_data['contract_agree'])) ? 'checked' : '' ?>>
          <label class="form-check-label" for="contract-agree"> I have read and agree to the terms and conditions. <span class="required-asterisk">*</span></label>
        </div>
      </div>
      <div class="btns">
        <button type="button" class="prev nav-btn"><i class="fas fa-arrow-left"></i> Previous</button>
        <button type="button" class="next nav-btn"><i class="fas fa-arrow-right"></i> Next</button>
      </div>
    </div>

     <!-- PAYMENT TAB -->
    <div class="tab-content" id="payment">
      <h4>Payment Information</h4>
       <?php if (isset($errors['payment_calc'])): ?><p class="text-danger small"><?= htmlspecialchars($errors['payment_calc']) ?></p><?php endif; ?>
      <div class="form-row">
        <div class="form-group col-md-6">
            <label for="num_months_to_pay_select">Number of Months to Pay <span class="required-asterisk">*</span></label>
            <select id="num_months_to_pay_select" name="num_months_to_pay" required class="<?= isset($errors['num_months_to_pay']) || isset($errors['payment_calc']) ? 'invalid' : '' ?>">
                <option value="1" <?= (($form_data['num_months_to_pay'] ?? '1') == 1) ? 'selected' : '' ?>>1 Month</option>
            </select>
            <small>Covers rent and monthly fees for selected appliances for the chosen duration.</small>
        </div>
      </div>

      <div class="payment-summary-box">
        <h4>Payment Breakdown:</h4>
        <p><strong>Base Monthly Rent:</strong> ₱<span id="summary_base_rent_val"><?php echo number_format($base_monthly_rent, 2); ?></span> x <span id="summary_num_months_paying_val">1</span> month(s)</p>
        <div id="summary_appliances_section_display">
            <p><strong>Appliance Fees:</strong></p>
            <ul id="summary_appliances_list_display" style="padding-left: 20px; margin-top: 0; font-size:0.9em; list-style-type: disc;">
                <li>No appliances selected.</li>
            </ul>
        </div>
        <hr>
        <p style="font-size: 1.2em;"><strong>TOTAL AMOUNT DUE: ₱<span id="summary_total_due_final_val" style="font-weight:bold;"><?php echo number_format($base_monthly_rent, 2); ?></span></strong></p>
        <input type="hidden" id="total_due_hidden" name="total_due" value="<?= htmlspecialchars($form_data['total_due'] ?? '') ?>">
    </div>

      <div class="form-row">
        <div class="form-group col-md-6">
            <label for="tender_amount">Tender Amount (PHP) <span class="required-asterisk">*</span></label>
            <input type="number" id="tender_amount" name="tender_amount" step="0.01" min="0" value="<?= htmlspecialchars($form_data['tender_amount'] ?? '') ?>" required class="<?= isset($errors['tender_amount']) ? 'invalid' : '' ?>">
            <input type="hidden" id="effective_monthly_bill_hidden" name="monthly_bill" value="<?= htmlspecialchars($form_data['monthly_bill'] ?? '') ?>">
        </div>
        <div class="form-group col-md-6">
            <label for="change_amount_display">Change (PHP)</label>
            <input type="text" id="change_amount_display" class="readonly-display" value="₱ 0.00" readonly>
        </div>
      </div>
      <div class="form-group full-width" id="credit_charge_display_group" style="display:none;">
        <label for="credit_charge_display" style="color:#e74c3c;">Balance / Amount Still Due (PHP)</label>
        <input type="text" id="credit_charge_display" class="readonly-display" style="color:#e74c3c; font-weight:bold;" readonly>
      </div>
      <div class="btns">
        <button type="button" class="prev nav-btn"><i class="fas fa-arrow-left"></i> Previous</button>
        <button type="submit" class="btn-register"><i class="fas fa-check-circle"></i> Register Tenant</button>
      </div>
    </div>
  </form>
</div>

<!-- Print Options Modal (same as before) -->
<div id="printOptionsModal" class="modal" style="display: <?php echo $show_print_modal ? 'flex' : 'none'; ?>;"
    data-tenant-id="<?php echo htmlspecialchars($modal_tenant_id ?? ''); ?>"
    data-payment-id="<?php echo htmlspecialchars($modal_payment_id ?? ''); ?>">
  <div class="modal-content">
    <span class="close-modal-btn" onclick="RORApp.closeSuccessModal()">×</span>
    <h2><i class="fas fa-check-circle" style="color: #2ecc71;"></i> Registration Successful!</h2>
    <p>The tenant has been registered successfully.</p>
    <?php if ($modal_tenant_id): ?><p>Tenant ID: <strong><?php echo htmlspecialchars($modal_tenant_id); ?></strong></p><?php endif; ?>
    <?php if ($modal_payment_id): ?><p>Payment ID: <strong><?php echo htmlspecialchars($modal_payment_id); ?></strong></p><?php endif; ?>
    <div class="modal-buttons">
        <button id="btnPrintContractModal" class="btn-modal btn-action"><i class="fas fa-file-contract"></i> Print Contract</button>
        <button id="btnPrintReceiptModal" class="btn-modal btn-action"><i class="fas fa-receipt"></i> Print Initial Receipt</button>
        <?php if ($modal_tenant_id): ?><a href="tenant_profile.php?id=<?php echo htmlspecialchars($modal_tenant_id); ?>" class="btn-modal btn-action"><i class="fas fa-user-circle"></i> View Profile</a><?php endif; ?>
        <button id="btnContinueToTenants" class="btn-modal btn-primary"><i class="fas fa-users"></i> Go to Tenants Page</button>
    </div>
  </div>


<script>
var RORApp = RORApp || {};

// Pass PHP arrays to JavaScript for dynamic dropdowns
RORApp.allCourses = <?php echo json_encode($all_courses_for_js); ?>;
RORApp.allMajors = <?php echo json_encode($all_majors_for_js); ?>;
RORApp.baseMonthlyRentOriginal = <?php echo $base_monthly_rent; ?> || 1100.00; // Store original value from PHP with fallback
RORApp.baseMonthlyRent = <?php echo $base_monthly_rent; ?> || 1100.00; // Default to PHP value or 1100

document.addEventListener('DOMContentLoaded', function() {
    // --- FORM ELEMENT REFERENCES ---
    const registrationForm = document.getElementById('registrationForm');
    const tabs = document.querySelectorAll('.tab');
    const tabContents = document.querySelectorAll('.tab-content');
    const nextButtons = document.querySelectorAll('.nav-btn.next');
    const prevButtons = document.querySelectorAll('.nav-btn.prev');
    const isStudentRadios = document.querySelectorAll('input[name="is_student"]');
    const firstNameInput = document.getElementById('first-name');
    const lastNameInput = document.getElementById('last-name');
    const middleNameInput = document.getElementById('middle-name');
    const educationTab = document.querySelector('.tab[data-tab="education"]');
    const studentIdInput = document.getElementById('student_id');
    const yearLevelSelect = document.getElementById('year_level');
    const schoolSelect = document.getElementById('school_id');
    const courseSelect = document.getElementById('course_id');
    const majorSelect = document.getElementById('major_id');
    const schoolYearSelect = document.getElementById('school_year_select');
    const semesterSelect = document.getElementById('semester_select');
    const monthToBoardSelect = document.getElementById('month_to_board_select');
    const contractualStayDisplay = document.getElementById('contractual_stay_duration_display');
    const numOfMonthsStayHidden = document.getElementById('num_of_months_stay_hidden');
    const dateBoardedHidden = document.getElementById('date_boarded_hidden');
    const roomNumDisplayHidden = document.getElementById('room_num_select_display');
    const bedNumDisplayHidden = document.getElementById('bed_num_select_display');
    const applianceCheckboxes = document.querySelectorAll('.appliance-checkbox');
    const contractTenantNamePlaceholder = document.getElementById('contract-tenant-name-placeholder');
    const contractTenantNameSigPlaceholder = document.getElementById('contract-tenant-name-sig-placeholder');
    const contractRoomBedInfoPlaceholder = document.querySelector('.contract-room-bed-info-placeholder');
    const contractDurationPlaceholder = document.getElementById('contract-duration-placeholder');
    const numMonthsToPaySelect = document.getElementById('num_months_to_pay_select');
    const summaryBaseRentVal = document.getElementById('summary_base_rent_val');
    const summaryTotalMonthlyApplianceFeeVal = document.getElementById('summary_total_monthly_appliance_fee_val');
    const summaryAppliancesListDisplay = document.getElementById('summary_appliances_list_display');
    const summaryEffectiveMonthlyBillVal = document.getElementById('summary_effective_monthly_bill_val');
    const summaryNumMonthsPayingVal = document.getElementById('summary_num_months_paying_val');
    const summaryTotalDueFinalVal = document.getElementById('summary_total_due_final_val');
    const effectiveMonthlyBillHidden = document.getElementById('effective_monthly_bill_hidden');
    const tenderAmountInput = document.getElementById('tender_amount');
    const changeAmountDisplay = document.getElementById('change_amount_display');
    const creditChargeDisplayGroup = document.getElementById('credit_charge_display_group');
    const creditChargeDisplay = document.getElementById('credit_charge_display');
    const roomTypeSelect = document.getElementById('room_type_select');
    const roomSelectionRow = document.getElementById('room_selection_row');
    const bedSelectionGroup = document.getElementById('bed_selection_group');
    const floorSelect = document.getElementById('floor_select');
    const roomSelect = document.getElementById('room_select');
    const bedSelect = document.getElementById('bed_select');
    const yearSemIdHidden = document.getElementById('year_sem_id_hidden');

    // --- HELPER FUNCTIONS ---
    function clearSelect(selectElement, defaultOptionText = 'Select an option', disable = true) {
        selectElement.innerHTML = `<option value="">${defaultOptionText}</option>`;
        if (disable) selectElement.disabled = true;
    }

    function populateSelectWithOptions(selectElement, optionsArray, valueField, textField, dataAttributes = {}, defaultOptionText = null) {
        const currentSelectedValue = selectElement.value;
        const placeholderText = defaultOptionText || `Select ${selectElement.labels[0]?.textContent?.replace(' *','') || 'option'}`;
        clearSelect(selectElement, placeholderText, false);

        if (optionsArray && optionsArray.length > 0) {
            optionsArray.forEach(option => {
                const opt = document.createElement('option');
                opt.value = option[valueField];
                opt.textContent = option[textField];
                Object.keys(dataAttributes).forEach(key => {
                    if (option[dataAttributes[key]] !== undefined) {
                        opt.dataset[key] = option[dataAttributes[key]];
                    }
                });
                selectElement.appendChild(opt);
            });
            selectElement.disabled = false;
            const targetValue = selectElement.dataset.selectedValue || currentSelectedValue;
            if (targetValue && selectElement.querySelector(`option[value="${CSS.escape(String(targetValue))}"]`)) {
                selectElement.value = targetValue;
            }
            delete selectElement.dataset.selectedValue;
        } else {
            selectElement.disabled = true;
        }
    }

    async function performAjax(actionName, params = {}) {
        const formData = new FormData();
        formData.append('action', actionName);
        for (const key in params) {
            formData.append(key, params[key]);
        }

        try {
            const response = await fetch('register.php', { method: 'POST', body: formData });
            const clonedResponseForDebug = response.clone();
            const rawResponseText = await clonedResponseForDebug.text();
            console.log(`Raw response for ${actionName}:`, rawResponseText);

            if (!response.ok) {
                console.error(`HTTP error! Action: ${actionName}, Status: ${response.status}, Response: ${rawResponseText}`);
                throw new Error(`HTTP error! status: ${response.status}. Server said: ${rawResponseText.substring(0, 150)}...`);
            }

            let jsonData;
            try {
                jsonData = await response.json();
            } catch (jsonError) {
                console.error(`JSON Parsing Error for action ${actionName}. Response was not valid JSON. Raw response:`, rawResponseText);
                throw new Error(`Server response was not valid JSON for action ${actionName}. Raw: ${rawResponseText.substring(0, 150)}...`);
            }

            if (!jsonData.success) {
                console.warn(`AJAX Action '${actionName}' failed server-side: ${jsonData.message || 'No specific message.'}`);
            }
            return jsonData;
        } catch (error) {
            console.error(`AJAX Error (Action: ${actionName}):`, error);
            const errorDiv = document.querySelector('.form-container > .alert-danger');
            const errorMessage = `Error for ${actionName}: ${error.message}. Check console for details.`;
            if (errorDiv && errorDiv.offsetParent !== null) {
                if (!errorDiv.innerHTML.includes(errorMessage)) {
                    errorDiv.innerHTML = `<strong>Please correct the following errors:</strong><br>${errorDiv.innerHTML ? errorDiv.innerHTML + '<br>' : ''}${errorMessage}`;
                    errorDiv.style.display = 'block';
                    errorDiv.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
            return { success: false, message: errorMessage, error: error };
        }
    }

    // --- TAB NAVIGATION ---
    RORApp.activateTab = function(targetTab) {
        if (!targetTab || targetTab.classList.contains('disabled')) return;
        tabs.forEach(t => t.classList.remove('active'));
        tabContents.forEach(tc => tc.classList.remove('active'));
        targetTab.classList.add('active');
        const targetContent = document.getElementById(targetTab.dataset.tab);
        if (targetContent) targetContent.classList.add('active');
    };
        nextButtons.forEach(button => { button.addEventListener('click', function() {
        const currentTabContent = this.closest('.tab-content');
        if (typeof RORApp.validateTab === 'function' && !RORApp.validateTab(currentTabContent.id)) {
            const firstInvalid = currentTabContent.querySelector('.invalid, :invalid:not(fieldset)');
            if (firstInvalid) { firstInvalid.focus(); firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
            return;
        }
        let currentTabIndex = Array.from(tabs).findIndex(t => t.dataset.tab === currentTabContent.id);
        let nextTab = null;
        for(let i = currentTabIndex + 1; i < tabs.length; i++) { if (!tabs[i].classList.contains('disabled')) { nextTab = tabs[i]; break; } }
        if (nextTab) RORApp.activateTab(nextTab);
    }); });
    prevButtons.forEach(button => { button.addEventListener('click', function() {
        const currentTabContent = this.closest('.tab-content');
        let currentTabIndex = Array.from(tabs).findIndex(t => t.dataset.tab === currentTabContent.id);
        let prevTab = null;
        for(let i = currentTabIndex - 1; i >= 0; i--) { if (!tabs[i].classList.contains('disabled')) { prevTab = tabs[i]; break; } }
        if (prevTab) RORApp.activateTab(prevTab);
    }); });

    // --- PERSONAL TAB LOGIC ---
    function updateEducationTabState() {
        const studentSelected = document.querySelector('input[name="is_student"]:checked');
        if (!studentSelected) return;
        const isStudent = studentSelected.value === '1';
        educationTab.classList.toggle('disabled', !isStudent);
        setEducationFieldsRequired(isStudent);
        if (!isStudent) {
            if (educationTab.classList.contains('active')) {
                let currentTabIndex = Array.from(tabs).indexOf(educationTab);
                let nextActiveTab = null;
                for(let i = currentTabIndex + 1; i < tabs.length; i++) { if (!tabs[i].classList.contains('disabled')) { nextActiveTab = tabs[i]; break; } }
                if (nextActiveTab) RORApp.activateTab(nextActiveTab);
                else { for(let i = currentTabIndex - 1; i >= 0; i--) { if (!tabs[i].classList.contains('disabled')) { nextActiveTab = tabs[i]; break; } } if(nextActiveTab) RORApp.activateTab(nextActiveTab); }
            }
            clearEducationFields();
        }
        updateContractTenantName();
    }
    function setEducationFieldsRequired(isRequired) {
        const eduFields = [studentIdInput, yearLevelSelect, schoolSelect, courseSelect];
        eduFields.forEach(field => { if (field) { field.required = isRequired; if (!isRequired) field.classList.remove('invalid'); } });
    }
    function clearEducationFields() {
        if (studentIdInput) studentIdInput.value = ''; if (yearLevelSelect) yearLevelSelect.value = ''; if (schoolSelect) schoolSelect.value = '';
        if (courseSelect) clearSelect(courseSelect, 'Select School First'); if (majorSelect) clearSelect(majorSelect, 'Select Course First');
    }
    isStudentRadios.forEach(radio => radio.addEventListener('change', updateEducationTabState));
    [firstNameInput, lastNameInput, middleNameInput].forEach(input => { if (input) input.addEventListener('input', updateContractTenantName); });

    // --- EDUCATION TAB LOGIC ---
    if (schoolSelect) { schoolSelect.addEventListener('change', function() {
        const selectedSchoolId = this.value; clearSelect(majorSelect, 'Select Course First');
        if (selectedSchoolId) {
            const filteredCourses = RORApp.allCourses.filter(course => course.school_id == selectedSchoolId);
            populateSelectWithOptions(courseSelect, filteredCourses, 'course_id', 'course_name', {}, 'Select Course');
            if (courseSelect.value) courseSelect.dispatchEvent(new Event('change'));
            else if (courseSelect.options.length <= 1) clearSelect(majorSelect, 'Select Course First');
        } else { clearSelect(courseSelect, 'Select School First'); clearSelect(majorSelect, 'Select Course First'); }
    }); }
    if (courseSelect) { courseSelect.addEventListener('change', function() {
        const selectedCourseId = this.value;
        if (selectedCourseId) {
            const filteredMajors = RORApp.allMajors.filter(major => major.course_id == selectedCourseId);
            populateSelectWithOptions(majorSelect, filteredMajors, 'major_id', 'major_name', {}, 'Select Major (Optional)');
            majorSelect.disabled = !(majorSelect.options.length > 1 && majorSelect.options[0].value === "");
        } else { clearSelect(majorSelect, 'Select Course First'); }
    }); }

    // --- BOARD INFO TAB LOGIC ---
    async function handleTermChange() {
        const sy_id = schoolYearSelect.value;
        const semester_id = semesterSelect.value;
        yearSemIdHidden.value = '';
        floorSelect.disabled = true;
        clearSelect(roomSelect, 'Select Floor & Term First');
        clearSelect(bedSelect, 'Select Room & Term First');
        clearSelect(monthToBoardSelect, 'Select School Year & Semester First');
        contractualStayDisplay.value = "Select term and start month";
        numOfMonthsStayHidden.value = 0;
        updateApplianceDurationOptions(0);
        updateNumMonthsToPayOptions(0);
        updateContractDurationDisplay();

        if (sy_id && semester_id && parseInt(sy_id) > 0 && parseInt(semester_id) > 0) {
            const result = await performAjax('get_year_sem_id', { sy_id: sy_id, semester_id: semester_id });
            if (result.success && result.year_sem_id) {
                yearSemIdHidden.value = result.year_sem_id;
                floorSelect.disabled = false;
                if (floorSelect.value && floorSelect.options.length > 1) floorSelect.dispatchEvent(new Event('change'));

                const selectedSemesterOption = semesterSelect.options[semesterSelect.selectedIndex];
                const monthsArray = JSON.parse(selectedSemesterOption.dataset.monthsarray || '[]');
                const selectedSYText = schoolYearSelect.options[schoolYearSelect.selectedIndex].text;
                const academicYearStart = parseInt(selectedSYText.split('-')[0]);
                const monthOptions = [];
                if (monthsArray.length > 0) {
                    monthsArray.forEach(monthObj => {
                        let displayYear = academicYearStart;
                        if (parseInt(selectedSemesterOption.dataset.startmonth) > parseInt(selectedSemesterOption.dataset.endmonth) && monthObj.value < parseInt(selectedSemesterOption.dataset.startmonth)) {
                            displayYear = academicYearStart + 1;
                        }
                        monthOptions.push({ value: monthObj.value, name: `${monthObj.name} ${displayYear}`, year: displayYear });
                    });
                }
                populateSelectWithOptions(monthToBoardSelect, monthOptions, 'value', 'name', { year: 'year' }, 'Select Month to Board');
                if (monthToBoardSelect.value && monthToBoardSelect.options.length > 1) monthToBoardSelect.dispatchEvent(new Event('change'));
            } else {
                console.error('Failed to fetch year_sem_id:', result.message);
                if (!result.message || !result.message.toLowerCase().includes('not found')) {
                    alert('Error: Could not determine academic term ID. ' + (result.message || 'Please check selection or server logs.'));
                }
            }
        } else {
            console.warn('Invalid or missing sy_id or semester_id:', { sy_id, semester_id });
        }
    }

    function updateContractualStayAndDependentFields() {
        contractualStayDisplay.value = "Calculating..."; numOfMonthsStayHidden.value = 0; dateBoardedHidden.value = '';
        if (!schoolYearSelect.value || !semesterSelect.value || monthToBoardSelect.value === '') {
            contractualStayDisplay.value = "Select term and start month";
            updateApplianceDurationOptions(0); updateNumMonthsToPayOptions(0); updateContractDurationDisplay(); calculatePaymentDetails(); return;
        }
        const selectedSemesterOption = semesterSelect.options[semesterSelect.selectedIndex];
        const semMonthsArray = JSON.parse(selectedSemesterOption.dataset.monthsarray || '[]');
        const selectedStartMonthJSIndex = parseInt(monthToBoardSelect.value); let remainingMonths = 0;
        const selectedMonthInSemArrayIndex = semMonthsArray.findIndex(m => m.value == selectedStartMonthJSIndex);
        if (selectedMonthInSemArrayIndex !== -1) { remainingMonths = semMonthsArray.length - selectedMonthInSemArrayIndex; }
        else { contractualStayDisplay.value = "Error (Month mismatch)"; updateApplianceDurationOptions(0); updateNumMonthsToPayOptions(0); updateContractDurationDisplay(); calculatePaymentDetails(); return; }

        contractualStayDisplay.value = remainingMonths > 0 ? `${remainingMonths} month${remainingMonths > 1 ? 's' : ''}` : "0 months (Invalid selection)";
        numOfMonthsStayHidden.value = remainingMonths > 0 ? remainingMonths : 0;

        const selectedMonthOption = monthToBoardSelect.options[monthToBoardSelect.selectedIndex];
        if(selectedMonthOption && selectedMonthOption.dataset.year && monthToBoardSelect.value !== ''){
            const boardYear = selectedMonthOption.dataset.year; const boardMonth = parseInt(monthToBoardSelect.value) + 1;
            dateBoardedHidden.value = `${boardYear}-${String(boardMonth).padStart(2, '0')}-01`;
        }
        updateApplianceDurationOptions(remainingMonths); updateNumMonthsToPayOptions(remainingMonths); updateContractDurationDisplay(); calculatePaymentDetails();
    }

    async function fetchAvailableRooms() {
        clearSelect(roomSelect, 'Fetching rooms...');
        clearSelect(bedSelect, 'Select Room First');

        if (!floorSelect || !floorSelect.value || !yearSemIdHidden || !yearSemIdHidden.value || !roomTypeSelect || !roomTypeSelect.value) {
            clearSelect(roomSelect, 'Select Floor, Term & Room Type First');
            return;
        }
        const currentRoomType = roomTypeSelect.value;

        const result = await performAjax('get_available_rooms', {
            floor_id: floorSelect.value,
            year_sem_id: yearSemIdHidden.value,
            room_type: currentRoomType
        });

        if (result.success && result.rooms) {
            populateSelectWithOptions(roomSelect, result.rooms, 'id', 'room_num', { roomType: 'room_type' }, 'Select Room');
            if (roomSelect.options.length > 1 && roomSelect.dataset.selectedValue && roomSelect.querySelector(`option[value="${CSS.escape(String(roomSelect.dataset.selectedValue))}"]`)) {
                roomSelect.value = roomSelect.dataset.selectedValue;
            }
            if (roomSelect.value && roomSelect.options.length > 1) roomSelect.dispatchEvent(new Event('change'));
            else if (result.rooms.length === 0) clearSelect(roomSelect, 'No rooms available for this type/term/floor');
        } else {
            clearSelect(roomSelect, result.message || 'No rooms available or error');
        }
    }

    async function fetchAvailableBeds() {
        clearSelect(bedSelect, 'Fetching beds...');
        if (!roomSelect.value || !yearSemIdHidden.value) { clearSelect(bedSelect, 'Select Room & Term First'); return; }
        const result = await performAjax('get_available_beds', { room_id: roomSelect.value, year_sem_id: yearSemIdHidden.value });
        if (result.success && result.beds && result.beds.length > 0) {
            const bedOptionsWithDeck = result.beds.map(bed => ({ ...bed, displayText: `Bed ${bed.bed_num} (${bed.deck_level})` }));
            populateSelectWithOptions(bedSelect, bedOptionsWithDeck, 'room_bed_id', 'displayText', {}, 'Select Bed');
            if (bedSelect.value && bedSelect.options.length > 1) bedSelect.dispatchEvent(new Event('change'));
        } else {
            clearSelect(bedSelect, result.message || 'No beds available or error');
        }
    }

    if (schoolYearSelect) schoolYearSelect.addEventListener('change', function() { if (this.value && semesterSelect.value) handleTermChange(); });
    if (semesterSelect) semesterSelect.addEventListener('change', function() { if (this.value && schoolYearSelect.value) handleTermChange(); });

    if (roomTypeSelect) {
    roomTypeSelect.addEventListener('change', function() {
        const roomType = this.value;

        if (roomSelectionRow) roomSelectionRow.style.display = roomType ? 'flex' : 'none';

        // For both studio and spacer, enable bed selection
        if (roomType === 'studio' || roomType === 'bed') {
            if (bedSelectionGroup) bedSelectionGroup.style.display = 'block';
            if (bedSelect && roomSelect && roomSelect.value) {
                bedSelect.disabled = false;
                bedSelect.required = true;
            } else if (bedSelect) {
                bedSelect.disabled = true;
                bedSelect.required = false;
            }
            // Adjust base rent based on room type (e.g., 5x for studio)
            RORApp.baseMonthlyRent = roomType === 'studio' ? parseFloat(RORApp.baseMonthlyRentOriginal) * 3 : parseFloat(RORApp.baseMonthlyRentOriginal);
            console.log(`${roomType === 'studio' ? 'Studio' : 'Bed Spacer'} Room Selected - Base Rent:`, RORApp.baseMonthlyRent);
        } else {
            if (bedSelectionGroup) bedSelectionGroup.style.display = 'none';
            if (bedSelect) {
                bedSelect.value = '';
                bedSelect.disabled = true;
                bedSelect.required = false;
                bedSelect.classList.remove('invalid');
            }
            RORApp.baseMonthlyRent = parseFloat(RORApp.baseMonthlyRentOriginal);
            console.log('No Room Type Selected - Base Rent:', RORApp.baseMonthlyRent);
        }

        if (summaryBaseRentVal) summaryBaseRentVal.textContent = RORApp.baseMonthlyRent.toFixed(2);

        if (floorSelect && floorSelect.value && yearSemIdHidden && yearSemIdHidden.value && roomType) {
            fetchAvailableRooms();
        } else {
            clearSelect(roomSelect, 'Select Floor, Term & Room Type First');
            clearSelect(bedSelect, 'Select Room First');
        }
        calculatePaymentDetails();
    });
}

    if (monthToBoardSelect) monthToBoardSelect.addEventListener('change', updateContractualStayAndDependentFields);
    if (floorSelect) floorSelect.addEventListener('change', fetchAvailableRooms);
    if (roomSelect) roomSelect.addEventListener('change', () => { fetchAvailableBeds(); updateContractRoomBedInfo(); });
    if (bedSelect) bedSelect.addEventListener('change', updateContractRoomBedInfo);

    function updateApplianceDurationOptions(maxMonths) {
        maxMonths = Math.max(1, parseInt(maxMonths) || 1);
        document.querySelectorAll('.appliance-duration-months-select').forEach(select => {
            const currentValue = select.value; select.innerHTML = '';
            for (let i = 1; i <= maxMonths; i++) { const option = document.createElement('option'); option.value = i; option.textContent = `${i} month${i > 1 ? 's' : ''}`; select.appendChild(option); }
            if (currentValue && parseInt(currentValue) <= maxMonths) { select.value = currentValue; } else { select.value = Math.min(1, maxMonths); }
        });
    }
    applianceCheckboxes.forEach(checkbox => { checkbox.addEventListener('change', function() {
        const durationSelectorDiv = this.closest('.appliance-item').querySelector('.appliance-duration-selector');
        const durationSelect = durationSelectorDiv.querySelector('select');
        if (this.checked) { durationSelectorDiv.style.display = 'flex'; durationSelect.disabled = false; durationSelect.required = true; }
        else { durationSelectorDiv.style.display = 'none'; durationSelect.disabled = true; durationSelect.required = false; }
        calculatePaymentDetails();
    }); });

    // --- CONTRACT TAB LOGIC ---
    function updateContractTenantName() {
        const first = firstNameInput.value.trim(); const last = lastNameInput.value.trim(); const middle = middleNameInput.value.trim();
        let fullName = `${first} ${middle ? middle + ' ' : ''}${last}`; fullName = fullName.trim() || "[Tenant's Full Name]";
        if (contractTenantNamePlaceholder) contractTenantNamePlaceholder.textContent = fullName;
        if (contractTenantNameSigPlaceholder) contractTenantNameSigPlaceholder.textContent = fullName.toUpperCase();
    }
    function updateContractRoomBedInfo() {
        const roomOption = roomSelect.options[roomSelect.selectedIndex]; const bedOption = bedSelect.options[bedSelect.selectedIndex];
        const roomNumText = (roomOption && roomOption.value) ? roomOption.text : "[Room No.]"; const bedInfoText = (bedOption && bedOption.value) ? bedOption.text : "[Bed No.]";
        roomNumDisplayHidden.value = (roomOption && roomOption.value) ? (roomNumText.match(/\d+/)?.[0] || roomNumText) : "";
        bedNumDisplayHidden.value = (bedOption && bedOption.value) ? bedInfoText : "";
        if (contractRoomBedInfoPlaceholder) { contractRoomBedInfoPlaceholder.textContent = (roomNumText !== "[Room No.]" || bedInfoText !== "[Bed No.]") ? `${roomNumText}, ${bedInfoText}` : "[Room No., Bed No.]"; }
    }
    function updateContractDurationDisplay() {
        const durationText = contractualStayDisplay.value;
        if (contractDurationPlaceholder) { contractDurationPlaceholder.textContent = (durationText && durationText !== "Select term and start month" && durationText !== "Invalid selection" && durationText !== "Calculating..." && durationText !== "Error (Month mismatch)" && durationText !== "0 months (Invalid selection)") ? durationText : "[Duration of Stay]"; }
    }

    // --- PAYMENT TAB LOGIC ---
    function updateNumMonthsToPayOptions(maxMonths) {
        maxMonths = Math.max(0, parseInt(maxMonths) || 0);
        const currentVal = numMonthsToPaySelect.value; numMonthsToPaySelect.innerHTML = '';
        if (maxMonths === 0) {
            const option = document.createElement('option'); option.value = "0"; option.textContent = "0 Months (Invalid Stay)"; numMonthsToPaySelect.appendChild(option);
            numMonthsToPaySelect.disabled = true;
        } else {
            for (let i = 1; i <= maxMonths; i++) { const option = document.createElement('option'); option.value = i; option.textContent = `${i} Month${i > 1 ? 's' : ''}`; numMonthsToPaySelect.appendChild(option); }
            if (currentVal && parseInt(currentVal) <= maxMonths && parseInt(currentVal) > 0) { numMonthsToPaySelect.value = currentVal; } else { numMonthsToPaySelect.value = Math.min(1, maxMonths); }
            numMonthsToPaySelect.disabled = false;
        }
    }

    function calculatePaymentDetails() {
        const baseRent = parseFloat(RORApp.baseMonthlyRent) || 0;
        let totalApplianceFees = 0;
        const appliancesList = [];
        const numMonthsPaying = parseInt(numMonthsToPaySelect.value) || 0;
        
        // Calculate appliance fees based on their individual durations
        applianceCheckboxes.forEach(checkbox => {
            if (checkbox.checked) {
                const fee = parseFloat(checkbox.dataset.fee) || 0;
                const name = checkbox.dataset.name || "Unknown Appliance";
                const durationSelect = checkbox.closest('.appliance-item').querySelector('.appliance-duration-months-select');
                const duration = durationSelect ? parseInt(durationSelect.value) || 1 : 1;
                
                // Calculate appliance cost for the actual duration (not exceeding payment months)
                const effectiveDuration = Math.min(duration, numMonthsPaying);
                const applianceCost = fee * effectiveDuration;
                totalApplianceFees += applianceCost;
                
                appliancesList.push(`<li>${name} (₱${fee.toFixed(2)} x ${effectiveDuration} month${effectiveDuration > 1 ? 's' : ''})</li>`);
            }
        });
        const effectiveMonthlyRate = baseRent;
        // Calculate base rent for all payment months
        const totalBaseRent = baseRent * numMonthsPaying;
        const totalDue = totalBaseRent + totalApplianceFees;
        // Update display
        if (summaryBaseRentVal) summaryBaseRentVal.textContent = baseRent.toFixed(2);
        if (summaryTotalMonthlyApplianceFeeVal) summaryTotalMonthlyApplianceFeeVal.textContent = totalApplianceFees.toFixed(2);
        if (summaryAppliancesListDisplay) {
            summaryAppliancesListDisplay.innerHTML = appliancesList.length > 0 ? 
                appliancesList.join('') : '<li>No appliances selected.</li>';
        }
        if (summaryEffectiveMonthlyBillVal) summaryEffectiveMonthlyBillVal.textContent = baseRent.toFixed(2);
        if (summaryNumMonthsPayingVal) summaryNumMonthsPayingVal.textContent = `${numMonthsPaying} month${numMonthsPaying > 1 ? 's' : ''}`;
        if (summaryTotalDueFinalVal) summaryTotalDueFinalVal.textContent = totalDue.toFixed(2);
        if (effectiveMonthlyBillHidden) effectiveMonthlyBillHidden.value = effectiveMonthlyRate.toFixed(2);
        if (document.getElementById('total_due_hidden')) {
            document.getElementById('total_due_hidden').value = totalDue.toFixed(2); // Store total due
        }
        calculateChange();
    }

    function calculateChange() {
        const totalDue = parseFloat(summaryTotalDueFinalVal.textContent) || 0;
        const tender = parseFloat(tenderAmountInput.value) || 0;
        let change = tender - totalDue;
        if (tenderAmountInput.value === '' || isNaN(tender)) { changeAmountDisplay.value = '₱ 0.00'; creditChargeDisplayGroup.style.display = 'none'; return; }
        if (change >= 0) { changeAmountDisplay.value = `₱ ${change.toFixed(2)}`; creditChargeDisplayGroup.style.display = 'none'; creditChargeDisplay.value = ''; }
        else { changeAmountDisplay.value = '₱ 0.00'; creditChargeDisplayGroup.style.display = 'block'; creditChargeDisplay.value = `₱ ${Math.abs(change).toFixed(2)}`; }
    }

    if (numMonthsToPaySelect) numMonthsToPaySelect.addEventListener('change', calculatePaymentDetails);
    if (tenderAmountInput) tenderAmountInput.addEventListener('input', calculateChange);

    // --- MODAL LOGIC ---
    RORApp.closeSuccessModal = function() { const modal = document.getElementById('printOptionsModal'); if (modal) modal.style.display = 'none'; };
    const closeModalButton = document.querySelector('#printOptionsModal .close-modal-btn');
    if (closeModalButton) closeModalButton.addEventListener('click', RORApp.closeSuccessModal);
    window.addEventListener('click', function(event) { const modal = document.getElementById('printOptionsModal'); if (event.target == modal) RORApp.closeSuccessModal(); });
    const btnContinueToTenants = document.getElementById('btnContinueToTenants');
    if (btnContinueToTenants) { btnContinueToTenants.addEventListener('click', function() { window.location.href = 'tenants.php'; }); }
    const btnPrintContractModal = document.getElementById('btnPrintContractModal');
    if (btnPrintContractModal) { btnPrintContractModal.addEventListener('click', function() { const tenantId = document.getElementById('printOptionsModal').dataset.tenantId; if (tenantId && tenantId !== 'N/A') window.open(`print_contract.php?tenant_id=${tenantId}`, '_blank'); else alert('Tenant ID not available.'); }); }
    const btnPrintReceiptModal = document.getElementById('btnPrintReceiptModal');
    if (btnPrintReceiptModal) { btnPrintReceiptModal.addEventListener('click', function() { const paymentId = document.getElementById('printOptionsModal').dataset.paymentId; if (paymentId && paymentId !== 'N/A') window.open(`print_receipt.php?payment_id=${paymentId}`, '_blank'); else alert('Payment ID not available.'); }); }

    // --- VALIDATION ---
    RORApp.validateTab = function(tabId) {
        const tabContent = document.getElementById(tabId); if (!tabContent) return true; let isValid = true;
        tabContent.querySelectorAll('input[required]:not([disabled]), select[required]:not([disabled]), textarea[required]:not([disabled])').forEach(el => {
            el.classList.remove('invalid');
            const parentGroup = el.closest('.radio-group, .form-check');
            if (parentGroup) parentGroup.classList.remove('invalid-radio-group', 'invalid-check-group');
            if (!el.checkValidity()) { 
                isValid = false; 
                el.classList.add('invalid'); 
                if (parentGroup) { 
                    if (el.type === "radio") parentGroup.classList.add('invalid-radio-group'); 
                    if (el.type === "checkbox") parentGroup.classList.add('invalid-check-group'); 
                } 
            }
        });
        return isValid;
    };
    if (registrationForm) { registrationForm.addEventListener('submit', function(event) {
        let firstInvalidField = null; let firstInvalidTabId = null;
        for (const content of tabContents) { 
            const tabButton = document.querySelector(`.tab[data-tab="${content.id}"]`); 
            if (tabButton && tabButton.classList.contains('disabled')) { 
                content.querySelectorAll('.invalid, .invalid-radio-group, .invalid-check-group').forEach(el => el.classList.remove('invalid', 'invalid-radio-group', 'invalid-check-group')); 
                continue; 
            } 
            if (!RORApp.validateTab(content.id)) { 
                if (!firstInvalidTabId) { 
                    firstInvalidTabId = content.id; 
                    firstInvalidField = content.querySelector('.invalid, :invalid:not(fieldset)'); 
                } 
            } 
        }
        if (firstInvalidTabId) { 
            event.preventDefault(); 
            event.stopPropagation(); 
            const tabButtonToActivate = document.querySelector(`.tab[data-tab="${firstInvalidTabId}"]`); 
            if (tabButtonToActivate) RORApp.activateTab(tabButtonToActivate); 
            if (firstInvalidField) { 
                setTimeout(() => { 
                    firstInvalidField.focus({preventScroll:true}); 
                    firstInvalidField.scrollIntoView({ behavior: 'smooth', block: 'center' }); 
                }, 100); 
            } 
            const generalErrorDiv = document.querySelector('.form-container > .alert-danger'); 
            if (generalErrorDiv) { 
                if(!generalErrorDiv.innerHTML.includes('Please correct the errors indicated in red.')){ 
                    generalErrorDiv.innerHTML = '<strong>Please correct the errors indicated in red.</strong>' + (generalErrorDiv.innerHTML ? '<br>' + generalErrorDiv.innerHTML : ''); 
                } 
                generalErrorDiv.style.display = 'block'; 
                generalErrorDiv.scrollIntoView({ behavior: 'smooth', block: 'start' }); 
            } 
            return false; 
        }
        const submitButton = this.querySelector('button[type="submit"]'); 
        if(submitButton){ 
            submitButton.disabled = true; 
            submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Registering...'; 
        }
    }); }

    // --- INITIALIZATION ---
    function initializeForm() {
        updateEducationTabState();
        if ("<?= htmlspecialchars($form_data['school_id'] ?? '') ?>") schoolSelect.dataset.selectedValue = "<?= htmlspecialchars($form_data['school_id'] ?? '') ?>";
        if ("<?= htmlspecialchars($form_data['course_id'] ?? '') ?>") courseSelect.dataset.selectedValue = "<?= htmlspecialchars($form_data['course_id'] ?? '') ?>";
        if ("<?= htmlspecialchars($form_data['major_id'] ?? '') ?>") majorSelect.dataset.selectedValue = "<?= htmlspecialchars($form_data['major_id'] ?? '') ?>";
        if (schoolSelect.dataset.selectedValue && schoolSelect.querySelector(`option[value="${CSS.escape(schoolSelect.dataset.selectedValue)}"]`)) {
            schoolSelect.value = schoolSelect.dataset.selectedValue;
            schoolSelect.dispatchEvent(new Event('change'));
        }

        if ("<?= htmlspecialchars($form_data['school_year_select'] ?? '') ?>") schoolYearSelect.value = "<?= htmlspecialchars($form_data['school_year_select'] ?? '') ?>";
        if ("<?= htmlspecialchars($form_data['semester_select'] ?? '') ?>") semesterSelect.value = "<?= htmlspecialchars($form_data['semester_select'] ?? '') ?>";
        if (schoolYearSelect.value && semesterSelect.value) {
            handleTermChange().then(() => {
                const prevMonthBoard = "<?= htmlspecialchars($form_data['month_to_board_select'] ?? '') ?>";
                if (prevMonthBoard) { monthToBoardSelect.dataset.selectedValue = prevMonthBoard; if(monthToBoardSelect.querySelector(`option[value="${CSS.escape(prevMonthBoard)}"]`)){ monthToBoardSelect.value = prevMonthBoard; monthToBoardSelect.dispatchEvent(new Event('change')); } }

                const prevFloor = "<?= htmlspecialchars($form_data['floor_select_form'] ?? '') ?>";
                if (prevFloor) { floorSelect.dataset.selectedValue = prevFloor; if(floorSelect.querySelector(`option[value="${CSS.escape(prevFloor)}"]`)){ floorSelect.value = prevFloor; if(yearSemIdHidden.value) floorSelect.dispatchEvent(new Event('change')); } }

                if ("<?= htmlspecialchars($form_data['room_select_form'] ?? '') ?>") roomSelect.dataset.selectedValue = "<?= htmlspecialchars($form_data['room_select_form'] ?? '') ?>";
                if ("<?= htmlspecialchars($form_data['room_bed_id'] ?? '') ?>") bedSelect.dataset.selectedValue = "<?= htmlspecialchars($form_data['room_bed_id'] ?? '') ?>";
            });
        }

        // Ensure room type is processed
        const prevRoomType = "<?= htmlspecialchars($form_data['room_type_select'] ?? '') ?>";
        if (roomTypeSelect) {
            if (prevRoomType && roomTypeSelect.querySelector(`option[value="${CSS.escape(prevRoomType)}"]`)) {
                roomTypeSelect.value = prevRoomType;
            } else {
                roomTypeSelect.value = 'shared'; // Default to shared if no pre-selected value
            }
            roomTypeSelect.dispatchEvent(new Event('change')); // Trigger rent calculation
        }

        updateContractTenantName();
        updateContractRoomBedInfo();
        updateContractDurationDisplay();
        calculatePaymentDetails(); // Ensure payment details are calculated
        calculateChange();

        applianceCheckboxes.forEach(cb => { if (cb.checked) cb.dispatchEvent(new Event('change')); });

        let activeTabSet = false;
        <?php if (!empty($errors)):
            $first_error_key = array_key_first($errors);
            $field_to_tab_map = [
                'first_name' => 'personal', 'last_name' => 'personal', 'gender' => 'personal', 'dob' => 'personal', 'email' => 'personal', 'phone' => 'personal', 'address' => 'personal', 'is_student' => 'personal',
                'student_id' => 'education', 'year_level' => 'education', 'school_id' => 'education', 'course_id' => 'education', 'major_id' => 'education',
                'contact_person' => 'emergency', 'relationship' => 'emergency', 'emergency_phone' => 'emergency',
                'school_year_select' => 'board', 'semester_select' => 'board', 'month_to_board_select' => 'board', 'floor_select_form' => 'board', 'room_select_form' => 'board', 'room_bed_id' => 'board', 'year_sem_id_hidden' => 'board', 'date_boarded_hidden' => 'board', 'num_of_months_stay_hidden' => 'board',
                'witness1_name' => 'contract', 'witness2_name' => 'contract', 'contract_agree' => 'contract',
                'num_months_to_pay' => 'payment', 'tender_amount' => 'payment', 'payment_calc' => 'payment',
                'db_insert_tenant' => 'personal', 'db_insert_student' => 'education',
                'db_connection' => 'personal', 'db_fetch_schools' => 'personal',
                'transaction_error' => 'payment'
            ];
            $error_tab_id = $field_to_tab_map[$first_error_key] ?? 'personal';
        ?>
            const errorTabButton = document.querySelector('.tab[data-tab="<?= $error_tab_id ?>"]');
            if (errorTabButton && !errorTabButton.classList.contains('disabled')) {
                RORApp.activateTab(errorTabButton);
                activeTabSet = true;
                const errorDisplay = document.querySelector('.form-container > .alert-danger');
                if(errorDisplay) errorDisplay.scrollIntoView({behavior: 'smooth', block: 'start'});
            }
        <?php endif; ?>
        if (!activeTabSet) { const firstEnabledTab = document.querySelector('.tab:not(.disabled)'); if (firstEnabledTab) RORApp.activateTab(firstEnabledTab); }
    }
    initializeForm();
});
</script>
<?php include 'footer.php'; ob_flush()?>