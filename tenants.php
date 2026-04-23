<?php
// tenants.php
include 'header.php';

// Modified getTenants function with separate school year and semester filters
function getTenants($conn, $sortField = 't.last_name', $sortDir = 'ASC', $floorFilter = null, $roomFilter = null, $statusFilter = null, $schoolYearFilter = null, $semesterFilter = null) {
    // Input validation/sanitization
    $allowedSortFields = ['t.last_name', 'r.room_num', 'ys.sy_id', 'lp.monthly_bill', 'name', 'room', 'academic_year', 'rent'];
    if (!in_array($sortField, $allowedSortFields)) {
        $sortField = 't.last_name';
    }
    $sortDir = strtoupper($sortDir) === 'DESC' ? 'DESC' : 'ASC';
    $floorFilterSanitized = $floorFilter ? mysqli_real_escape_string($conn, $floorFilter) : null;
    $roomFilterSanitized = $roomFilter ? (int)$roomFilter : null;
    $schoolYearFilterSanitized = $schoolYearFilter ? (int)$schoolYearFilter : null;
    $semesterFilterSanitized = $semesterFilter ? (int)$semesterFilter : null;
    $statusFilterSanitized = $statusFilter ? mysqli_real_escape_string($conn, $statusFilter) : null;

    $latestBoardInfoSubquery = "
        SELECT tenant_id, MAX(date_boarded) as latest_date_boarded
        FROM board_info
        GROUP BY tenant_id
    ";

    $latestPaymentSubquery = "
        SELECT
            p1.tenant_id,
            p1.payment_date AS latest_payment_date,
            p1.monthly_bill
        FROM payment p1
        INNER JOIN (
            SELECT tenant_id, MAX(payment_id) AS max_payment_id
            FROM payment
            GROUP BY tenant_id
        ) p2 ON p1.tenant_id = p2.tenant_id AND p1.payment_id = p2.max_payment_id
    ";

    // Base query with school year and semester filters
    $baseQuery = "
        SELECT
            t.tenant_id,
            CONCAT(t.first_name, ' ', t.last_name) AS name,
            t.mobile_num,
            f.floor_num AS floor,
            r.room_num AS room,
            b.bed_num AS bed,
            sy.academic_year AS academic_year,
            s.semester_label AS semester,
            lp.monthly_bill AS rent,
            c.status AS contract_status,
            lbi.latest_date_boarded,
            lp.latest_payment_date
        FROM
            tenants t
        LEFT JOIN
            ($latestBoardInfoSubquery) lbi ON t.tenant_id = lbi.tenant_id
        LEFT JOIN
            board_info bi ON t.tenant_id = bi.tenant_id AND bi.date_boarded = lbi.latest_date_boarded
        LEFT JOIN
            room_beds rb ON bi.room_bed_id = rb.room_bed_id
        LEFT JOIN
            rooms r ON rb.room_id = r.room_id
        LEFT JOIN
            floors f ON r.floor_id = f.floor_id
        LEFT JOIN
            beds b ON rb.bed_id = b.bed_id
        LEFT JOIN
            year_sem ys ON bi.year_sem_id = ys.year_sem_id
        LEFT JOIN
            school_year sy ON ys.sy_id = sy.sy_id
        LEFT JOIN
            semesters s ON ys.semester_id = s.semester_id
        LEFT JOIN
            ($latestPaymentSubquery) lp ON t.tenant_id = lp.tenant_id
        LEFT JOIN (
            SELECT c_inner.*
            FROM contracts c_inner
            INNER JOIN (
                SELECT tenant_id, MAX(contract_id) as max_contract_id
                FROM contracts
                GROUP BY tenant_id
            ) c_latest ON c_inner.tenant_id = c_latest.tenant_id AND c_inner.contract_id = c_latest.max_contract_id
        ) c ON t.tenant_id = c.tenant_id
        WHERE 1=1";

    // Apply filters
    if ($floorFilterSanitized) {
        $baseQuery .= " AND f.floor_num LIKE '" . $floorFilterSanitized . "%'";
    }
    if ($roomFilterSanitized) {
        $baseQuery .= " AND r.room_num = " . $roomFilterSanitized;
    }
    if ($schoolYearFilterSanitized) {
        $baseQuery .= " AND ys.sy_id = " . $schoolYearFilterSanitized;
    }
    if ($semesterFilterSanitized) {
        $baseQuery .= " AND ys.semester_id = " . $semesterFilterSanitized;
    }

    // Intermediate query for calculated status
    $queryWithStatus = "SELECT BaseData.*,
                        CASE
                            WHEN contract_status IS NOT NULL AND contract_status != 'Active' THEN 'Inactive'
                            WHEN latest_date_boarded IS NOT NULL AND ( (latest_payment_date IS NOT NULL AND DATEDIFF(CURRENT_DATE, latest_payment_date) > 30) OR (latest_payment_date IS NULL AND contract_status = 'Active') ) THEN 'Overdue'
                            WHEN latest_date_boarded IS NOT NULL AND latest_payment_date IS NOT NULL AND DATEDIFF(CURRENT_DATE, latest_payment_date) <= 30 AND contract_status = 'Active' THEN 'Paid'
                            WHEN contract_status = 'Active' AND latest_date_boarded IS NULL THEN 'Inactive'
                            WHEN latest_date_boarded IS NOT NULL AND contract_status = 'Active' THEN 'Paid'
                            ELSE 'Inactive'
                        END AS calculated_status
                   FROM ($baseQuery) AS BaseData";

    // Outermost query with status filter
    $finalQuery = "SELECT * FROM ($queryWithStatus) AS DataWithStatus";

    $whereClausesForFinalQuery = [];
    if ($statusFilterSanitized) {
        if ($statusFilterSanitized === 'active') {
            $whereClausesForFinalQuery[] = "DataWithStatus.calculated_status IN ('Paid', 'Overdue')";
        } elseif ($statusFilterSanitized === 'inactive') {
            $whereClausesForFinalQuery[] = "DataWithStatus.calculated_status = 'Inactive'";
        } elseif ($statusFilterSanitized === 'overdue') {
            $whereClausesForFinalQuery[] = "DataWithStatus.calculated_status = 'Overdue'";
        } elseif ($statusFilterSanitized === 'paid') {
            $whereClausesForFinalQuery[] = "DataWithStatus.calculated_status = 'Paid'";
        }
    }

    if (!empty($whereClausesForFinalQuery)) {
        $finalQuery .= " WHERE " . implode(" AND ", $whereClausesForFinalQuery);
    }

    // Sort logic: Prioritize active tenants, then user-specified sort
    $orderByField = $sortField;
    $sortFieldMapping = [
        't.last_name' => 'name',
        'r.room_num' => 'room',
        'ys.sy_id' => 'academic_year',
        'lp.monthly_bill' => 'rent'
    ];
    if (array_key_exists($sortField, $sortFieldMapping)) {
        $orderByField = $sortFieldMapping[$sortField];
    } elseif (!in_array($sortField, ['name', 'room', 'academic_year', 'rent'])) {
        $orderByField = 'name';
    }
    $finalQuery .= " ORDER BY 
        CASE 
            WHEN calculated_status IN ('Paid', 'Overdue') THEN 0 
            ELSE 1 
        END ASC,
        $orderByField $sortDir,
        name ASC";

    $result = mysqli_query($conn, $finalQuery);

    if (!$result) {
        error_log("SQL Error in getTenants: " . mysqli_error($conn) . " | Query: " . $finalQuery);
        return false;
    }
    return $result;
}

