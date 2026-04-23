<?php
// record_payment.php
ini_set('display_errors', 1);
error_reporting(E_ALL);

include 'connection.php'; // Ensure this path is correct

header('Content-Type: application/json');
$response = ['success' => false, 'message' => 'An error occurred.'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $tenant_id = isset($_POST['tenant_id']) ? intval($_POST['tenant_id']) : 0;
    $base_room_rent_from_form = isset($_POST['monthly_bill']) ? floatval($_POST['monthly_bill']) : 0;
    $num_of_months_for_room = isset($_POST['num_of_months']) ? intval($_POST['num_of_months']) : 0; // Can be 0 if room fully paid
    $tender_amount = isset($_POST['tender']) ? floatval($_POST['tender']) : 0;
    $payment_date_input = isset($_POST['payment_date']) ? $_POST['payment_date'] : date('Y-m-d');

    if ($tenant_id > 0 && $base_room_rent_from_form >= 0 && $tender_amount >= 0 && $num_of_months_for_room >= 0) {
        if ($base_room_rent_from_form == 0 && $num_of_months_for_room > 0) {
             $response['message'] = 'Room rent amount cannot be zero if paying for room months.';
             echo json_encode($response);
             if ($conn) $conn->close();
             exit;
        }

        try {
            $conn->begin_transaction();

            $total_due_for_room = 0;
            if ($num_of_months_for_room > 0) {
                if ($base_room_rent_from_form <= 0) throw new Exception("Base room rent must be greater than zero if paying for room months.");
                $total_due_for_room = $base_room_rent_from_form * $num_of_months_for_room;
            }

            $total_due_for_appliances_this_transaction = 0;
            $appliance_payment_details_for_update = [];

            // Effective number of months to consider for appliance payment in this transaction.
            // If num_of_months_for_room > 0, appliances are paid for that many months (up to their limit).
            // If num_of_months_for_room is 0 (room fully paid), AND we want to allow paying for appliances,
            // we'd need a separate mechanism to determine appliance payment duration.
            // For now, this logic assumes appliance payment duration is tied to room payment duration sent from form.
            $effective_appliance_payment_months = $num_of_months_for_room;
            // If you want to allow paying ONLY for appliances when room is fully paid,
            // you'd need an additional input like 'num_of_months_for_appliances' from the form.
            // And then set $effective_appliance_payment_months based on that.
            // Example (if you had such an input):
            // if ($num_of_months_for_room == 0 && isset($_POST['num_of_months_for_appliances']) && intval($_POST['num_of_months_for_appliances']) > 0) {
            //    $effective_appliance_payment_months = intval($_POST['num_of_months_for_appliances']);
            // }


            if ($effective_appliance_payment_months > 0) {
                $stmt_get_apps = $conn->prepare(
                    "SELECT ta.tenant_app_id, a.appliance_id, a.amount as monthly_app_fee,
                            ta.intended_duration_months, ta.months_paid_for_appliance
                     FROM tenant_appliances ta
                     JOIN appliances a ON ta.appliance_id = a.appliance_id
                     WHERE ta.tenant_id = ? AND ta.status = 'Active' AND ta.months_paid_for_appliance < ta.intended_duration_months"
                );
                if (!$stmt_get_apps) throw new Exception("Prepare failed (get_apps): " . $conn->error);
                $stmt_get_apps->bind_param("i", $tenant_id);
                if (!$stmt_get_apps->execute()) throw new Exception("Execute failed (get_apps): " . $stmt_get_apps->error);
                $result_apps = $stmt_get_apps->get_result();
                $original_app_data_for_calc = []; // Store original months_paid for later

                while ($app_row = $result_apps->fetch_assoc()) {
                    $original_app_data_for_calc[$app_row['tenant_app_id']] = $app_row; // Store full row
                    $remaining_billable_for_app = intval($app_row['intended_duration_months']) - intval($app_row['months_paid_for_appliance']);
                    if ($remaining_billable_for_app > 0) {
                        $months_to_pay_for_this_app = min($effective_appliance_payment_months, $remaining_billable_for_app);
                        $amount_for_this_app_this_transaction = floatval($app_row['monthly_app_fee']) * $months_to_pay_for_this_app;
                        $total_due_for_appliances_this_transaction += $amount_for_this_app_this_transaction;
                        $appliance_payment_details_for_update[] = [
                            'tenant_app_id' => $app_row['tenant_app_id'],
                            'months_paid_in_this_transaction' => $months_to_pay_for_this_app, // Store this
                            'new_total_months_paid_for_appliance' => intval($app_row['months_paid_for_appliance']) + $months_to_pay_for_this_app,
                            'intended_duration_months' => intval($app_row['intended_duration_months'])
                        ];
                    }
                }
                $stmt_get_apps->close();
            }

            $grand_total_due_this_transaction = $total_due_for_room + $total_due_for_appliances_this_transaction;

            if ($grand_total_due_this_transaction == 0) {
                $conn->rollback();
                $response['success'] = true;
                $response['message'] = 'No payment required for this transaction.';
                echo json_encode($response);
                if ($conn) $conn->close();
                exit;
            }

            if ($tender_amount < $grand_total_due_this_transaction) {
                throw new Exception("Tender amount (₱" . number_format($tender_amount, 2) . ") is less than total due (₱" . number_format($grand_total_due_this_transaction, 2) . ").");
            }

            // --- Record Payment entry ---
            $primary_duration_for_payment_entry = 0;
            if ($num_of_months_for_room > 0) {
                $primary_duration_for_payment_entry = $num_of_months_for_room;
            } elseif ($effective_appliance_payment_months > 0 && count($appliance_payment_details_for_update) > 0) {
                 // If only appliances are paid, use the effective_appliance_payment_months if it was set.
                 // This part of logic for $primary_duration_for_payment_entry might need refinement
                 // if $effective_appliance_payment_months can be different from $num_of_months_for_room (e.g. from a separate input)
                $primary_duration_for_payment_entry = $effective_appliance_payment_months;
            }

            if ($primary_duration_for_payment_entry == 0 && $grand_total_due_this_transaction > 0) {
                // This case means total due > 0 but we couldn't determine a primary duration.
                // This might happen if only appliances were paid AND $effective_appliance_payment_months was 0.
                // It implies a logic flaw or UI mismatch. For safety, set to 1.
                $primary_duration_for_payment_entry = 1;
                 error_log("Warning: primary_duration_for_payment_entry was 0 but grand_total > 0. Tenant: $tenant_id. Setting to 1.");
            }
             if ($primary_duration_for_payment_entry == 0 && $grand_total_due_this_transaction == 0){
                // This is fine, means nothing was paid. Should have been caught by grand_total_due check.
             } else if ($primary_duration_for_payment_entry == 0 && $grand_total_due_this_transaction > 0) {
                 throw new Exception("Internal error: Cannot determine payment duration for a non-zero total due.");
             }


            $effective_monthly_bill_for_payment_entry = ($primary_duration_for_payment_entry > 0)
                ? ($grand_total_due_this_transaction / $primary_duration_for_payment_entry)
                : $grand_total_due_this_transaction; // If duration is somehow 0 but total isn't, bill is the total for 1 "unit"

             if ($primary_duration_for_payment_entry == 0 && $grand_total_due_this_transaction > 0) {
                $primary_duration_for_payment_entry = 1; // ensure it's at least 1 if we are inserting a payment
             }


            $stmt_insert_payment = $conn->prepare(
                "INSERT INTO payment (tenant_id, monthly_bill, num_of_months, tender, payment_date, mode_of_payment)
                 VALUES (?, ?, ?, ?, ?, 'cash')"
            );
            if (!$stmt_insert_payment) throw new Exception("Prepare failed (insert_payment): " . $conn->error);

            $stmt_insert_payment->bind_param("iddss",
                $tenant_id,
                $effective_monthly_bill_for_payment_entry,
                $primary_duration_for_payment_entry, // This is the "num_of_months" for the payment record
                $tender_amount,
                $payment_date_input
            );

            if (!$stmt_insert_payment->execute()) {
                throw new Exception("Execute failed (insert_payment): " . $stmt_insert_payment->error);
            }
            $stmt_insert_payment->close();

            // --- Update tenant_appliances (only if appliances were part of the transaction) ---
            if (count($appliance_payment_details_for_update) > 0 && $effective_appliance_payment_months > 0) {
                $stmt_update_app_paid = $conn->prepare(
                    "UPDATE tenant_appliances
                     SET months_paid_for_appliance = ?, status = IF(? >= intended_duration_months, 'Fully Paid', 'Active')
                     WHERE tenant_app_id = ?"
                );
                if (!$stmt_update_app_paid) throw new Exception("Prepare failed (update_app_paid): " . $conn->error);

                foreach ($appliance_payment_details_for_update as $app_detail) {
                    $stmt_update_app_paid->bind_param("iii",
                        $app_detail['new_total_months_paid_for_appliance'],
                        $app_detail['new_total_months_paid_for_appliance'],
                        $app_detail['tenant_app_id']
                    );
                    if (!$stmt_update_app_paid->execute()) {
                        throw new Exception("Execute failed (update_app_paid for tenant_app_id {$app_detail['tenant_app_id']}): " . $stmt_update_app_paid->error);
                    }
                }
                $stmt_update_app_paid->close();
            }

            $conn->commit();
            $response['success'] = true;
            $true_change = $tender_amount - $grand_total_due_this_transaction;
            $response['message'] = 'Payment recorded successfully! Actual Change: ₱' . number_format($true_change, 2);

        } catch (Exception $e) {
            $conn->rollback();
            $response['message'] = 'Error processing payment: ' . $e->getMessage();
            error_log("Payment Error in record_payment.php: " . $e->getMessage() . " for tenant_id: " . $tenant_id . " POST Data: " . print_r($_POST, true));
        }
    } else {
        $response['message'] = 'Invalid input. Please check all fields.';
        // ... (more specific error messages as needed)
    }
} else {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') $response['message'] = 'Invalid request method.';
    if (!$conn) $response['message'] = ($response['message'] ?? '') . ' Database connection failed.';
}

if ($conn) $conn->close();
echo json_encode($response);
?>