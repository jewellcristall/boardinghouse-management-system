<?php
include 'header.php';
if (!isset($_SESSION['username'])) {
    header("Location: landing.php");
    exit();
}

// Fetch all floors
$floors_query = "SELECT * FROM floors ORDER BY floor_num";
$floors_result = mysqli_query($conn, $floors_query);
$floors = [];
while ($floor = mysqli_fetch_assoc($floors_result)) {
    $floors[] = $floor;
}

// Fetch all rooms with their beds and occupancy
$rooms_query = "
    SELECT 
        r.room_id,
        r.room_num,
        r.room_type,
        r.floor_id,
        f.floor_num,
        COUNT(rb.room_bed_id) as total_beds,
        COUNT(bi.board_id) as occupied_beds,
        MAX(bi.date_boarded) as last_cleaned
    FROM rooms r
    JOIN floors f ON r.floor_id = f.floor_id
    LEFT JOIN room_beds rb ON r.room_id = rb.room_id
    LEFT JOIN board_info bi ON rb.room_bed_id = bi.room_bed_id
    GROUP BY r.room_id, r.room_num, r.room_type, r.floor_id, f.floor_num
    ORDER BY f.floor_num, r.room_id
";
$rooms_result = mysqli_query($conn, $rooms_query);
$rooms = [];
while ($room = mysqli_fetch_assoc($rooms_result)) {
    $rooms[$room['floor_id']][] = $room;
}