// Fetch school year options
$schoolYearOptions = [];
if ($conn) {
    $syQuery = "SELECT sy_id, academic_year FROM school_year ORDER BY academic_year DESC";
    $syResult = mysqli_query($conn, $syQuery);
    if ($syResult) {
        while ($row = mysqli_fetch_assoc($syResult)) {
            $schoolYearOptions[] = [
                'sy_id' => $row['sy_id'],
                'academic_year' => htmlspecialchars($row['academic_year'])
            ];
        }
        mysqli_free_result($syResult);
    } else {
        error_log("Error fetching school year options in tenants.php: " . mysqli_error($conn));
    }
}
$schoolYearOptionsJSON = json_encode($schoolYearOptions);

// Fetch semester options
$semesterOptions = [];
if ($conn) {
    $semQuery = "SELECT semester_id, semester_label FROM semesters ORDER BY semester_id ASC";
    $semResult = mysqli_query($conn, $semQuery);
    if ($semResult) {
        while ($row = mysqli_fetch_assoc($semResult)) {
            $semesterOptions[] = [
                'semester_id' => $row['semester_id'],
                'semester_label' => htmlspecialchars($row['semester_label'])
            ];
        }
        mysqli_free_result($semResult);
    } else {
        error_log("Error fetching semester options in tenants.php: " . mysqli_error($conn));
    }
}
$semesterOptionsJSON = json_encode($semesterOptions);

// Fetch room options
$roomOptions = [];
if ($conn) {
    $roomQuery = "SELECT room_id, room_num FROM rooms ORDER BY room_num ASC";
    $roomResult = mysqli_query($conn, $roomQuery);
    if ($roomResult) {
        while ($row = mysqli_fetch_assoc($roomResult)) {
            $roomOptions[] = [
                'room_id' => $row['room_id'],
                'room_num' => htmlspecialchars($row['room_num'])
            ];
        }
        mysqli_free_result($roomResult);
    } else {
        error_log("Error fetching room options in tenants.php: " . mysqli_error($conn));
    }
}
$roomOptionsJSON = json_encode($roomOptions);

// Get URL parameters
$sortField = isset($_GET['sort']) ? $_GET['sort'] : 't.last_name';
$sortDir = isset($_GET['dir']) ? $_GET['dir'] : 'ASC';
$floorFilter = isset($_GET['floor']) ? $_GET['floor'] : null;
$roomFilter = isset($_GET['room']) ? $_GET['room'] : null;
$statusFilter = isset($_GET['status']) ? $_GET['status'] : null;
$schoolYearFilter = isset($_GET['sy']) ? $_GET['sy'] : null;
$semesterFilter = isset($_GET['sem']) ? $_GET['sem'] : null;

// Call getTenants with new parameters
$result = getTenants($conn, $sortField, $sortDir, $floorFilter, $roomFilter, $statusFilter, $schoolYearFilter, $semesterFilter);
?>

