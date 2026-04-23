<?php
include 'header.php'; // Include header if needed

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Fetch school years and semesters
$school_years = $conn->query("SELECT sy_id, academic_year FROM school_year ORDER BY academic_year DESC");
$semesters = $conn->query("SELECT semester_id, semester_label FROM semesters");
$current_date = date('Y-m-d');

// Handle migration form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['migrate'])) {
    $selected_tenants = $_POST['tenant_ids'] ?? [];
    $source_sy_id = (int)$_POST['source_sy_id'];
    $source_semester_id = (int)$_POST['source_semester_id'];
    $target_sy_id = (int)$_POST['target_sy_id'];
    $target_semester_id = (int)$_POST['target_semester_id'];
    $contract_date = $_POST['contract_date'] ?? $current_date;
    $errors = [];
    $success_count = 0;

    // Get target year_sem_id
    $stmt = $conn->prepare("SELECT year_sem_id FROM year_sem WHERE sy_id = ? AND semester_id = ?");
    $stmt->bind_param("ii", $target_sy_id, $target_semester_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $target_year_sem_id = $row['year_sem_id'];
    } else {
        $errors[] = "Invalid target school year/semester combination.";
    }

    // Get source year_sem_id
    $stmt->bind_param("ii", $source_sy_id, $source_semester_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $source_year_sem_id = $row['year_sem_id'];
    } else {
        $errors[] = "Invalid source school year/semester combination.";
    }

    // Determine num_of_months_stay based on target semester
    $stmt = $conn->prepare("SELECT semester_label FROM semesters WHERE semester_id = ?");
    $stmt->bind_param("i", $target_semester_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $semester_label = $result->fetch_assoc()['semester_label'];
    $num_of_months_stay = ($semester_label == 'Summer') ? 2 : 5;

    if (empty($selected_tenants)) {
        $errors[] = "No tenants selected for migration.";
    } elseif ($source_sy_id == $target_sy_id && $source_semester_id == $target_semester_id) {
        $errors[] = "Source and target school year/semester cannot be the same.";
    } else {
        foreach ($selected_tenants as $tenant_id) {
            // Fetch current board_info
            $stmt = $conn->prepare("SELECT board_id, room_bed_id FROM board_info WHERE tenant_id = ? AND year_sem_id = ?");
            $stmt->bind_param("ii", $tenant_id, $source_year_sem_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($row = $result->fetch_assoc()) {
                $board_id = $row['board_id'];
                $room_bed_id = $row['room_bed_id'];

                // Check if bed is available in target year/sem
                $stmt_check = $conn->prepare("SELECT board_id FROM board_info WHERE room_bed_id = ? AND year_sem_id = ?");
                $stmt_check->bind_param("ii", $room_bed_id, $target_year_sem_id);
                $stmt_check->execute();
                if ($stmt_check->get_result()->num_rows > 0) {
                    $errors[] = "Bed for tenant ID $tenant_id is already occupied in the target year/semester.";
                    continue;
                }

                // Update board_info
                $stmt_update = $conn->prepare("UPDATE board_info SET year_sem_id = ?, num_of_months_stay = ? WHERE board_id = ?");
                $stmt_update->bind_param("iii", $target_year_sem_id, $num_of_months_stay, $board_id);
                if ($stmt_update->execute()) {
                    // Update contract
                    $stmt_contract = $conn->prepare("UPDATE contracts SET contract_date = ?, year_sem_id = ? WHERE tenant_id = ? AND year_sem_id = ?");
                    $stmt_contract->bind_param("siii", $contract_date, $target_year_sem_id, $tenant_id, $source_year_sem_id);
                    if ($stmt_contract->execute()) {
                        // Log migration
                        $stmt_migration = $conn->prepare("INSERT INTO migration_history (tenant_id, source_year_sem_id, target_year_sem_id, migration_date) VALUES (?, ?, ?, ?)");
                        $stmt_migration->bind_param("iiis", $tenant_id, $source_year_sem_id, $target_year_sem_id, $current_date);
                        $stmt_migration->execute();
                        $success_count++;
                    } else {
                        $errors[] = "Failed to update contract for tenant ID $tenant_id.";
                    }
                } else {
                    $errors[] = "Failed to update board_info for tenant ID $tenant_id.";
                }
            } else {
                $errors[] = "No board_info found for tenant ID $tenant_id in selected year/semester.";
            }
        }
    }

    if ($success_count > 0) {
        $_SESSION['success'] = "Successfully migrated $success_count tenant(s).";
    }
    if (!empty($errors)) {
        $_SESSION['errors'] = $errors;
    }
    header("Location: migrate_tenants.php");
    exit();
}

// Fetch recent migrations
$recent_migrations = $conn->query("
    SELECT mh.migration_id, mh.migration_date, CONCAT(t.first_name, ' ', t.last_name) AS tenant_name,
           sy1.academic_year AS source_year, s1.semester_label AS source_sem,
           sy2.academic_year AS target_year, s2.semester_label AS target_sem
    FROM migration_history mh
    JOIN tenants t ON mh.tenant_id = t.tenant_id
    JOIN year_sem ys1 ON mh.source_year_sem_id = ys1.year_sem_id
    JOIN school_year sy1 ON ys1.sy_id = sy1.sy_id
    JOIN semesters s1 ON ys1.semester_id = s1.semester_id
    JOIN year_sem ys2 ON mh.target_year_sem_id = ys2.year_sem_id
    JOIN school_year sy2 ON ys2.sy_id = sy2.sy_id
    JOIN semesters s2 ON ys2.semester_id = s2.semester_id
    ORDER BY mh.migration_date DESC
    LIMIT 10
");
?>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            background-color: #1A1A2E;
            color: #E6E6FA;
        }
        h1 {
            color: #E6E6FA;
            font-weight: 600;
            text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .card {
            background-color: #2A2A3E;
            border: 2px solid #8367C7;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
            margin-bottom: 30px;
            overflow: hidden;
        }
        .card-header {
            background:  #8367C7;
            color: #FFFFFF;
            font-weight: 600;
            padding: 15px 20px;
            border-bottom: none;
            border-radius: 12px 12px 0 0;
        }
        .card-body {
            padding: 20px;
        }
        .table {
            background-color: #2A2A3E;
            color: #E6E6FA;
            border-radius: 10px;
            overflow: hidden;
            
        }
        .table-bordered {
            border: 1px solid #6B4EA6;
        }
        .table th {
            background:  #8367C7;
            color: #FFFFFF;
            border-color: 1px solid #A68DE8;
            position: sticky;
            top: 0;
            z-index: 1;
        }
        .table td {
            border-color: #6B4EA6;
            transition: background-color 0.3s;
        }
        .table tr:hover {
            background-color: #3A3A4E;
            transform: scale(1.01);
            transition: transform 0.2s;
        }
        .table-responsive {
            max-height: 400px;
            border-radius: 10px;
        }
        .form-control, .form-select {
            background-color: #3A3A4E;
            color: #E6E6FA;
            border: 1px solid #8367C7;
            border-radius: 8px;
            padding: 10px;
            transition: all 0.3s;
        }
        .form-control:focus, .form-select:focus {
            background-color: #3A3A4E;
            color: #E6E6FA;
            border-color: #A68DE8;
            box-shadow: 0 0 8px rgba(166, 141, 232, 0.5);
        }
        .form-control::placeholder {
            color: #BBBBBB;
        }
        .btn-primary {
            background:  #8367C7;
            border: none;
            border-radius: 8px;
            padding: 10px 20px;
            font-weight: 600;
            transition: all 0.3s;
        }
        .btn-primary:hover {
            background:  #6B4EA6;
            transform: scale(1.05);
        }
        .alert-success {
            background-color: #2A2A3E;
            color: #28A745;
            border: 1px solid #28A745;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }
        .alert-danger {
            background-color: #2A2A3E;
            color: #DC3545;
            border: 1px solid #DC3545;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }
        .form-label {
            color: #E6E6FA;
            font-weight: 400;
            
        }
        .input-group-text {
            background-color: #8367C7;
            color: #FFFFFF;
            border: 1px solid #6B4EA6;
            border-radius: 8px 0 0 8px;
        }
        #tenantTable:empty::after {
            content: 'Please select a school year and semester to load tenants.';
            display: block;
            text-align: center;
            padding: 20px;
            color: #E6E6FA;
        }
    </style>
        <h1><i class="fas fa-users"></i> Migrate Tenants</h1>

        <!-- Display Messages -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        <?php if (isset($_SESSION['errors'])): ?>
            <?php foreach ($_SESSION['errors'] as $error): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endforeach; unset($_SESSION['errors']); ?>
        <?php endif; ?>

        <!-- Migration Form -->
        <div class="card">
            <div class="card-header"><i class="fas fa-arrow-right me-2"></i>Migrate Tenants</div>
            <div class="card-body">
                <form id="migrateForm" method="POST" action="migrate_tenants.php">
                    <div class="row mb-4">
                        <div class="col-md-3 mb-3">
                            <label for="source_sy_id" class="form-label">Source School Year</label>
                            <select name="source_sy_id" id="source_sy_id" class="form-select" required>
                                <option value="">Select School Year</option>
                                <?php while ($sy = $school_years->fetch_assoc()): ?>
                                    <option value="<?php echo $sy['sy_id']; ?>"><?php echo $sy['academic_year']; ?></option>
                                <?php endwhile; $school_years->data_seek(0); ?>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="source_semester_id" class="form-label">Source Semester</label>
                            <select name="source_semester_id" id="source_semester_id" class="form-select" required>
                                <option value="">Select Semester</option>
                                <?php while ($sem = $semesters->fetch_assoc()): ?>
                                    <option value="<?php echo $sem['semester_id']; ?>"><?php echo $sem['semester_label']; ?></option>
                                <?php endwhile; $semesters->data_seek(0); ?>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="target_sy_id" class="form-label">Target School Year</label>
                            <select name="target_sy_id" id="target_sy_id" class="form-select" required>
                                <option value="">Select School Year</option>
                                <?php while ($sy = $school_years->fetch_assoc()): ?>
                                    <option value="<?php echo $sy['sy_id']; ?>"><?php echo $sy['academic_year']; ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="col-md-3 mb-3">
                            <label for="target_semester_id" class="form-label">Target Semester</label>
                            <select name="target_semester_id" id="target_semester_id" class="form-select" required>
                                <option value="">Select Semester</option>
                                <?php while ($sem = $semesters->fetch_assoc()): ?>
                                    <option value="<?php echo $sem['semester_id']; ?>"><?php echo $sem['semester_label']; ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-4">
                        <div class="col-md-6 mb-3">
                            <label for="contract_date" class="form-label">Contract Date</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-calendar-alt"></i></span>
                                <input type="date" name="contract_date" id="contract_date" class="form-control" value="<?php echo $current_date; ?>" required>
                            </div>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="search_tenant" class="form-label">Search Tenant</label>
                            <div class="input-group">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="text" id="search_tenant" class="form-control" placeholder="Search by tenant name...">
                            </div>
                        </div>
                    </div>

                    <!-- Tenant List -->
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead>
                                <tr>
                                    <th><input type="checkbox" id="selectAll"></th>
                                    <th>Tenant Name</th>
                                    <th>Room</th>
                                    <th>Bed</th>
                                    <th>Current Year/Semester</th>
                                </tr>
                            </thead>
                            <tbody id="tenantTable">
                                <!-- Populated via JavaScript -->
                            </tbody>
                        </table>
                    </div>
                    <button type="submit" name="migrate" class="btn btn-primary mt-3"><i class="fas fa-arrow-right me-2"></i>Migrate Selected Tenants</button>
                </form>
            </div>
        </div>

        <!-- Recent Migrations -->
        <div class="card">
            <div class="card-header"><i class="fas fa-exchange-alt me-2"></i>Recent Migrations</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered">
                        <thead>
                            <tr>
                                <th>Tenant Name</th>
                                <th>Source Year/Sem</th>
                                <th>Target Year/Sem</th>
                                <th>Migration Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($migration = $recent_migrations->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($migration['tenant_name']); ?></td>
                                    <td><?php echo $migration['source_year'] . ' - ' . $migration['source_sem']; ?></td>
                                    <td><?php echo $migration['target_year'] . ' - ' . $migration['target_sem']; ?></td>
                                    <td><?php echo $migration['migration_date']; ?></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script>
        $(document).ready(function() {
            // Select All Checkbox
            $('#selectAll').on('change', function() {
                $('input[name="tenant_ids[]"]').prop('checked', this.checked);
            });

            // Fetch tenants based on source school year and semester
            function fetchTenants() {
                let sy_id = $('#source_sy_id').val();
                let semester_id = $('#source_semester_id').val();
                if (sy_id && semester_id) {
                    $.ajax({
                        url: 'get_tenants_for_migration.php',
                        method: 'POST',
                        data: { sy_id: sy_id, semester_id: semester_id },
                        success: function(data) {
                            $('#tenantTable').html(data);
                            applySearchFilter();
                            if (!data.includes('<tr')) {
                                $('#tenantTable').html('<tr><td colspan="5">No tenants loaded. Check server logs or ensure tenants exist for this period.</td></tr>');
                            }
                        },
                        error: function(xhr, status, error) {
                            console.error('AJAX Error:', status, error);
                            $('#tenantTable').html('<tr><td colspan="5">Error fetching tenants. Check console for details.</td></tr>');
                        }
                    });
                } else {
                    $('#tenantTable').html('');
                }
            }

            // Trigger fetch on change of source school year or semester
            $('#source_sy_id, #source_semester_id').on('change', fetchTenants);

            // Search tenant functionality
            function applySearchFilter() {
                let search = $('#search_tenant').val().toLowerCase();
                $('#tenantTable tr').each(function() {
                    let tenantName = $(this).find('td:eq(1)').text().toLowerCase();
                    $(this).toggle(tenantName.includes(search));
                });
            }

            $('#search_tenant').on('input', applySearchFilter);

            // Validate form before submission
            $('#migrateForm').on('submit', function(e) {
                if ($('input[name="tenant_ids[]"]:checked').length === 0) {
                    alert('Please select at least one tenant to migrate.');
                    e.preventDefault();
                }
                if ($('#source_sy_id').val() === $('#target_sy_id').val() && 
                    $('#source_semester_id').val() === $('#target_semester_id').val()) {
                    alert('Source and target school year/semester cannot be the same.');
                    e.preventDefault();
                }
                if (!$('#source_sy_id').val() || !$('#source_semester_id').val() || 
                    !$('#target_sy_id').val() || !$('#target_semester_id').val()) {
                    alert('Please select both source and target school year and semester.');
                    e.preventDefault();
                }
            });
        });
    </script>
    <?php include 'footer.php'; // Include footer if needed ?>