$current_page = basename($_SERVER['PHP_SELF']);
?>


  <link rel="stylesheet" href="rooms.css">
  <div class="container">
      <header class="header">
        <h1>Room Management</h1>
        <div class="header-buttons">
          <button class="add-room-btn">+ Add Room</button>
        </div>
      </header>

      <!-- Add New Floor Button -->
      <div style="margin: 20px 0 10px 0; text-align:right;">
        <button id="addFloorBtn" style="background:#28a745;color:#fff;border:none;padding:8px 18px;border-radius:5px;cursor:pointer;font-weight:bold;">
          + Add New Floor
        </button>
      </div>

      <nav class="floor-tabs">
        <button class="tab active" data-floor="all">All Floors</button>
        <?php foreach ($floors as $floor): ?>
          <button class="tab" data-floor="floor<?php echo $floor['floor_id']; ?>">
            <?php echo htmlspecialchars($floor['floor_num']); ?>
          </button>
        <?php endforeach; ?>
      </nav>
    <div class="floors">
      <?php foreach ($floors as $floor): ?>
        <section class="floor" data-floor="floor<?php echo $floor['floor_id']; ?>">
          <div class="floor-header">
            <h2>🏢 <?php echo htmlspecialchars($floor['floor_num']); ?></h2>
            <?php
              $total_beds = 0;
              $occupied_beds = 0;
              if (isset($rooms[$floor['floor_id']])) {
                foreach ($rooms[$floor['floor_id']] as $room) {
                  $total_beds += $room['total_beds'];
                  $occupied_beds += $room['occupied_beds'];
                }
              }
            ?>
            <span><?php echo $total_beds; ?> total beds, <?php echo $occupied_beds; ?> occupied</span>
          </div>
          <div class="rooms">
            <?php if (isset($rooms[$floor['floor_id']])): ?>
              <?php foreach ($rooms[$floor['floor_id']] as $room): ?>
                <div class="room-card">
                  <div class="room-header">
                    <h3>Room <?php echo $room['room_num']; ?></h3>
                    <button style="background: transparent; border: none; box-shadow: none; cursor: pointer; color: white;">
                      <span style="background: transparent; color: white;">
                        <i class="fas fa-edit"></i>
                      </span>
                    </button>
                  </div>
                  <ul class="room-info">
                    <li><strong>Type:</strong> <?php 
                      $roomType = trim($room['room_type']);
                      echo "<!-- Debug: Room type value: " . $roomType . " -->";
                      echo ucfirst($roomType); 
                    ?></li>
                    <li><strong>Capacity:</strong> <?php echo $room['total_beds']; ?> Beds</li>
                    <li><strong>Tenant(s):</strong> <?php echo $room['occupied_beds']; ?></li>
                    
                  </ul>
                  <?php
                    $status_class = '';
                    $status_text = '';
                    if ($room['occupied_beds'] == 0) {
                      $status_class = 'available';
                      $status_text = 'Available';
                    } elseif ($room['occupied_beds'] == $room['total_beds']) {
                      $status_class = 'full';
                      $status_text = 'Full';
                    } else {
                      $status_class = 'partial';
                      $status_text = 'Partially Occupied';
                    }
                  ?>
                  <button class="status-btn <?php echo $status_class; ?>"><?php echo $status_text; ?></button>
                  <div class="beds">
                    <?php for ($i = 0; $i < $room['total_beds']; $i++): ?>
                      <div class="bed <?php echo $i < $room['occupied_beds'] ? 'occupied' : ''; ?>"></div>
                    <?php endfor; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php else: ?>
              <p>No rooms on this floor yet.</p>
            <?php endif; ?>
          </div>
        </section>
      <?php endforeach; ?>
    </div>
  </div>

  <div id="addRoomModal" class="modal" style="display:none;">
    <div class="modal-content">
      <span class="close-btn" style="float:right;cursor:pointer;font-size:22px;">&times;</span>
      <h2 style="margin-top:0;color: black;">Add Room</h2>
      <form id="addRoomForm">
        <label for="roomnum"><strong>Room Number:</strong></label>
        <input type="text" id="roomnum" name="roomnum" required style="width:100%;margin-bottom:10px;" placeholder="e.g. 101">
        <label for="roomType"><strong>Room Type:</strong></label>
        <select id="roomType" name="roomType" required style="width:100%;margin-bottom:10px;">
          <option value="">Select type</option>
          <option value="Bed Spacer">Bed Spacer</option>
          <option value="Studio Type">Studio Type</option>
        </select>
        <div id="bedCountDiv" style="display:none;margin-bottom:10px;">
          <label for="bedCount"><strong>Number of Beds:</strong></label>
          <input type="number" id="bedCount" name="bedCount" min="1" style="width:100%;">
        </div>
        <label for="floor"><strong>Floor:</strong></label>
        <select id="floor" name="floor" required style="width:100%;margin-bottom:20px;">
          <option value="">Select floor</option>
          <?php foreach ($floors as $floor): ?>
            <option value="<?php echo $floor['floor_id']; ?>"><?php echo htmlspecialchars($floor['floor_num']); ?></option>
          <?php endforeach; ?>
        </select>
        <div style="display:flex;justify-content: flex-end;gap:10px;">
          <button type="button" id="cancelAddRoom" style="background:#eee;color:#333;border:none;padding:8px 16px;border-radius:4px;cursor:pointer;">Cancel</button>
          <button type="submit" style="background:#007bff;color:#fff;border:none;padding:8px 16px;border-radius:4px;cursor:pointer;">Add Room</button>
        </div>
      </form>
    </div>
  </div>

  <div id="addFloorModal" class="modal" style="display:none;">
    <div class="modal-content">
      <span class="close-floor-btn" style="float:right;cursor:pointer;font-size:22px;">&times;</span>
      <h2 style="margin-top:0; color: black;">Add New Floor</h2>
      <form id="addFloorForm">
        <label for="floorName"><strong>Floor Name:</strong></label>
        <input type="text" id="floorName" name="floorName" required style="width:100%;margin-bottom:18px;" placeholder="e.g. Floor 4">
        <div style="display:flex;justify-content: flex-end;gap:10px;">
          <button type="button" id="cancelAddFloor" style="background:#eee;color:#333;border:none;padding:8px 16px;border-radius:4px;cursor:pointer;">Cancel</button>
          <button type="submit" style="background:#28a745;color:#fff;border:none;padding:8px 16px;border-radius:4px;cursor:pointer;font-weight:bold;">Add Floor</button>
        </div>
      </form>
    </div>
  </div>

  <div id="editRoomModal" class="modal" style="display:none;">
    <div class="modal-content">
      <span class="close-edit-btn" style="float:right;cursor:pointer;font-size:22px;">&times;</span>
      <h2 style="margin-top:0; color: black;">Edit Room Beds</h2>
      <form id="editRoomForm">
        <input type="hidden" id="editRoomId" name="roomId">
        <input type="hidden" id="editRoomType" name="roomType">
        <input type="hidden" id="editFloor" name="floorId">
        <div id="editBedCountDiv">
          <label for="editBedCount"><strong>Number of Beds:</strong></label>
          <input type="number" id="editBedCount" name="bedCount" min="1" style="width:100%;margin-bottom:20px;">
        </div>
        <div style="display:flex;justify-content: flex-end;gap:10px;">
          <button type="button" id="cancelEditRoom" style="background:#eee;color:#333;border:none;padding:8px 16px;border-radius:4px;cursor:pointer;">Cancel</button>
          <button type="submit" style="background:#007bff;color:#fff;border:none;padding:8px 16px;border-radius:4px;cursor:pointer;">Update Beds</button>
        </div>
      </form>
    </div>
  </div>

  <style>
  /* Simple modal styles */
  .modal { position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background: rgba(0,0,0,0.4);}
  .modal-content { background: #fff; margin: 8% auto; padding: 24px 24px 18px 24px; border-radius: 10px; width: 340px; box-shadow:0 4px 24px rgba(0,0,0,0.15);}
  .modal-content label { display:block; margin-bottom:4px; }
  .modal-content input, .modal-content select { margin-bottom:10px; padding:6px; border-radius:4px; border:1px solid #ccc;}
  .modal-content button[type="submit"] { font-weight:bold; }
  .modal-content button[type="button"]:hover { background:#ddd; }
  .modal-content button[type="submit"]:hover { background:#218838; }
  </style>

  <script>
    const tabs = document.querySelectorAll('.tab');
    const floors = document.querySelectorAll('.floor');

    tabs.forEach(tab => {
      tab.addEventListener('click', () => {
        tabs.forEach(t => t.classList.remove('active'));
        tab.classList.add('active');

        const selectedFloor = tab.getAttribute('data-floor');

        floors.forEach(floor => {
          if (selectedFloor === 'all') {
            floor.style.display = 'block';
          } else {
            floor.dataset.floor === selectedFloor
              ? floor.style.display = 'block'
              : floor.style.display = 'none';
          }
        });
      });
    });

    // Show modal on Add Room button click
    document.querySelector('.add-room-btn').onclick = function() {
      document.getElementById('addRoomModal').style.display = 'block';
    };

    // Hide modal on close or cancel
    document.querySelector('.close-btn').onclick = function() {
      document.getElementById('addRoomModal').style.display = 'none';
    };
    document.getElementById('cancelAddRoom').onclick = function() {
      document.getElementById('addRoomModal').style.display = 'none';
    };

    // Show/hide bed count input based on room type
    document.getElementById('roomType').onchange = function() {

      if (this.value === 'Bed Spacer' || this.value === 'Studio Type') {
        document.getElementById('bedCountDiv').style.display = 'block';
      } else {
        document.getElementById('bedCountDiv').style.display = 'none';
      }
    };

    // Handle room form submission
    document.getElementById('addRoomForm').onsubmit = function(e) {
      e.preventDefault();
      
      const formData = new FormData();
      formData.append('action', 'add_room');
      formData.append('roomnum', document.getElementById('roomnum').value);
      formData.append('roomType', document.getElementById('roomType').value);
      formData.append('bedCount', document.getElementById('bedCount').value);
      formData.append('floorId', document.getElementById('floor').value);

      fetch('room_operations.php', {
        method: 'POST',
        body: formData
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          alert(data.message);
          location.reload();
        } else {
          alert('Error: ' + data.message);
        }
      })
      .catch(error => {
        console.error('Error:', error);
        alert('An error occurred while adding the room');
      });

      document.getElementById('addRoomModal').style.display = 'none';
    };

    document.getElementById('addFloorBtn').onclick = function() {
      document.getElementById('addFloorModal').style.display = 'block';
    };
    document.querySelector('.close-floor-btn').onclick = function() {
      document.getElementById('addFloorModal').style.display = 'none';
    };
    document.getElementById('cancelAddFloor').onclick = function() {
      document.getElementById('addFloorModal').style.display = 'none';
    };

    document.getElementById('addFloorForm').onsubmit = function(e) {
      e.preventDefault();
      const floorName = document.getElementById('floorName').value.trim();
      if (!floorName) return;

      const formData = new FormData();
      formData.append('action', 'add_floor');
      formData.append('floorName', floorName);

      fetch('room_operations.php', {
        method: 'POST',
        body: formData
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          alert(data.message);
          location.reload();
        } else {
          alert('Error: ' + data.message);
        }
      })
      .catch(error => {
        console.error('Error:', error);
        alert('An error occurred while adding the floor');
      });

      document.getElementById('addFloorModal').style.display = 'none';
      document.getElementById('addFloorForm').reset();
    };

    // Edit Room functionality
    document.querySelectorAll('.room-card .room-header button').forEach(button => {
      button.addEventListener('click', function() {
        const roomCard = this.closest('.room-card');
        const roomNum = roomCard.querySelector('h3').textContent.replace('Room ', '');
        const roomType = roomCard.querySelector('.room-info li:first-child').textContent.replace('Type:', '').trim();
        const bedCount = roomCard.querySelector('.room-info li:nth-child(2)').textContent.replace('Capacity:', '').replace('Beds', '').trim();
        const floorId = roomCard.closest('.floor').dataset.floor.replace('floor', '');

        if (roomType !== 'Bed Spacer') {
          alert('Only Bed Spacer rooms can be edited. Current type: ' + roomType);
          return;
        }

        // Populate edit form
        document.getElementById('editRoomId').value = roomNum;
        document.getElementById('editRoomType').value = roomType;
        document.getElementById('editBedCount').value = bedCount;
        document.getElementById('editFloor').value = floorId;

        // Show modal
        document.getElementById('editRoomModal').style.display = 'block';
      });
    });

    // Close edit modal
    document.querySelector('.close-edit-btn').onclick = function() {
      document.getElementById('editRoomModal').style.display = 'none';
    };
    document.getElementById('cancelEditRoom').onclick = function() {
      document.getElementById('editRoomModal').style.display = 'none';
    };

    // Handle edit room form submission
    document.getElementById('editRoomForm').onsubmit = function(e) {
      e.preventDefault();
      
      const formData = new FormData();
      formData.append('action', 'edit_room');
      formData.append('roomId', document.getElementById('editRoomId').value);
      formData.append('roomType', document.getElementById('editRoomType').value);
      formData.append('bedCount', document.getElementById('editBedCount').value);
      formData.append('floorId', document.getElementById('editFloor').value);

      fetch('room_operations.php', {
        method: 'POST',
        body: formData
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          alert(data.message);
          location.reload(); 
        } else {
          alert('Error: ' + data.message);
        }
      })
      .catch(error => {
        console.error('Error:', error);
        alert('An error occurred while updating the room');
      });

      document.getElementById('editRoomModal').style.display = 'none';
    };
  </script>
<?php include 'footer.php'; ?>