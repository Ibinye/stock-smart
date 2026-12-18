
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only administrators and managers can view sales reports
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"], ["administrator", "manager"])
) {
    header("Location: login.php");
    exit;
}

// Get overall sales summary
$stmt = $conn->query("
    SELECT
        COALESCE(SUM(total_amount), 0) AS total_sales,
        COALESCE(SUM(quantity_sold), 0) AS total_quantity,
        COUNT(DISTINCT
            COALESCE(
                NULLIF(receipt_number, ''),
                CONCAT('sale-', id)
            )
        ) AS total_transactions
    FROM sales
");

$summary = $stmt->fetch(PDO::FETCH_ASSOC);

$total_sales = $summary["total_sales"];
$total_quantity = $summary["total_quantity"];
$total_transactions = $summary["total_transactions"];

// Get performance of every sales representative
// Representatives with no sales are also displayed.
$stmt = $conn->query("
    SELECT
        users.id,
        users.full_name,
        COUNT(sales.id) AS sales_items,
        COALESCE(SUM(sales.quantity_sold), 0) AS total_quantity,
        COALESCE(SUM(sales.total_amount), 0) AS total_revenue,
        COUNT(DISTINCT
            CASE
                WHEN sales.id IS NOT NULL THEN
                    COALESCE(
                        NULLIF(sales.receipt_number, ''),
                        CONCAT('sale-', sales.id)
                    )
            END
        ) AS total_transactions
    FROM users
    LEFT JOIN sales ON users.id = sales.user_id
    WHERE users.role = 'sales_representative'
    GROUP BY users.id, users.full_name
    ORDER BY total_revenue DESC
");

$representatives = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Prepare representative chart data
$rep_labels = [];
$rep_revenue = [];

foreach ($representatives as $rep) {
    $rep_labels[] = $rep["full_name"];
    $rep_revenue[] = (float)$rep["total_revenue"];
}

// Get detailed sales records
$stmt = $conn->query("
    SELECT
        sales.id,
        sales.receipt_number,
        products.product_name,
        users.full_name,
        sales.quantity_sold,
        sales.unit_price,
        sales.total_amount,
        sales.sale_date
    FROM sales
    INNER JOIN products ON sales.product_id = products.id
    INNER JOIN users ON sales.user_id = users.id
    ORDER BY sales.sale_date DESC
");

$sales_records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get monthly sales revenue for the last 6 months
$start_date = new DateTime("first day of this month");
$start_date->modify("-5 months");

$stmt = $conn->prepare("
    SELECT
        DATE_FORMAT(sale_date, '%Y-%m') AS sales_month,
        SUM(total_amount) AS monthly_revenue
    FROM sales
    WHERE sale_date >= :start_date
    GROUP BY DATE_FORMAT(sale_date, '%Y-%m')
    ORDER BY sales_month ASC
");

$stmt->execute([
    ":start_date" => $start_date->format("Y-m-d")
]);

$monthly_results = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$chart_labels = [];
$chart_values = [];

$month_date = clone $start_date;

for ($i = 0; $i < 6; $i++) {
    $month_key = $month_date->format("Y-m");

    $chart_labels[] = $month_date->format("M Y");
    $chart_values[] = (float)($monthly_results[$month_key] ?? 0);

    $month_date->modify("+1 month");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sales Reports | Stock Smart</title>

    <link rel="stylesheet" href="css/dashboard.css">

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        .report-summary {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }

        .report-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }

        .report-card h3 {
            color: #666;
            font-size: 14px;
            margin-bottom: 12px;
        }

        .report-card strong {
            color: #176b3a;
            font-size: 25px;
        }

        .report-container,
        .chart-container {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            margin-bottom: 25px;
        }

        .report-container h2,
        .chart-container h2 {
            color: #176b3a;
            margin-bottom: 20px;
        }

        .chart-area {
            position: relative;
            height: 350px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th, td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        th {
            background: #f0f8f2;
            color: #176b3a;
        }

        .empty-message {
            padding: 15px;
            background: #f0f8f2;
            color: #176b3a;
            border-radius: 7px;
        }

        .back-button {
            display: inline-block;
            background: #198754;
            color: white;
            padding: 10px 16px;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
        }

        .back-button:hover {
            background: #146c43;
        }

        @media(max-width: 800px) {
            .report-summary {
                grid-template-columns: 1fr;
            }

            .chart-area {
                height: 280px;
            }
        }
    </style>
</head>

<body>

<div class="dashboard-container">

    <main class="main-content">

        <div class="topbar">
            <h1>Sales Reports</h1>

            <span>
                Welcome,
                <?php echo htmlspecialchars($_SESSION["full_name"]); ?>
            </span>
        </div>

        <!-- Back to Dashboard -->
        <div style="display:flex; justify-content:flex-end; padding:20px 25px;">

            <a href="<?php
                echo $_SESSION["role"] === "administrator"
                    ? "admin_dashboard.php"
                    : "manager_dashboard.php";
            ?>" class="back-button">

                <i class="fa-solid fa-arrow-left"></i>
                Back to Dashboard
            </a>

        </div>

        <!-- Overall Sales Summary -->
        <div class="report-summary">

            <div class="report-card">
                <h3>Total Sales Revenue</h3>
                <strong>
                    ₦<?php echo number_format((float)$total_sales, 2); ?>
                </strong>
            </div>

            <div class="report-card">
                <h3>Total Transactions</h3>
                <strong>
                    <?php echo (int)$total_transactions; ?>
                </strong>
            </div>

            <div class="report-card">
                <h3>Total Items Sold</h3>
                <strong>
                    <?php echo (int)$total_quantity; ?>
                </strong>
            </div>

        </div>

        <!-- Sales Representative Performance Table -->
        <div class="report-container">

            <h2>
                <i class="fa-solid fa-users"></i>
                Sales Representative Performance
            </h2>

            <?php if (!empty($representatives)): ?>

                <div class="table-wrapper">

                    <table>
                        <thead>
                            <tr>
                                <th>Sales Representative</th>
                                <th>Transactions</th>
                                <th>Items Sold</th>
                                <th>Total Revenue</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($representatives as $rep): ?>

                            <tr>
                                <td>
                                    <?php echo htmlspecialchars($rep["full_name"]); ?>
                                </td>

                                <td>
                                    <?php echo (int)$rep["total_transactions"]; ?>
                                </td>

                                <td>
                                    <?php echo (int)$rep["total_quantity"]; ?>
                                </td>

                                <td>
                                    ₦<?php echo number_format(
                                        (float)$rep["total_revenue"], 2
                                    ); ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                        </tbody>
                    </table>

                </div>

            <?php else: ?>

                <p class="empty-message">
                    No sales representatives have been registered yet.
                </p>

            <?php endif; ?>

        </div>

        <!-- Representative Comparison Chart -->
        <div class="chart-container">

            <h2>
                <i class="fa-solid fa-chart-bar"></i>
                Sales by Representative
            </h2>

            <?php if (!empty($representatives)): ?>

                <div class="chart-area">
                    <canvas id="representativeChart"></canvas>
                </div>

            <?php else: ?>

                <p class="empty-message">
                    No sales representative data is available.
                </p>

            <?php endif; ?>

        </div>

        <!-- Monthly Sales Chart -->
        <div class="chart-container">

            <h2>
                <i class="fa-solid fa-chart-column"></i>
                Monthly Sales Performance
            </h2>

            <div class="chart-area">
                <canvas id="salesChart"></canvas>
            </div>

        </div>

        <!-- Detailed Sales History -->
        <div class="report-container">

            <h2>
                <i class="fa-solid fa-receipt"></i>
                Sales Transaction History
            </h2>

            <?php if (!empty($sales_records)): ?>

                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>Receipt Number</th>
                                <th>Product</th>
                                <th>Sales Representative</th>
                                <th>Quantity Sold</th>
                                <th>Unit Price</th>
                                <th>Total Amount</th>
                                <th>Date</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($sales_records as $sale): ?>

                            <tr>

                                <td>
                                    <?php echo htmlspecialchars(
                                        $sale["receipt_number"] ?: "Sale-" . $sale["id"]
                                    ); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($sale["product_name"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($sale["full_name"]); ?>
                                </td>

                                <td>
                                    <?php echo (int)$sale["quantity_sold"]; ?>
                                </td>

                                <td>
                                    ₦<?php echo number_format(
                                        (float)$sale["unit_price"], 2
                                    ); ?>
                                </td>

                                <td>
                                    ₦<?php echo number_format(
                                        (float)$sale["total_amount"], 2
                                    ); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($sale["sale_date"]); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <p class="empty-message">
                    No sales transactions have been recorded yet.
                </p>

            <?php endif; ?>

        </div>


    </main>

</div>

<script>

// Monthly sales chart
const chartLabels = <?php echo json_encode($chart_labels); ?>;
const chartValues = <?php echo json_encode($chart_values); ?>;

new Chart(document.getElementById("salesChart"), {

    type: "bar",

    data: {
        labels: chartLabels,

        datasets: [{
            label: "Monthly Sales Revenue (₦)",
            data: chartValues,
            backgroundColor: "#198754",
            borderRadius: 7,
            maxBarThickness: 55
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        scales: {
            y: {
                beginAtZero: true,
                title: {
                    display: true,
                    text: "Sales Revenue (₦)"
                }
            },

            x: {
                title: {
                    display: true,
                    text: "Month"
                }
            }
        }
    }

});


// Sales representative comparison chart
const repLabels = <?php
    echo json_encode(
        $rep_labels,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
?>;

const repRevenue = <?php echo json_encode($rep_revenue); ?>;

const repCanvas = document.getElementById("representativeChart");

if (repCanvas) {

    new Chart(repCanvas, {

        type: "bar",

        data: {
            labels: repLabels,

            datasets: [{
                label: "Total Sales Revenue (₦)",
                data: repRevenue,
                backgroundColor: "#198754",
                borderRadius: 7,
                maxBarThickness: 55
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,

            plugins: {
                legend: {
                    display: true
                }
            },

            scales: {
                y: {
                    beginAtZero: true,
                    title: {
                        display: true,
                        text: "Revenue (₦)"
                    }
                },

                x: {
                    title: {
                        display: true,
                        text: "Sales Representatives"
                    }
                }
            }
        }

    });

}

</script>

</body>
</html>
