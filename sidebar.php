<?php
require_once 'connection.php';

$current_page = basename($_SERVER['PHP_SELF']);

// Check if all settings-related tables and floors/rooms have data for the user
$settings_complete = false;
$has_floors = false;
$has_rooms = false;

if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];

    // Check settings table
    $stmt = $conn->prepare("SELECT COUNT(*) FROM settings WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($settings_count);
    $stmt->fetch();
    $has_settings = $settings_count > 0;
    $stmt->close();

    // Check business_info table
    $stmt = $conn->prepare("SELECT COUNT(*) FROM business_info WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $stmt->bind_result($business_count);
    $stmt->fetch();
    $has_business_info = $business_count > 0;
    $stmt->close();

    // Check school_year table
    $stmt = $conn->prepare("SELECT COUNT(*) FROM school_year");
    $stmt->execute();
    $stmt->bind_result($school_year_count);
    $stmt->fetch();
    $has_school_year = $school_year_count > 0;
    $stmt->close();

    // Check schools table
    $stmt = $conn->prepare("SELECT COUNT(*) FROM schools");
    $stmt->execute();
    $stmt->bind_result($schools_count);
    $stmt->fetch();
    $has_schools = $schools_count > 0;
    $stmt->close();

    $stmt = $conn->prepare("SELECT COUNT(*) FROM courses");
    $stmt->execute();
    $stmt->bind_result($course_count);
    $stmt->fetch();
    $has_course = $course_count > 0;
    $stmt->close();

    $stmt = $conn->prepare("SELECT COUNT(*) FROM majors");
    $stmt->execute();
    $stmt->bind_result($major_count);
    $stmt->fetch();
    $has_major = $major_count > 0;
    $stmt->close();

    // Check appliances table
    $stmt = $conn->prepare("SELECT COUNT(*) FROM appliances");
    $stmt->execute();
    $stmt->bind_result($appliances_count);
    $stmt->fetch();
    $has_appliances = $appliances_count > 0;
    $stmt->close();

    // Settings are complete if all required tables have data
    $settings_complete = $has_settings && $has_business_info && $has_school_year && $has_schools && $has_appliances && $has_course && $has_major;

    if ($settings_complete) {
        // Check floors
        $stmt = $conn->prepare("SELECT COUNT(*) FROM floors");
        $stmt->execute();
        $stmt->bind_result($floors_count);
        $stmt->fetch();
        $has_floors = $floors_count > 0;
        $stmt->close();

        // Check rooms
        $stmt = $conn->prepare("SELECT COUNT(*) FROM rooms");
        $stmt->execute();
        $stmt->bind_result($rooms_count);
        $stmt->fetch();
        $has_rooms = $rooms_count > 0;
        $stmt->close();
    }
}

// Determine if all navigation links should be unlocked
$all_unlocked = $settings_complete && $has_floors && $has_rooms;
?>

<div class="sidebar">
    <h2 class="logo">Rady<span>x</span></h2>
    <ul class="nav-list">
        <li class="<?= $current_page == 'dashboard.php' ? 'active' : '' ?>">
            <?php if ($all_unlocked): ?>
                <a href="dashboard.php" class="nav-link"><i class="fa fa-chart-line"></i> Dashboard</a>
            <?php else: ?>
                <span class="nav-link disabled" title="Complete all settings and add floors/rooms to unlock"><i class="fa fa-chart-line"></i> Dashboard</span>
            <?php endif; ?>
        </li>
        <li class="<?= $current_page == 'tenants.php' ? 'active' : '' ?>">
            <?php if ($all_unlocked): ?>
                <a href="tenants.php" class="nav-link"><i class="fa fa-user-friends"></i> Tenants</a>
            <?php else: ?>
                <span class="nav-link disabled" title="Complete all settings and add floors/rooms to unlock"><i class="fa fa-user-friends"></i> Tenants</span>
            <?php endif; ?>
        </li>
        <li class="<?= $current_page == 'migrate_tenants.php' ? 'active' : '' ?>">
            <?php if ($all_unlocked): ?>
                <a href="migrate_tenants.php" class="nav-link"><i class="fas fa-walking"></i> Migration</a>
            <?php else: ?>
                <span class="nav-link disabled" title="Complete all settings and add floors/rooms to unlock"><i class="fas fa-walking"></i> Migration</span>
            <?php endif; ?>
        </li>
        <li class="<?= $current_page == 'rooms.php' ? 'active' : '' ?>">
            <?php if ($settings_complete): ?>
                <a href="rooms.php" class="nav-link"><i class="fa fa-door-open"></i> Rooms</a>
            <?php else: ?>
                <span class="nav-link disabled" title="Complete all settings to unlock"><i class="fa fa-door-open"></i> Rooms</span>
            <?php endif; ?>
        </li>
        <li class="<?= $current_page == 'beds.php' ? 'active' : '' ?>">
            <?php if ($all_unlocked): ?>
                <a href="beds.php" class="nav-link"><i class="fa fa-bed"></i> Beds</a>
            <?php else: ?>
                <span class="nav-link disabled" title="Complete all settings and add floors/rooms to unlock"><i class="fa fa-bed"></i> Beds</span>
            <?php endif; ?>
        </li>
        <li class="<?= $current_page == 'register.php' ? 'active' : '' ?>">
            <?php if ($all_unlocked): ?>
                <a href="register.php" class="nav-link"><i class="fa fa-file-alt"></i> Register</a>
            <?php else: ?>
                <span class="nav-link disabled" title="Complete all settings and add floors/rooms to unlock"><i class="fa fa-file-alt"></i> Register</span>
            <?php endif; ?>
        </li>
        <li class="<?= $current_page == 'billing.php' ? 'active' : '' ?>">
            <?php if ($all_unlocked): ?>
                <a href="billing.php" class="nav-link"><i class="fas fa-coins"></i> Billing & Payments</a>
            <?php else: ?>
                <span class="nav-link disabled" title="Complete all settings and add floors/rooms to unlock"><i class="fas fa-coins"></i> Billing & Payments</span>
            <?php endif; ?>
        </li>
        <li class="<?= $current_page == 'expense.php' ? 'active' : '' ?>">
            <?php if ($all_unlocked): ?>
                <a href="expense.php" class="nav-link"><i class="fas fa-coins"></i> Expenses</a>
            <?php else: ?>
                <span class="nav-link disabled" title="Complete all settings and add floors/rooms to unlock"><i class="fas fa-coins"></i> Billing & Payments</span>
            <?php endif; ?>
        </li>
        <li class="<?= $current_page == 'settings.php' ? 'active' : '' ?>">
            <a href="settings.php" class="nav-link"><i class="fa fa-gear"></i> Settings</a>
        </li>
        <li class="<?= $current_page == 'logout.php' ? 'active' : '' ?>">
            <a href="landing.php" class="nav-link" onclick="return confirm('Are you sure you want to Logout?')"><i class="fas fa-power-off"></i> Logout</a>
        </li>
    </ul>
</div>

<style>
.nav-list .disabled {
    color: #6c757d;
    cursor: not-allowed;
    opacity: 0.6;
    text-decoration: none;
    pointer-events: none;
}
.nav-list .disabled:hover {
    background: none;
    color: #6c757d;
}
</style>