<div class="container">
    <div class="header">
        <div class="head">
            <h1>Tenant Management</h1>
            <p>View and manage all your boardinghouse tenants</p>
        </div>
        <div class="header-actions">
            <button class="bttn btn-report" onclick="ShowOptionsPrintAvtiveorOverdueorEtc()">
                <i class="fas fa-print"></i> Print Report
            </button>
            <a href="register.php" class="bttn btn-new" id="addTenantBtn">
                <i class="fas fa-plus"></i> Add New Tenant
            </a>
        </div>
    </div>

    <div class="search-filter">
        <div class="search-box">
            <div class="tenantSearch">
                <i class="fa fa-search"></i>
                <input type="text" id="searchInput" name="search" placeholder="Search tenants by name, mobile, location...">
            </div>
        </div>

        <div class="filter-options">
            <select id="statusFilter" onchange="filterByStatus(this.value)">
                <option value="">All Statuses</option>
                <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active (Paid & Overdue)</option>
                <option value="paid" <?= $statusFilter === 'paid' ? 'selected' : '' ?>>Paid</option>
                <option value="overdue" <?= $statusFilter === 'overdue' ? 'selected' : '' ?>>Overdue</option>
                <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>

            <select id="floorFilter" onchange="filterByFloor(this.value)">
                <option value="">All Floors</option>
                <?php
                $floorQuery = "SELECT DISTINCT floor_num FROM floors ORDER BY floor_num ASC";
                $floorResult = mysqli_query($conn, $floorQuery);
                if ($floorResult) {
                    while ($floorRow = mysqli_fetch_assoc($floorResult)) {
                        $floorNumDisplay = htmlspecialchars($floorRow['floor_num']);
                        $floorNumValue = preg_replace('/[^0-9]/', '', $floorRow['floor_num']);
                        $selected = ($floorFilter == $floorNumValue) ? 'selected' : '';
                        echo "<option value='{$floorNumValue}' {$selected}>Floor {$floorNumDisplay}</option>";
                    }
                    mysqli_free_result($floorResult);
                }
                ?>
            </select>

            <select id="roomFilter" onchange="filterByRoom(this.value)">
                <option value="">All Rooms</option>
                <?php
                foreach ($roomOptions as $option) {
                    $selected = ($roomFilter == $option['room_num']) ? 'selected' : '';
                    echo "<option value='{$option['room_num']}' {$selected}>Room {$option['room_num']}</option>";
                }
                ?>
            </select>

            <select id="schoolYearFilter" onchange="filterBySchoolYear(this.value)">
                <option value="">All School Years</option>
                <?php
                foreach ($schoolYearOptions as $option) {
                    $selected = ($schoolYearFilter == $option['sy_id']) ? 'selected' : '';
                    echo "<option value='{$option['sy_id']}' {$selected}>S.Y. {$option['academic_year']}</option>";
                }
                ?>
            </select>

            <select id="semesterFilter" onchange="filterBySemester(this.value)">
                <option value="">All Semesters</option>
                <?php
                foreach ($semesterOptions as $option) {
                    $selected = ($semesterFilter == $option['semester_id']) ? 'selected' : '';
                    echo "<option value='{$option['semester_id']}' {$selected}>{$option['semester_label']}</option>";
                }
                ?>
            </select>

            <div class="dropdown" id="sortDropdown">
                <button class="dropdown-btn" id="dropdownBtn">
                    <i class="fa fa-filter"></i>
                    <span id="currentSortIndicator">(Name, Asc)</span>
                </button>
                <div class="dropdown-content" id="dropdownMenu">
                    <div class="sort-section">
                        <div class="sort-header">Sort By:</div>
                        <button class="sort-option" data-sort="t.last_name" onclick="applySort('t.last_name')"><i class="fas fa-user"></i> Name <span class="checkmark"><i class="fas fa-check"></i></span></button>
                        <button class="sort-option" data-sort="r.room_num" onclick="applySort('r.room_num')"><i class="fas fa-door-open"></i> Room <span class="checkmark"><i class="fas fa-check"></i></span></button>
                        <button class="sort-option" data-sort="ys.sy_id" onclick="applySort('ys.sy_id')"><i class="fas fa-calendar-alt"></i> School Year <span class="checkmark"><i class="fas fa-check"></i></span></button>
                        <button class="sort-option" data-sort="lp.monthly_bill" onclick="applySort('lp.monthly_bill')"><i class="fas fa-money-bill"></i> Rent <span class="checkmark"><i class="fas fa-check"></i></span></button>
                    </div>
                    <hr style="margin: 8px 0; border: 0; border-top: 1px solid #e0e0e0;">
                    <div class="sort-section">
                        <div class="sort-header">Direction:</div>
                        <button class="sort-direction" data-dir="ASC" onclick="applySort(null, 'ASC')"><i class="fas fa-arrow-up"></i> Ascending <span class="checkmark"><i class="fas fa-check"></i></span></button>
                        <button class="sort-direction" data-dir="DESC" onclick="applySort(null, 'DESC')"><i class="fas fa-arrow-down"></i> Descending <span class="checkmark"><i class="fas fa-check"></i></span></button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="tenant-table-container">
        <table class="tenant-table">
            <thead>
                <tr>
                    <th></th>
                    <th>Name / Mobile</th>
                    <th>Location (Flr, Rm, Bed)</th>
                    <th>School Year / Semester</th>
                    <th>Rent</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php
                if ($result && mysqli_num_rows($result) > 0) {
                    while ($tenant = mysqli_fetch_assoc($result)) {
                        $paymentStatusClass = strtolower($tenant['calculated_status']);
                        $statusText = ucfirst($tenant['calculated_status']);
                        $name = htmlspecialchars($tenant['name'] ?? 'N/A');
                        $mobile = htmlspecialchars($tenant['mobile_num'] ?? 'N/A');
                        $floor = htmlspecialchars($tenant['floor'] ?? '-');
                        $room = htmlspecialchars($tenant['room'] ?? '-');
                        $bed = htmlspecialchars($tenant['bed'] ?? '-');
                        $academicYear = htmlspecialchars($tenant['academic_year'] ?? 'N/A');
                        $semester = htmlspecialchars($tenant['semester'] ?? 'N/A');
                        $rent = ($tenant['rent'] !== null) ? '₱' . number_format((float)$tenant['rent'], 2) : 'N/A';
                        $tenantId = intval($tenant['tenant_id']);

                        echo "<tr>";
                        echo "<td class='icon-cell'><i class='fas fa-user-circle'></i></td>";
                        echo "<td><strong>" . $name . "</strong><br><small>" . $mobile . "</small></td>";
                        echo "<td>Flr ". $floor . ", Rm " . $room . ", Bed " . $bed . "</td>";
                        echo "<td>" . $academicYear . " / " . $semester . "</td>";
                        echo "<td>" . $rent . "</td>";
                        echo "<td><span class='status-badge status-" . $paymentStatusClass . "'>" . $statusText . "</span></td>";
                        echo "<td class='actions-cell'>";
                        echo "<div class='tooltip-container'>";
                        echo "<button class='action-btn' onclick='openActionModal(" . $tenantId . ")' " . ($tenant['calculated_status'] === 'Inactive' ? 'disabled' : '') . "><i class='fa fa-ellipsis'></i></button>";
                        echo "<span class='tooltip'>Actions</span>";
                        echo "</div>";
                        echo "</td>";
                        echo "</tr>";
                    }
                } else {
                    $message = ($result === false) ? "Error retrieving tenant data." : "No tenants found matching your criteria.";
                    echo "<tr><td colspan='7' class='no-data'>" . $message . "</td></tr>";
                }
                ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Action Modal -->
