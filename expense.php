<?php
include 'header.php';
$current_page = basename($_SERVER['PHP_SELF']);

// Define month mapping globally
$monthMap = [
    "Jan" => "01", "Feb" => "02", "Mar" => "03",
    "Apr" => "04", "May" => "05", "Jun" => "06",
    "Jul" => "07", "Aug" => "08", "Sep" => "09",
    "Oct" => "10", "Nov" => "11", "Dec" => "12"
];

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_expense'])) {
    $month = $_POST['month'];
    $year = $_POST['year'];
    $waterBill = floatval($_POST['waterBill']);
    $electricBill = floatval($_POST['electricBill']);
    $otherExpenses = floatval($_POST['otherExpenses']);

    // Validate month
    if (!isset($monthMap[$month])) {
        echo "<script>alert('Invalid month selected.');</script>";
    } else {
        // Map month to a date (e.g., "Jan" + "2025" -> "2025-01-01")
        $expenseDate = "$year-" . $monthMap[$month] . "-01";

        // Check if expenses for this month and year already exist
        $checkStmt = $conn->prepare("SELECT COUNT(*) FROM expenses WHERE expense_date = ?");
        $checkStmt->bind_param("s", $expenseDate);
        $checkStmt->execute();
        $checkStmt->bind_result($count);
        $checkStmt->fetch();
        $checkStmt->close();

        if ($count > 0) {
            echo "<script>alert('Expenses for $month $year already exist. Please edit the existing entry or choose a different month/year.');</script>";
        } else {
            // Insert expenses into the database
            $stmt = $conn->prepare("INSERT INTO expenses (expense_date, amount, name_of_expense) VALUES (?, ?, ?)");
            
            // Water Bill
            $name_of_expense = "Water Bill";
            $stmt->bind_param("sds", $expenseDate, $waterBill, $name_of_expense);
            $stmt->execute();

            // Electricity Bill
            $name_of_expense = "Electricity Bill";
            $stmt->bind_param("sds", $expenseDate, $electricBill, $name_of_expense);
            $stmt->execute();

            // Other Expenses
            $name_of_expense = "Other Expenses";
            $stmt->bind_param("sds", $expenseDate, $otherExpenses, $name_of_expense);
            $stmt->execute();

            $stmt->close();
            echo "<script>alert('Expenses for $month $year saved successfully!');</script>";
        }
    }
}

// Handle history filter
$filterYear = isset($_POST['filter_year']) && $_POST['filter_year'] !== 'All' ? $_POST['filter_year'] : null;
$filterMonth = isset($_POST['filter_month']) && $_POST['filter_month'] !== 'All' ? $_POST['filter_month'] : null;

// Build the history query based on filters
$query = "SELECT expense_date, name_of_expense, amount FROM expenses";
$conditions = [];
$params = [];
$types = '';

if ($filterYear) {
    $conditions[] = "YEAR(expense_date) = ?";
    $params[] = $filterYear;
    $types .= 'i';
}

if ($filterMonth && isset($monthMap[$filterMonth])) {
    $monthNum = array_search($filterMonth, array_keys($monthMap)) + 1;
    $conditions[] = "MONTH(expense_date) = ?";
    $params[] = $monthNum;
    $types .= 'i';
}

if (!empty($conditions)) {
    $query .= " WHERE " . implode(" AND ", $conditions);
}

$query .= " ORDER BY expense_date DESC";
$historyStmt = $conn->prepare($query);

if (!empty($params)) {
    $historyStmt->bind_param($types, ...$params);
}

