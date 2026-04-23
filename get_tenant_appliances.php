<?php
// get_tenant_appliances.php
header('Content-Type: application/json');
include 'connection.php';

$tenant_id = isset($_GET['tenant_id']) ? intval($_GET['tenant_id']) : 0;
if (!$tenant_id) {
    echo json_encode([]);
    exit;
}

$sql = "SELECT ta.tenant_app_id, a.appliance_type, a.amount
        FROM tenant_appliances ta
        JOIN appliances a ON ta.appliance_id = a.appliance_id
        WHERE ta.tenant_id = $tenant_id AND ta.status = 'Active'";
$result = $conn->query($sql);

$appliances = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $appliances[] = $row;
    }
}
echo json_encode($appliances);