<div id="actionModal" class="modal action-modal">
    <div class="modal-content action-modal-content">
        <div class="modal-header">
            <h2 class="modal-title">Tenant Actions</h2>
            <span class="close-modal" onclick="closeActionModal()">×</span>
        </div>
        <div class="modal-body">
            <input type="hidden" id="modalTenantId">
            <ul class="action-list">
                <li><a href="javascript:void(0);" onclick="viewProfile(document.getElementById('modalTenantId').value); closeActionModal();"><i class="fas fa-user"></i> View Profile</a></li>
                <li><a href="javascript:void(0);" onclick="printContract(document.getElementById('modalTenantId').value); closeActionModal();"><i class="fas fa-file-contract"></i> Print Contract</a></li>
                <li><a href="javascript:void(0);" onclick="manageLease(document.getElementById('modalTenantId').value); closeActionModal();"><i class="fas fa-file-signature"></i> Manage Lease</a></li>
                <li><a href="javascript:void(0);" onclick="updateRoomBed(document.getElementById('modalTenantId').value); closeActionModal();"><i class="fas fa-bed"></i> Update Room or Bed</a></li>
            </ul>
        </div>
        <div class="modal-actions">
            <button class="btn-modal btn-modal-secondary" onclick="closeActionModal()">Cancel</button>
        </div>
    </div>
</div>