$historyStmt->execute();
$historyResult = $historyStmt->get_result();
$historyStmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Radyx - Expenses</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background-color: #1a1c2c;
            color: #ffffff;
            display: flex;
            min-height: 100vh;
        }
        .wrapper {
            max-width: 1400px;
            margin: 0 auto;
            width: calc(100% - 200px);
            display: flex;
            flex-grow: 1;
            padding: 20px 0;
        }
        .content {
            display: flex;
            gap: 50px;
            flex-grow: 1;
            justify-content: center;
            align-items: flex-start;
        }
        .expense-form, .expense-history {
            flex: 1;
            max-width: 600px;
            min-width: 400px;
        }
        .card {
            background-color: #25273a;
            padding: 20px;
            border-radius: 8px;
            border: 1px solid #3a3c4e;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
            height: 100%;
        }
        h3 {
            margin: 0 0 20px;
            font-size: 18px;
            text-transform: uppercase;
            color: #ffffff;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-size: 14px;
            color: #a1a1aa;
            text-transform: uppercase;
        }
        input, select {
            width: 100%;
            padding: 10px;
            margin-bottom: 15px;
            background-color: #1a1c2c;
            border: 1px solid #4a90e2;
            border-radius: 4px;
            color: #ffffff;
            font-size: 14px;
            box-sizing: border-box;
        }
        select {
            appearance: none;
            -webkit-appearance: none;
            -moz-appearance: none;
            background: url('data:image/svg+xml;utf8,<svg fill="%23a1a1aa" height="24" viewBox="0 0 24 24" width="24" xmlns="http://www.w3.org/2000/svg"><path d="M7 10l5 5 5-5z"/></svg>') no-repeat right 10px center;
            background-color: #1a1c2c;
        }
        button {
            background-color: #8b5cf6;
            color: #ffffff;
            border: none;
            padding: 10px 20px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            text-transform: uppercase;
            width: 100%;
        }
        button:hover {
            background-color: #a78bfa;
        }
        .expense-history table {
            width: 100%;
            border-collapse: collapse;
        }
        .expense-history th, .expense-history td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #3a3c4e;
        }
        .expense-history th {
            background-color: #1a1c2c;
            color: #a1a1aa;
            text-transform: uppercase;
            font-size: 12px;
        }
        .expense-history td {
            color: #ffffff;
        }
        .filter-form {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }
        .filter-form button {
            width: auto;
            padding: 10px;
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <div class="content">
            <div class="expense-form">
                <div class="card">
                    <h3>Enter Monthly Expenses</h3>
                    <form method="POST" action="">
                        <label for="year">Year</label>
                        <select id="year" name="year" required>
                            <?php
                            $startYear = 2020;
                            $endYear = 2035;
                            for ($year = $startYear; $year <= $endYear; $year++) {
                                echo "<option value='$year'>$year</option>";
                            }
                            ?>
                        </select>

                        <label for="month">Month</label>
                        <select id="month" name="month" required>
                            <option value="Jan">January</option>
                            <option value="Feb">February</option>
                            <option value="Mar">March</option>
                            <option value="Apr">April</option>
                            <option value="May">May</option>
                            <option value="Jun">June</option>
                            <option value="Jul">July</option>
                            <option value="Aug">August</option>
                            <option value="Sep">September</option>
                            <option value="Oct">October</option>
                            <option value="Nov">November</option>
                            <option value="Dec">December</option>
                        </select>

                        <label for="waterBill">Water Bill (₱)</label>
                        <input type="number" id="waterBill" name="waterBill" min="0" step="0.01" required>

                        <label for="electricBill">Electricity Bill (₱)</label>
                        <input type="number" id="electricBill" name="electricBill" min="0" step="0.01" required>

                        <label for="otherExpenses">Other Expenses (₱)</label>
                        <input type="number" id="otherExpenses" name="otherExpenses" min="0" step="0.01" required>

                        <button type="submit" name="submit_expense">Save Expenses</button>
                    </form>
                </div>
            </div>
            <div class="expense-history">
                <div class="card">
                    <h3>Expense History</h3>
                    <form method="POST" action="" class="filter-form">
                        <div>
                            <label for="filter_year">Filter by Year</label>
                            <select id="filter_year" name="filter_year">
                                <option value="All">All Years</option>
                                <?php
                                $startYear = 2020;
                                $endYear = 2035;
                                for ($year = $startYear; $year <= $endYear; $year++) {
                                    $selected = ($filterYear == $year) ? "selected" : "";
                                    echo "<option value='$year' $selected>$year</option>";
                                }
                                ?>
                            </select>
                        </div>
                        <div>
                            <label for="filter_month">Filter by Month</label>
                            <select id="filter_month" name="filter_month">
                                <option value="All">All Months</option>
                                <option value="Jan" <?php echo $filterMonth == "Jan" ? "selected" : ""; ?>>January</option>
                                <option value="Feb" <?php echo $filterMonth == "Feb" ? "selected" : ""; ?>>February</option>
                                <option value="Mar" <?php echo $filterMonth == "Mar" ? "selected" : ""; ?>>March</option>
                                <option value="Apr" <?php echo $filterMonth == "Apr" ? "selected" : ""; ?>>April</option>
                                <option value="May" <?php echo $filterMonth == "May" ? "selected" : ""; ?>>May</option>
                                <option value="Jun" <?php echo $filterMonth == "Jun" ? "selected" : ""; ?>>June</option>
                                <option value="Jul" <?php echo $filterMonth == "Jul" ? "selected" : ""; ?>>July</option>
                                <option value="Aug" <?php echo $filterMonth == "Aug" ? "selected" : ""; ?>>August</option>
                                <option value="Sep" <?php echo $filterMonth == "Sep" ? "selected" : ""; ?>>September</option>
                                <option value="Oct" <?php echo $filterMonth == "Oct" ? "selected" : ""; ?>>October</option>
                                <option value="Nov" <?php echo $filterMonth == "Nov" ? "selected" : ""; ?>>November</option>
                                <option value="Dec" <?php echo $filterMonth == "Dec" ? "selected" : ""; ?>>December</option>
                            </select>
                        </div>
                        <button type="submit">Filter</button>
                    </form>
                    <?php if ($historyResult->num_rows > 0): ?>
                        <table>
                            <thead>
                                <tr>
                                    <th>Year</th>
                                    <th>Month</th>
                                    <th>Expense Type</th>
                                    <th>Amount (₱)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($row = $historyResult->fetch_assoc()): ?>
                                    <tr>
                                        <td><?php echo date('Y', strtotime($row['expense_date'])); ?></td>
                                        <td><?php echo date('F', strtotime($row['expense_date'])); ?></td>
                                        <td><?php echo $row['name_of_expense']; ?></td>
                                        <td><?php echo number_format($row['amount'], 2); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p>No expense history available.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php include 'footer.php'; ?>
</body>
</html>