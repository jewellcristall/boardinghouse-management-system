<?php
// settings.php
include 'sidebar.php';
include 'header.php';
require_once 'connection.php';

$message = "";
$message_type = "";

$user_id = $_SESSION['user_id'] ?? 2;

// Fetch user account details
$stmt = $conn->prepare("SELECT username, email FROM users WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($username, $email);
$stmt->fetch();
$stmt->close();

// Fetch business info
$stmt = $conn->prepare("SELECT biz_name, address, contact, owner FROM business_info WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($biz_name, $address, $contact, $landl);
$stmt->fetch();
$stmt->close();

// Fetch all school years for display
$school_years = [];
$sy_result = $conn->query("SELECT academic_year FROM school_year ORDER BY academic_year DESC");
while ($row = $sy_result->fetch_assoc()) {
    $school_years[] = $row['academic_year'];
}
$sy_result->close();

// Fetch rates
$rates_result = $conn->query("SELECT monthly_rate, late_payment_fee, overnight_guest_fee, water_overuse_fee, electricity_overuse_fee FROM settings WHERE user_id = $user_id");
if ($rates_result && $rates_result->num_rows > 0) {
    $rates = $rates_result->fetch_assoc();
    $monthly_rate = $rates['monthly_rate'];
    $overnight_rate = $rates['overnight_guest_fee'];
    $water_charge = $rates['water_overuse_fee'];
    $electric_charge = $rates['electricity_overuse_fee'];
    $late_payment_fee = $rates['late_payment_fee'];
} else {
    $monthly_rate = $overnight_rate = $water_charge = $electric_charge = $late_payment_fee = '';
}
$rates_result->close();

// Fetch all schools
$schools = [];
$school_result = $conn->query("SELECT school_id, school_name FROM schools ORDER BY school_name");
while ($row = $school_result->fetch_assoc()) {
    $schools[] = $row;
}
$school_result->close();

// Fetch all courses for each school
$courses = [];
foreach ($schools as $school) {
    $stmt = $conn->prepare("SELECT course_id, course_name FROM courses WHERE school_id = ?");
    $stmt->bind_param("i", $school['school_id']);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $courses[$school['school_id']][] = $row;
    }
    $stmt->close();
}

// Fetch all majors for each course
$majors = [];
foreach ($courses as $school_id => $course_list) {
    foreach ($course_list as $course) {
        $stmt = $conn->prepare("SELECT major_id, major_name FROM majors WHERE course_id = ?");
        $stmt->bind_param("i", $course['course_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $majors[$course['course_id']][] = $row;
        }
        $stmt->close();
    }
}

// Fetch all semesters for each course (via year_sem and semesters)
$semesters = [];
foreach ($courses as $school_id => $course_list) {
    foreach ($course_list as $course) {
        $stmt = $conn->prepare("
            SELECT DISTINCT s.semester_id, s.semester_label 
            FROM semesters s
            JOIN year_sem ys ON s.semester_id = ys.semester_id
            JOIN board_info bi ON ys.year_sem_id = bi.year_sem_id
            JOIN students st ON bi.tenant_id = st.tenant_id
            WHERE st.course_id = ?
        ");
        $stmt->bind_param("i", $course['course_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $semesters[$course['course_id']][] = $row;
        }
        $stmt->close();
    }
}

// Handle success/error messages
if (isset($_GET['success'])) {
    $message = urldecode($_GET['success']);
    $message_type = "success";
} elseif (isset($_GET['error'])) {
    $message = urldecode($_GET['error']);
    $message_type = "error";
}

// Fetch all appliances
$appliances = [];
$appliance_result = $conn->query("SELECT appliance_id, appliance_type, amount FROM appliances ORDER BY appliance_type");
while ($row = $appliance_result->fetch_assoc()) {
    $appliances[] = $row;
}
$appliance_result->close();

// Handle success/error messages
if (isset($_GET['success'])) {
    $message = urldecode($_GET['success']);
    $message_type = "success";
} elseif (isset($_GET['error'])) {
    $message = urldecode($_GET['error']);
    $message_type = "error";
}
?>

<style>
.settings-container {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
  padding: 20px;
}
.settings-box {
  background: #1A1A2E;
  padding: 20px;
  border-radius: 10px;
  box-shadow: 0 0 8px rgba(0,0,0,0.1);
}
.settings-box h2 {
  margin-bottom: 15px;
}
.settings-box label {
  display: block;
  margin: 10px 0 5px;
}
.settings-box input, .settings-box select {
  width: 100%;
  padding: 8px;
  margin-bottom: 10px;
}
.update-btn {
  background: #805ad5;
  color: white;
  padding: 8px 16px;
  border: none;
  cursor: pointer;
}
.message {
  position: fixed;
  margin: auto;
  max-width: 300px;
  padding: 15px 20px;
  border-radius: 10px;
  color: #fff;
  font-weight: bold;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
  opacity: 0;
  animation: popupFade 1s ease forwards;
  z-index: 1000;
}
.message.success {
  background-color: #28a745;
}
.message.error {
  background-color: #dc3545;
}
.message.info {
  background-color: #17a2b8;
}
@keyframes popupFade {
  0% { opacity: 0; transform: translateY(-20px); }
  10% { opacity: 1; transform: translateY(0); }
  90% { opacity: 1; transform: translateY(0); }
  100% { opacity: 0; transform: translateY(-20px); }
}
.school-year-list, .school-list, .course-list, .major-list, .semester-list, .appliance-list {
  margin-bottom: 15px;
  padding: 10px;
  background: #2a2a3e;
  border-radius: 5px;
}
.school-list ul, .course-list ul, .major-list ul, .semester-list ul, .appliance-list ul {
  list-style-type: none;
  padding: 0;
}
.school-list li, .course-list li, .major-list li, .semester-list li, .appliance-list li {
  padding: 5px 0;
}
.school-list li:hover, .course-list li:hover {
  color: #805ad5;
  cursor: pointer;
}
.hidden {
  display: none;
}
.appliance-list ul {
  list-style: none;
  padding: 0;
  margin: 0;
}

.appliance-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  background-color: #2a2a3e;
  padding: 10px 15px;
  margin-bottom: 10px;
  border-radius: 6px;
  font-size: 15px;
}

.appliance-item form {
  display: flex;
  align-items: center;
  flex: 1;
  gap: 15px;
}

/* Appliance name */
.appliance-item span {
  flex: 2;
  font-weight: bold;
  color: #2a2a3e;
}

/* Fee input */
.appliance-item input[type="number"] {
  flex: 1;
  padding: 5px 8px;
  border-radius: 4px;
  background: white;
}

/* Buttons */
.appliance-item .update-btn,
.appliance-item .delete-btn {
  padding: 5px 12px;
  font-size: 14px;
  border-radius: 5px;
  border: none;
  cursor: pointer;
  transition: background-color 0.3s;
  white-space: nowrap;
}

.appliance-item .update-btn {
  background-color:rgb(80, 56, 119);
  color: white;
}

.appliance-item .update-btn:hover {
  background-color:rgb(104, 73, 155);
}

.appliance-item .delete-btn {
  background-color:rgb(80, 56, 119);
  color: white;
}

.appliance-item .delete-btn:hover {
  background-color:rgb(104, 73, 155);
}

.appliance-item .delete-btn[disabled] {
  background-color: #ccc;
  cursor: not-allowed;
}
.toggle-indicator {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 10px;
    background-color: #805ad5; /* Purple background */
    color: white;
    font-weight: bold;
    font-size: 0.9em;
    border-radius: 4px;
    cursor: pointer;
    transition: background-color 0.3s ease, transform 0.2s ease;
}

.toggle-indicator:hover {
    background-color: #a78bfa; /* Lighter purple on hover */
    transform: translateY(-1px); /* Slight lift effect */
}

.toggle-indicator i {
    font-size: 0.9em;
    transition: transform 0.3s ease;
}

.toggle-indicator.show i {
    transform: rotate(0deg); /* Down arrow for Show */
}

.toggle-indicator.hide i {
    transform: rotate(180deg); /* Up arrow for Hide */
}


</style>
<link rel="stylesheet" href="settings.css">

<div class="settings-container">

  <?php if (!empty($message)): ?>
    <div class="message <?php echo $message_type; ?>">
      <?php echo htmlspecialchars($message); ?>
    </div>
  <?php endif; ?>

  <!-- 1. Update User Account -->
  <div class="settings-box">
    <h2>Update User Account</h2>
    <form method="post" action="actions/update_account.php">
      <label>Username</label>
      <input type="text" name="username" value="<?= htmlspecialchars($username); ?>" required>
      <label>Email</label>
      <input type="email" name="email" value="<?= htmlspecialchars($email); ?>" required>
      <label>New Password</label>
      <input type="password" name="password" placeholder="Leave blank to keep current">
      <button class="update-btn" type="submit">Save</button>
    </form>
  </div>

  <!-- 2. Update Business Info -->
  <div class="settings-box">
    <h2>Business Owner Info</h2>
    <form method="post" action="actions/update_business.php">
      <label>Business Name</label>
      <input type="text" name="biz_name" value="<?= htmlspecialchars($biz_name); ?>" required>
      <label>Landlord Name</label>
      <input type="text" name="landl" value="<?= htmlspecialchars($landl); ?>" required>
      <label>Address</label>
      <input type="text" name="address" value="<?= htmlspecialchars($address); ?>" required>
      <label>Contact</label>
      <input type="text" name="contact" value="<?= htmlspecialchars($contact); ?>" required>
      <button class="update-btn" type="submit">Save</button>
    </form>
  </div>

  <!-- 3. Add School Year -->
  <div class="settings-box">
    <h2>Academic Settings</h2>
    <div class="school-year-list">
      <h3>Existing School Years</h3>
      <?php if (empty($school_years)): ?>
        <p>No school years found.</p>
      <?php else: ?>
        <ul style="list-style-type: none;">
          <?php foreach ($school_years as $sy): ?>
            <li><?= htmlspecialchars($sy); ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
    <form method="post" action="actions/add_schoolyear.php">
      <label>Add New School Year</label>
      <input type="text" name="school_year" placeholder="Enter new school year (e.g., 2026-2027)" required pattern="\d{4}-\d{4}">
      <button class="update-btn" type="submit">Add</button>
    </form>
  </div>
<!-- 4. Schools, Courses, Majors, Semesters, and Rooms -->
<div class="settings-box">
    <h2>Schools, Courses & Majors</h2>
    <div class="school-list">
        <h3>Schools</h3>
        <?php if (empty($schools)): ?>
            <p>No schools found.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($schools as $school): ?>
                    <li>
                        <?= htmlspecialchars($school['school_name']); ?>
                        <span class="toggle-indicator show" onclick="toggleSection('courses-<?= $school['school_id']; ?>', this)">
                            <i class="fas fa-chevron-down"></i> Show Courses
                        </span>
                    </li>
                    <div id="courses-<?= $school['school_id']; ?>" class="course-list hidden">
                        <h4>Courses</h4>
                        <?php if (empty($courses[$school['school_id']])): ?>
                            <p>No courses found for this school.</p>
                        <?php else: ?>
                            <ul>
                                <?php foreach ($courses[$school['school_id']] as $course): ?>
                                    <li>
                                        <?= htmlspecialchars($course['course_name']); ?>
                                        <span class="toggle-indicator show" onclick="toggleSection('details-<?= $course['course_id']; ?>', this)">
                                            <i class="fas fa-chevron-down"></i> Show Majors
                                        </span>
                                    </li>
                                    <div id="details-<?= $course['course_id']; ?>" class="hidden">
                                        <div class="major-list">
                                            <h5>Majors</h5>
                                            <?php if (empty($majors[$course['course_id']])): ?>
                                                <p>No majors found for this course.</p>
                                            <?php else: ?>
                                                <ul>
                                                    <?php foreach ($majors[$course['course_id']] as $major): ?>
                                                        <li><?= htmlspecialchars($major['major_name']); ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                            <form method="post" action="actions/add_major.php">
                                                <input type="hidden" name="course_id" value="<?= $course['course_id']; ?>">
                                                <label>Add Major</label>
                                                <input type="text" name="major_name" placeholder="Enter new major" required>
                                                <button class="update-btn" type="submit">Add</button>
                                            </form>
                                        </div>
                                        <div class="semester-list">
                                            <h5>Semesters</h5>
                                            <?php if (empty($semesters[$course['course_id']])): ?>
                                                <p>No semesters found for this course.</p>
                                            <?php else: ?>
                                                <ul>
                                                    <?php foreach ($semesters[$course['course_id']] as $semester): ?>
                                                        <li><?= htmlspecialchars($semester['semester_label']); ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                        <form method="post" action="actions/add_course.php">
                            <input type="hidden" name="school_id" value="<?= $school['school_id']; ?>">
                            <label>Add Course</label>
                            <input type="text" name="course_name" placeholder="Enter new course" required>
                            <button class="update-btn" type="submit">Add</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
    <form method="post" action="actions/add_school.php">
        <label>Add School</label>
        <input type="text" name="school_name" placeholder="Enter new school" required>
        <button class="update-btn" type="submit">Add</button>
    </form>
</div>
 <!-- 5. Appliances -->
  <div class="settings-box">
    <h2>Appliances</h2>
    <form method="post" action="actions/add_appliance.php">
      <label>Add New Appliance</label>
      <input type="text" name="appliance_type" placeholder="Enter appliance name" required>
      <label>Fee (₱)</label>
      <input type="number" name="amount" step="0.01" min="0" placeholder="Enter fee" required>
      <button class="update-btn" type="submit">Add</button>
    </form>
    <div class="appliance-list">
      <h3>Existing Appliances</h3>
      <?php if (empty($appliances)): ?>
        <p>No appliances found.</p>
      <?php else: ?>
        <ul>
          <?php foreach ($appliances as $appliance): ?>
            <?php
            // Check if appliance is in use (linked to tenant_appliances)
            $stmt = $conn->prepare("SELECT COUNT(*) FROM tenant_appliances WHERE appliance_id = ?");
            $stmt->bind_param("i", $appliance['appliance_id']);
            $stmt->execute();
            $stmt->bind_result($count);
            $stmt->fetch();
            $stmt->close();
            $is_in_use = $count > 0;
            ?>
            <li class="appliance-item">
              <form method="post" action="actions/manage_appliance.php">
                <input type="hidden" name="appliance_id" value="<?= $appliance['appliance_id']; ?>">
                <span style="color: white;" ><?= htmlspecialchars($appliance['appliance_type']); ?></span>
                <input style="color: black;" type="number" name="amount" step="0.01" min="0" value="<?= $appliance['amount']; ?>" required>
                <button class="update-btn" type="submit" name="action" value="update">Update</button>
                <button class="delete-btn" type="submit" name="action" value="delete" <?= $is_in_use ? 'disabled title="Cannot delete: Appliance in use"' : ''; ?>>Delete</button>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
  <!-- 6. Consolidated Rates and Charges -->
  <div class="settings-box">
    <h2>Rates and Charges</h2>
    <form method="post" action="actions/update_rates.php">
      <label>Monthly Rate (₱)</label>
      <input type="text" name="monthly_rate" value="<?php echo htmlspecialchars($monthly_rate); ?>" required>
      <label>Late Payment Fee (₱)</label>
      <input type="text" name="late_payment_fee" value="<?php echo htmlspecialchars($late_payment_fee); ?>" required>
      <label>Overnight Guest Rate (₱)</label>
      <input type="text" name="overnight_rate" value="<?php echo htmlspecialchars($overnight_rate); ?>" required>
      <label>Water Overuse Charge (₱)</label>
      <input type="text" name="water_charge" value="<?php echo htmlspecialchars($water_charge); ?>" required>
      <label>Electric Overuse Charge (₱)</label>
      <input type="text" name="electric_charge" value="<?php echo htmlspecialchars($electric_charge); ?>" required>
      <button class="update-btn" type="submit">Save</button>
    </form>
  </div>
</div>

<script>
  function toggleSection(sectionId, indicator) {
    const section = document.getElementById(sectionId);
    if (section && indicator) {
        const isHidden = section.classList.contains('hidden');
        section.classList.toggle('hidden');
        
        // Update indicator class and text
        if (isHidden) {
            indicator.classList.remove('show');
            indicator.classList.add('hide');
            indicator.innerHTML = '<i class="fas fa-chevron-up"></i> Hide';
        } else {
            indicator.classList.remove('hide');
            indicator.classList.add('show');
            const targetText = indicator.closest('li').querySelector('span.toggle-indicator')?.getAttribute('data-target');
            const isCourses = targetText && targetText.includes('courses-');
            const isMajors = targetText && targetText.includes('details-');
            const isRooms = targetText && targetText.includes('rooms-');
            indicator.innerHTML = `<i class="fas fa-chevron-down"></i> ${isCourses ? 'Show Courses' : isMajors ? 'Show Majors' : isRooms ? 'Show Rooms' : 'Show'}`;
        }
    }
}
</script>