<!-- Print Options Modal -->
<div id="printOptionsModal" class="modal print-modal">
    <div class="modal-content print-modal-content">
        <div class="modal-header">
            <h2 class="modal-title"><i class="fas fa-file-alt"></i> Generate Tenant Report</h2>
            <span class="close-modal" onclick="closePrintModal()">×</span>
        </div>
        <div class="modal-body">
            <div class="option-group">
                <h3 style="margin-bottom: 10px;"><i class="fa fa-calendar"></i> Report Period</h3>
                <div class="form-group" style="margin-bottom: 12px;">
                    <label for="reportSchoolYear" style="display: block; margin-bottom: 4px; font-weight: 500;">School Year:</label>
                    <select id="reportSchoolYear" name="reportSchoolYear" class="form-control">
                        <option value="" selected><i class="fas fa-globe"></i> All School Years</option>
                        <?php
                        foreach ($schoolYearOptions as $option) {
                            echo "<option value='{$option['sy_id']}' data-sy-text='{$option['academic_year']}'>S.Y. {$option['academic_year']}</option>";
                        }
                        ?>
                    </select>
                </div>
                <div class="form-group" style="margin-bottom: 12px;">
                    <label for="reportSemester" style="display: block; margin-bottom: 4px; font-weight: 500;">Semester:</label>
                    <select id="reportSemester" name="reportSemester" class="form-control">
                        <option value="" selected><i class="fas fa-globe"></i> All Semesters</option>
                        <?php
                        foreach ($semesterOptions as $option) {
                            echo "<option value='{$option['semester_id']}' data-sem-text='{$option['semester_label']}'>{$option['semester_label']}</option>";
                        }
                        ?>
                    </select>
                </div>
                <!-- REMOVED: Report As Of Date section -->
            </div>

            <div class="option-group">
                <h3 style="margin-bottom: 10px;"><i class="fas fa-filter"></i> Filter By Status</h3>
                <div class="form-group" style="margin-bottom: 6px;">
                    <input type="radio" id="printFilterAll" name="printFilter" value="all" checked style="margin-right: 5px;">
                    <label for="printFilterAll" style="font-weight: normal;"><i class="fas fa-users"></i> All Tenants</label>
                </div>
                <div class="form-group" style="margin-bottom: 6px;">
                    <input type="radio" id="printFilterActive" name="printFilter" value="active" style="margin-right: 5px;">
                    <label for="printFilterActive" style="font-weight: normal;"><i class="fas fa-toggle-on text-success"></i> Active (Paid & Overdue)</label>
                </div>
                <div class="form-group" style="margin-bottom: 6px;">
                    <input type="radio" id="printFilterPaid" name="printFilter" value="paid" style="margin-right: 5px;">
                    <label for="printFilterPaid" style="font-weight: normal;"><i class="fas fa-exclamation-circle"></i>Paid Only</label>
                </div>
                <div class="form-group" style="margin-bottom: 6px;">
                    <input type="radio" id="printFilterOverdue" name="printFilter" value="overdue" style="margin-right: 5px;">
                    <label for="printFilterOverdue" style="font-weight: normal;"><i class="fas fa-exclamation-circle"></i> Overdue Only</label>
                </div>
                <div class="form-group" style="margin-bottom: 12px;">
                    <input type="radio" id="printFilterInactive" name="printFilter" value="inactive" style="margin-right: 5px;">
                    <label for="printFilterInactive" style="font-weight: normal;"><i class="fas fa-user-slash"></i> Inactive Only</label>
                </div>
            </div>
        </div>
        <div class="modal-actions">
            <button class="btn-modal btn-modal-secondary" onclick="closePrintModal()">Cancel</button>
            <button class="btn-modal btn-modal-primary" onclick="generateReport()">
                <i class="fas fa-file-alt"></i> Generate Report
            </button>
        </div>
    </div>
</div>

<!-- Update Room or Bed Modal -->
<div id="updateRoomBedModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 class="modal-title">Update Room or Bed</h2>
            <span class="close-modal" onclick="closeUpdateRoomBedModal()">×</span>
        </div>
        <div class="modal-body">
            <form id="updateRoomBedForm">
                <input type="hidden" id="updateTenantId" name="tenant_id">
                <div class="form-group">
                    <label for="currentRoom">Current Room/Bed:</label>
                    <input type="text" id="currentRoom" class="form-control" disabled>
                </div>
                <div class="form-group">
                    <label for="newRoomBed">Select New Room/Bed:</label>
                    <select id="newRoomBed" name="new_room_bed_id" class="form-control" required>
                        <option value="">-- Select Room/Bed --</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="transferDate">Transfer Date:</label>
                    <input type="date" id="transferDate" name="transfer_date" class="form-control" required>
                </div>
            </form>
        </div>
        <div class="modal-actions">
            <button class="btn-modal btn-modal-secondary" onclick="closeUpdateRoomBedModal()">Cancel</button>
            <button class="btn-modal btn-modal-primary" onclick="submitRoomBedUpdate()">
                <i class="fas fa-save"></i> Update
            </button>
        </div>
    </div>
</div>

<script>
// Initialize global variables
let currentSort = {
    field: '<?= htmlspecialchars($sortField, ENT_QUOTES, 'UTF-8') ?>',
    direction: '<?= htmlspecialchars($sortDir, ENT_QUOTES, 'UTF-8') ?>'
};

const schoolYearOptionsFromPHP = <?php echo $schoolYearOptionsJSON; ?>;
const semesterOptionsFromPHP = <?php echo $semesterOptionsJSON; ?>;
const roomOptionsFromPHP = <?php echo $roomOptionsJSON; ?>;

// Event listeners
document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('input', handleClientSideSearch);
    }

    const dropdownBtn = document.getElementById('dropdownBtn');
    if (dropdownBtn) {
        dropdownBtn.addEventListener('click', toggleSortDropdown);
    }

    const printButton = document.querySelector('.btn-report');
    if (printButton) {
        printButton.addEventListener('click', (e) => {
            e.stopPropagation();
            console.log('Print Report button clicked'); // Debug
            ShowOptionsPrintAvtiveorOverdueorEtc();
        });
    }

    document.addEventListener('click', handleGlobalClick);
    updateSortIndicators();
});

