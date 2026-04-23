<?php 
include 'header.php';
require_once 'connection.php';

// Get filter value from GET or POST
$statusFilter = $_GET['statusFilter'] ?? '';

// Build WHERE clause based on filter
$where = '';
if ($statusFilter === 'occupied') {
    $where = "WHERE bi.board_id IS NOT NULL";
} elseif ($statusFilter === 'available') {
    $where = "WHERE bi.board_id IS NULL";
}

// Update the query to LEFT JOIN board_info to check if the bed is occupied
$query = "
    SELECT 
        b.bed_id,
        b.bed_num,
        b.deck_level,
        r.room_num,
        r.room_type,
        f.floor_num,
        bi.board_id
    FROM beds b
    JOIN room_beds rb ON b.bed_id = rb.bed_id
    JOIN rooms r ON rb.room_id = r.room_id
    JOIN floors f ON r.floor_id = f.floor_id
    LEFT JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id
    $where
    ORDER BY f.floor_num, r.room_num, b.bed_num
";
$result = $conn->query($query);
?>
<link rel="stylesheet" href = "beds.css">
<div class="container">
    <div class="header">
        <div class="head">
            <h1>Bed Management</h1>
            <p>View and manage all beds in your boardinghouse</p>
        </div>
        <div class="header-actions">
          <button class="download-btn" id="openReportModal">
          <i class="fas fa-print"></i> Print Report
          </button>
        </div>
    </div>
    <!-- Search and Filter Section -->
    <div class="search-filter">
        <form method="get" style="margin:0;">
            <div class="filter-options">
                <select id="statusFilter" name="statusFilter" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <option value="occupied" <?php if($statusFilter==='occupied') echo 'selected'; ?>>Occupied</option>
                    <option value="available" <?php if($statusFilter==='available') echo 'selected'; ?>>Available</option>
                </select>
            </div>
        </form>
    </div>
    <!-- Tenant Table Section -->
    <div class="tenant-table-container">
        <table class="tenant-table">
            <thead>
                <tr>
                    <th></th>
                    <th>Floor</th>
                    <th>Room Number</th>
                    <th>Bed Number</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
<?php while($row = $result->fetch_assoc()): ?>
<tr>
    <td></td>
    <td><?php echo htmlspecialchars($row['floor_num']); ?></td>
    <td><?php echo htmlspecialchars($row['room_num']); ?> (<?php echo htmlspecialchars($row['room_type']); ?>)</td>
    <td><?php echo htmlspecialchars($row['bed_num']); ?> (<?php echo htmlspecialchars($row['deck_level']); ?>)</td>
    <td>
      <?php
        if (!empty($row['board_id'])) {
            echo '<span class="status-badge occupied">Occupied</span>';
        } else {
            echo '<span class="status-badge available">Available</span>';
        }
      ?>
    </td>
</tr>
<?php endwhile; ?>
</tbody>
        </table>
    </div>
</div>

<!-- Report Modal -->
<div id="reportModal" class="modal" style="display:none;">
  <div class="modal-content" style="max-width:350px;">
    <h3>Bed Report</h3>
    <form id="reportForm">
      <label><input type="radio" name="reportType" value="all" checked> All Beds</label><br>
      <label><input type="radio" name="reportType" value="occupied"> Occupied Beds Only</label><br>
      <label><input type="radio" name="reportType" value="available"> Available Beds Only</label><br><br>
      <div style="display:flex;justify-content:flex-end;gap:10px;">
        <button type="button" id="cancelReport" style="background:#eee;color:#333;border:none;padding:8px 16px;border-radius:4px;cursor:pointer;">Cancel</button>
        <button type="submit" style="background:#007bff;color:#fff;border:none;padding:8px 16px;border-radius:4px;cursor:pointer;">Print</button>
      </div>
    </form>
  </div>
</div>

<script>

  
  document.addEventListener('DOMContentLoaded', function() {
    const dropdownBtn = document.getElementById('dropdownBtn');
    const dropdownMenu = document.getElementById('dropdownMenu');
    const dropdown = document.getElementById('sortDropdown');

    // Current sort state
    let currentSort = {
      field: 'name',
      direction: 'asc'
    };

    // Set initial active states
    document.getElementById(`${currentSort.field}Label`).classList.add('active');
    document.getElementById(`${currentSort.direction}Label`).classList.add('active');

    // Toggle dropdown visibility
    dropdownBtn.addEventListener('click', function(e) {
      e.stopPropagation();
      dropdown.classList.toggle('active');
    });

    // Close dropdown when clicking outside
    document.addEventListener('click', function() {
      dropdown.classList.remove('active');
    });

    // Sort field selection
    document.querySelectorAll('.sort-option').forEach(option => {
      option.addEventListener('click', function() {
        currentSort.field = this.dataset.sort;

        // Update UI
        document.querySelectorAll('.sort-option').forEach(opt => {
          opt.classList.remove('active');
        });
        this.classList.add('active');

        sortTable();
        updateSortDisplay();
      });
    });

    // Sort direction selection
    document.querySelectorAll('.sort-direction').forEach(option => {
      option.addEventListener('click', function() {
        currentSort.direction = this.dataset.dir;

        // Update UI
        document.querySelectorAll('.sort-direction').forEach(opt => {
          opt.classList.remove('active');
        });
        this.classList.add('active');

        sortTable();
        updateSortDisplay();
      });
    });

    function updateSortDisplay() {
      const fieldText = document.querySelector('.sort-option.active').textContent.trim();
      const dirText = document.querySelector('.sort-direction.active').textContent.trim();
      console.log(`${fieldText} (${dirText})`); // You can display this somewhere or use it for API requests
    }

    function sortTable() {
      console.log(`Sorting by ${currentSort.field} in ${currentSort.direction} order`);
      // Your actual sorting implementation
    }
  });




  // Add this script to toggle the dropdown menu when the button is clicked
document.querySelectorAll('.action-btn').forEach((btn, index) => {
  btn.addEventListener('click', function(event) {
    event.stopPropagation();
    const dropdownMenu = btn.nextElementSibling;
    const isVisible = dropdownMenu.style.display === 'block';
    // Close all dropdowns before opening a new one
    document.querySelectorAll('.dropdown-menu').forEach(menu => {
      menu.style.display = 'none';
    });
    // Toggle the current dropdown menu
    dropdownMenu.style.display = isVisible ? 'none' : 'block';
  });
});

// Close dropdown when clicking outside
document.addEventListener('click', function(event) {
  if (!event.target.closest('.action-btn')) {
    document.querySelectorAll('.dropdown-menu').forEach(menu => {
      menu.style.display = 'none';
    });
  }
});


// Show modal on Download Report click
document.querySelector('.download-btn').onclick = function(e) {
  e.preventDefault();
  document.getElementById('reportModal').style.display = 'block';
};

// Hide modal on cancel
document.getElementById('cancelReport').onclick = function() {
  document.getElementById('reportModal').style.display = 'none';
};

// Handle report form submission
document.getElementById('reportForm').onsubmit = function(e) {
  e.preventDefault();
  const type = document.querySelector('input[name="reportType"]:checked').value;
  window.open('beds_report.php?type=' + encodeURIComponent(type), '_blank');
  document.getElementById('reportModal').style.display = 'none';
};

// Close the report modal if clicked outside of it
window.addEventListener('click', function(event) {
  const modal = document.getElementById('reportModal');
  if (event.target === modal) {
    modal.style.display = 'none';
  }
});

</script>


<?php 
include 'footer.php';
?>