// Search handler
function handleClientSideSearch() {
    const searchTerm = this.value.toLowerCase().trim();
    const rows = document.querySelectorAll('.tenant-table tbody tr');
    let found = false;
    rows.forEach(row => {
        if (row.classList.contains('no-data')) return;
        const nameCell = row.cells[1] ? row.cells[1].textContent.toLowerCase() : '';
        const locationCell = row.cells[2] ? row.cells[2].textContent.toLowerCase() : '';
        const rowText = nameCell + ' ' + locationCell;
        if (rowText.includes(searchTerm)) {
            row.style.display = '';
            found = true;
        } else {
            row.style.display = 'none';
        }
    });
    const noDataRow = document.querySelector('.tenant-table tbody .no-data');
    if (noDataRow) {
        const actualTenantRows = Array.from(rows).filter(r => !r.classList.contains('no-data')).length > 0;
        if (actualTenantRows) {
            noDataRow.style.display = found ? 'none' : '';
            if (!found) noDataRow.cells[0].textContent = "No tenants match your search '" + this.value + "'.";
            else noDataRow.cells[0].textContent = "No tenants found matching your criteria.";
        } else {
            if (searchTerm === "") {
                noDataRow.style.display = '';
            } else {
                noDataRow.style.display = '';
                noDataRow.cells[0].textContent = "No tenants match your search '" + this.value + "'.";
            }
        }
    }
}

// Filter functions
function filterByFloor(floor) {
    const url = new URL(window.location.href);
    if (floor) url.searchParams.set('floor', floor);
    else url.searchParams.delete('floor');
    window.location.href = url.toString();
}

function filterByRoom(room) {
    const url = new URL(window.location.href);
    if (room) url.searchParams.set('room', room);
    else url.searchParams.delete('room');
    window.location.href = url.toString();
}

function filterByStatus(status) {
    const url = new URL(window.location.href);
    if (status) url.searchParams.set('status', status);
    else url.searchParams.delete('status');
    window.location.href = url.toString();
}

function filterBySchoolYear(syId) {
    const url = new URL(window.location.href);
    if (syId) url.searchParams.set('sy', syId);
    else url.searchParams.delete('sy');
    url.searchParams.delete('sem');
    window.location.href = url.toString();
}

function filterBySemester(semId) {
    const url = new URL(window.location.href);
    if (semId) url.searchParams.set('sem', semId);
    else url.searchParams.delete('sem');
    window.location.href = url.toString();
}

// Sort functions
function toggleSortDropdown(e) {
    e.stopPropagation();
    document.getElementById('sortDropdown').classList.toggle('active');
}

function applySort(field = null, direction = null) {
    if (field) currentSort.field = field;
    if (direction) currentSort.direction = direction;
    const url = new URL(window.location.href);
    url.searchParams.set('sort', currentSort.field);
    url.searchParams.set('dir', currentSort.direction);
    window.location.href = url.toString();
}

function updateSortIndicators() {
    document.querySelectorAll('.sort-option').forEach(opt => {
        opt.classList.toggle('active', opt.dataset.sort === currentSort.field);
    });
    document.querySelectorAll('.sort-direction').forEach(opt => {
        opt.classList.toggle('active', opt.dataset.dir === currentSort.direction.toUpperCase());
    });

    let fieldText = 'Name';
    const activeSortOption = document.querySelector(`.sort-option[data-sort="${currentSort.field}"]`);
    if (activeSortOption) {
        const tempNode = activeSortOption.cloneNode(true);
        const checkmark = tempNode.querySelector('.checkmark');
        if (checkmark) tempNode.removeChild(checkmark);
        const icon = tempNode.querySelector('i');
        if (icon) tempNode.removeChild(icon);
        fieldText = tempNode.textContent.trim();
    } else {
        const fieldMap = {
            'name': 'Name', 't.last_name': 'Name',
            'room': 'Room', 'r.room_num': 'Room',
            'academic_year': 'School Year', 'ys.sy_id': 'School Year',
            'rent': 'Rent', 'lp.monthly_bill': 'Rent'
        };
        fieldText = fieldMap[currentSort.field] || 'Name';
    }
    const dirText = currentSort.direction.toUpperCase() === 'ASC' ? 'Asc' : 'Desc';
    document.getElementById('currentSortIndicator').textContent = `(${fieldText}, ${dirText})`;
}

// Action menu functions
function toggleActionMenu(button) {
    const tooltipContainer = button.closest('.tooltip-container');
    if (!tooltipContainer) return;
    const menu = tooltipContainer.querySelector('.action-dropdown');
    if (!menu) return;

    const gap = 4;
    const menuWasActive = menu.classList.contains('active');
    closeAllActionMenus();

    if (!menuWasActive) {
        menu.style.visibility = 'hidden';
        menu.classList.remove('dropdown-up');
        menu.classList.add('active');

        const menuRect = menu.getBoundingClientRect();
        const containerRect = tooltipContainer.getBoundingClientRect();
        const viewportHeight = window.innerHeight;

        const spaceBelow = viewportHeight - containerRect.bottom - gap;
        const spaceAbove = containerRect.top - gap;

        if (spaceBelow < menuRect.height && spaceAbove >= menuRect.height) {
            menu.classList.add('dropdown-up');
        }
        menu.style.visibility = 'visible';
    }
}

function closeAllActionMenus() {
    document.querySelectorAll('.action-dropdown.active').forEach(menu => {
        menu.classList.remove('active');
        menu.classList.remove('dropdown-up');
        menu.style.visibility = '';
    });
}

// Modal functions
function openActionModal(tenantId) {
    try {
        const modal = document.getElementById('actionModal');
        if (!modal || modal.classList.contains('disabled')) {
            console.error('Action Modal not found or disabled');
            return;
        }

        closePrintModal();
        closeUpdateRoomBedModal();
        closeAllActionMenus();
        const sortDropdown = document.getElementById('sortDropdown');
        if (sortDropdown) sortDropdown.classList.remove('active');

        const modalTenantId = document.getElementById('modalTenantId');
        if (modalTenantId) modalTenantId.value = tenantId;
        console.log('Opening action modal for tenant:', tenantId); // Debug
        modal.style.display = 'block';
        modal.style.zIndex = '1050';
        const modalContent = modal.querySelector('.action-modal-content');
        if (modalContent) modalContent.style.zIndex = '1051';
    } catch (error) {
        console.error('Error in openActionModal:', error);
    }
}

function closeActionModal() {
    const modal = document.getElementById('actionModal');
    if (modal) {
        console.log('Closing action modal'); // Debug
        modal.style.display = 'none';
        modal.style.zIndex = '';
        const modalContent = modal.querySelector('.action-modal-content');
        if (modalContent) modalContent.style.zIndex = '';
    }
}

function ShowOptionsPrintAvtiveorOverdueorEtc() {
    try {
        const modal = document.getElementById('printOptionsModal');
        if (!modal) {
            console.error('Print Options Modal not found in DOM');
            alert('Error: Print modal not found. Please contact support.');
            return;
        }

        closeActionModal();
        closeUpdateRoomBedModal();
        closeAllActionMenus();
        const sortDropdown = document.getElementById('sortDropdown');
        if (sortDropdown) sortDropdown.classList.remove('active');

        try {
            populateReportContextDropdown();
        } catch (error) {
            console.error('Error in populateReportContextDropdown:', error);
        }

        console.log('Opening print modal'); // Debug
        modal.style.display = 'block';
        modal.style.zIndex = '1060';
        const modalContent = modal.querySelector('.print-modal-content');
        if (modalContent) modalContent.style.zIndex = '1061';
    } catch (error) {
        console.error('Error in ShowOptionsPrintAvtiveorOverdueorEtc:', error);
        alert('An error occurred while opening the print modal.');
    }
}

function closePrintModal() {
    const modal = document.getElementById('printOptionsModal');
    if (modal) {
        console.log('Closing print modal'); // Debug
        modal.style.display = 'none';
        modal.style.zIndex = '';
        const modalContent = modal.querySelector('.print-modal-content');
        if (modalContent) modalContent.style.zIndex = '';
    }
}

function updateRoomBed(tenantId) {
    const modal = document.getElementById('updateRoomBedModal');
    if (!modal) {
        console.error("Update Room/Bed modal not found.");
        return;
    }

    document.getElementById('updateTenantId').value = tenantId;
    const transferDateInput = document.getElementById('transferDate');
    transferDateInput.value = new Date().toISOString().split('T')[0];

    fetch(`get_room_bed_info.php?tenant_id=${tenantId}`)
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                alert(data.error);
                return;
            }
            document.getElementById('currentRoom').value = data.current_room || 'N/A';
            const roomBedSelect = document.getElementById('newRoomBed');
            roomBedSelect.innerHTML = '<option value="">-- Select Room/Bed --</option>';
            if (data.available_rooms.length === 0) {
                roomBedSelect.innerHTML += '<option value="">No available rooms/beds</option>';
            } else {
                data.available_rooms.forEach(room => {
                    const option = document.createElement('option');
                    option.value = room.room_bed_id;
                    option.text = `Flr ${room.floor_num}, Rm ${room.room_num}, Bed ${room.bed_num} (${room.room_type})`;
                    roomBedSelect.appendChild(option);
                });
            }
            modal.style.display = 'block';
            modal.style.zIndex = '1050';
            const modalContent = modal.querySelector('.modal-content');
            if (modalContent) modalContent.style.zIndex = '1051';
        })
        .catch(error => {
            console.error('Error fetching room/bed info:', error);
            alert('Failed to load room/bed information.');
        });
}

function closeUpdateRoomBedModal() {
    const modal = document.getElementById('updateRoomBedModal');
    if (modal) {
        console.log('Closing update room/bed modal'); // Debug
        modal.style.display = 'none';
        modal.style.zIndex = '';
        const modalContent = modal.querySelector('.modal-content');
        if (modalContent) modalContent.style.zIndex = '';
        document.getElementById('updateRoomBedForm').reset();
        document.getElementById('newRoomBed').innerHTML = '<option value="">-- Select Room/Bed --</option>';
    }
}

function submitRoomBedUpdate() {
    const form = document.getElementById('updateRoomBedForm');
    if (!form.checkValidity()) {
        form.reportValidity();
        return;
    }

    const formData = new FormData(form);
    fetch('update_room_bed.php', {
        method: 'POST',
        body: formData
    })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Room/Bed updated successfully!');
                window.location.reload();
            } else {
                alert(data.error || 'Failed to update room/bed.');
            }
        })
        .catch(error => {
            console.error('Error updating room/bed:', error);
            alert('An error occurred while updating.');
        });
}

// Global click handler
function handleGlobalClick(e) {
    const sortDropdownContainer = document.getElementById('sortDropdown');
    if (sortDropdownContainer && !sortDropdownContainer.contains(e.target) && sortDropdownContainer.classList.contains('active')) {
        sortDropdownContainer.classList.remove('active');
        console.log('Closed sort dropdown'); // Debug
    }

    const clickedActionButton = e.target.closest('.action-btn');
    const clickedInsideActionDropdown = e.target.closest('.action-dropdown.active');
    if (!clickedActionButton && !clickedInsideActionDropdown) {
        closeAllActionMenus();
    }

    const clickedPrintButton = e.target.closest('.btn-report');
    const clickedInsideActionModal = e.target.closest('#actionModal .action-modal-content');
    const clickedInsidePrintModal = e.target.closest('#printOptionsModal .print-modal-content');
    const clickedInsideUpdateModal = e.target.closest('#updateRoomBedModal .modal-content');

    if (clickedPrintButton) {
        console.log('Clicked print button, skipping modal close'); // Debug
        return;
    }

    if (!clickedInsideActionModal && !clickedInsidePrintModal && !clickedInsideUpdateModal && !clickedActionButton) {
        console.log('Click outside modals, closing all'); // Debug
        closeActionModal();
        closePrintModal();
        closeUpdateRoomBedModal();
    }
}

// Report functions
function populateReportContextDropdown() {
    try {
        const sySelect = document.getElementById('reportSchoolYear');
        const semSelect = document.getElementById('reportSemester');
        if (!sySelect || !semSelect) {
            console.error("Report dropdowns not found.");
            return;
        }

        if (sySelect.options.length > 1 && sySelect.dataset.populated === 'true') {
            return;
        }

        while (sySelect.options.length > 1) sySelect.remove(1);
        while (semSelect.options.length > 1) semSelect.remove(1);

        if (!schoolYearOptionsFromPHP || schoolYearOptionsFromPHP.length === 0) {
            sySelect.innerHTML = '<option value="">No school years available</option>';
        } else {
            schoolYearOptionsFromPHP.forEach(opt => {
                const option = new Option(`S.Y. ${opt.academic_year}`, opt.sy_id);
                option.dataset.syText = opt.academic_year;
                sySelect.add(option);
            });
        }

        if (!semesterOptionsFromPHP || semesterOptionsFromPHP.length === 0) {
            semSelect.innerHTML = '<option value="">No semesters available</option>';
        } else {
            semesterOptionsFromPHP.forEach(opt => {
                const option = new Option(opt.semester_label, opt.semester_id);
                option.dataset.semText = opt.semester_label;
                semSelect.add(option);
            });
        }

        sySelect.dataset.populated = 'true';
        semSelect.dataset.populated = 'true';
    } catch (error) {
        console.error('Error populating report dropdowns:', error);
    }
}

function generateReport() {
    const formData = new FormData();
    const sySelect = document.getElementById('reportSchoolYear');
    const semSelect = document.getElementById('reportSemester');
    // REMOVED: const reportAsOfDateInput = document.getElementById('reportAsOfDate');
    const printFilterRadio = document.querySelector('input[name="printFilter"]:checked');

    // Ensure elements exist before trying to access properties
    if (!sySelect || !semSelect || !printFilterRadio) { // Removed reportAsOfDateInput from check
        alert('Error: One or more report option fields are missing. Please contact support.');
        console.error('Missing report option elements:', {sySelect, semSelect, printFilterRadio});
        return;
    }

    const selectedSyOption = sySelect.options[sySelect.selectedIndex];
    const selectedSemOption = semSelect.options[semSelect.selectedIndex];

    // Get values and display text
    const sy_id = selectedSyOption.value || '';
    const sem_id = selectedSemOption.value || '';
    const sy_display = sy_id ? (selectedSyOption.dataset.syText || selectedSyOption.text.replace('S.Y. ', '').trim()) : 'All School Years';
    const sem_display = sem_id ? (selectedSemOption.dataset.semText || selectedSemOption.text.trim()) : 'All Semesters';
    // REMOVED: const report_as_of_date_value = reportAsOfDateInput.value;
    const printFilterOption = printFilterRadio.value;

    formData.append('sy_id', sy_id);
    formData.append('sem_id', sem_id);
    formData.append('sy_display', sy_display);
    formData.append('sem_display', sem_display);
    // REMOVED: formData.append('report_as_of_date', report_as_of_date_value);
    formData.append('print_filter_status', printFilterOption);

    const reportWindow = window.open('', 'TenantReportWindow');
    if (!reportWindow) {
        alert('Popup blocked. Please allow popups for this site to view the report.');
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'generate_tenant_report.php';
    form.target = 'TenantReportWindow';
    for (const pair of formData.entries()) {
        const hiddenField = document.createElement('input');
        hiddenField.type = 'hidden';
        hiddenField.name = pair[0];
        hiddenField.value = pair[1];
        form.appendChild(hiddenField);
    }
    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
    closePrintModal();
}

// Action handlers
function viewProfile(tenantId) {
    window.location.href = 'tenant_profile.php?id=' + tenantId;
}

function printContract(tenantId) {
    window.open('print_contract.php?tenant_id=' + tenantId, '_blank');
}

function manageLease(tenantId) {
    window.location.href = 'manage_lease.php?id=' + tenantId;
}
</script>

<?php
include 'footer.php';
?>