
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

// Protect the sales representative dashboard
if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "sales_representative"
) {
    header("Location: login.php");
    exit;
}

$full_name = $_SESSION["full_name"];
$user_id = $_SESSION["user_id"];
$sales_rep_id = "SR-" . str_pad($user_id, 3, "0", STR_PAD_LEFT);

$order_message = $_SESSION["order_message"] ?? "";
unset($_SESSION["order_message"]);

// Create CSRF token for order processing
if (empty($_SESSION["order_csrf_token"])) {
    $_SESSION["order_csrf_token"] = bin2hex(random_bytes(32));
}

// Get today's sales summary
$stmt = $conn->prepare("
    SELECT
        COALESCE(SUM(total_amount), 0) AS total_revenue,
        COALESCE(SUM(quantity_sold), 0) AS total_items,
        COUNT(DISTINCT
            COALESCE(
                NULLIF(receipt_number, ''),
                CONCAT('sale-', id)
            )
        ) AS total_transactions
    FROM sales
    WHERE user_id = :user_id
    AND DATE(sale_date) = CURDATE()
");

$stmt->execute([":user_id" => $user_id]);
$summary = $stmt->fetch(PDO::FETCH_ASSOC);

$total_revenue = $summary["total_revenue"] ?? 0;
$total_items = $summary["total_items"] ?? 0;
$total_transactions = $summary["total_transactions"] ?? 0;
 
// Get this month's sales summary
$stmt = $conn->prepare("
    SELECT
        COALESCE(SUM(total_amount), 0) AS monthly_revenue,
        COALESCE(SUM(quantity_sold), 0) AS monthly_items,
        COUNT(DISTINCT
            COALESCE(
                NULLIF(receipt_number, ''),
                CONCAT('sale-', id)
            )
        ) AS monthly_transactions
    FROM sales
    WHERE user_id = :user_id
    AND sale_date >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
    AND sale_date < DATE_FORMAT(
        DATE_ADD(CURDATE(), INTERVAL 1 MONTH),
        '%Y-%m-01'
    )
");

$stmt->execute([":user_id" => $user_id]);
$monthly_summary = $stmt->fetch(PDO::FETCH_ASSOC);

$monthly_revenue = $monthly_summary["monthly_revenue"] ?? 0;
$monthly_items = $monthly_summary["monthly_items"] ?? 0;
$monthly_transactions = $monthly_summary["monthly_transactions"] ?? 0;

// Get products sold today
$stmt = $conn->prepare("
    SELECT
        products.product_name,
        SUM(sales.quantity_sold) AS quantity_sold
    FROM sales
    INNER JOIN products
        ON sales.product_id = products.id
    WHERE sales.user_id = :user_id
    AND DATE(sales.sale_date) = CURDATE()
    GROUP BY products.id, products.product_name
    ORDER BY quantity_sold DESC
");

$stmt->execute([":user_id" => $user_id]);
$daily_sales = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Prepare daily chart information
$chart_labels = [];
$chart_values = [];

foreach ($daily_sales as $sale) {
    $chart_labels[] = $sale["product_name"];
    $chart_values[] = (int) $sale["quantity_sold"];
}


// ======================================
// MONTHLY SALES REVENUE - LAST 6 MONTHS
// ======================================

// Get the first day of the month, five months ago
$month_start = new DateTime("first day of this month");
$month_start->modify("-5 months");

// Get the first day of next month
$next_month_start = new DateTime("first day of next month");

$start_date = $month_start->format("Y-m-d 00:00:00");
$end_date = $next_month_start->format("Y-m-d 00:00:00");

// Get monthly revenue for this sales representative
$stmt = $conn->prepare("
    SELECT
        DATE_FORMAT(sale_date, '%Y-%m') AS month_key,
        SUM(total_amount) AS monthly_revenue
    FROM sales
    WHERE user_id = :user_id
    AND sale_date >= :start_date
    AND sale_date < :end_date
    GROUP BY DATE_FORMAT(sale_date, '%Y-%m')
    ORDER BY month_key ASC
");

$stmt->execute([
    ":user_id" => $user_id,
    ":start_date" => $start_date,
    ":end_date" => $end_date
]);

$monthly_results = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Store database results by month
$monthly_revenue_data = [];

foreach ($monthly_results as $row) {
    $monthly_revenue_data[$row["month_key"]] =
        (float) $row["monthly_revenue"];
}


// Prepare six months for the chart.
// Months without sales will display ₦0.
$monthly_labels = [];
$monthly_values = [];

$current_month = clone $month_start;

for ($i = 0; $i < 6; $i++) {

    $month_key = $current_month->format("Y-m");

    $monthly_labels[] = $current_month->format("M Y");

    $monthly_values[] =
        $monthly_revenue_data[$month_key] ?? 0;

    $current_month->modify("+1 month");
}


// Count pending and processing assigned orders
// Get completed customer orders handled by this sales representative
$stmt = $conn->prepare("
    SELECT
        id,
        order_number,
        customer_name,
        total_amount,
        created_at
    FROM orders
    WHERE assigned_to = :user_id
    AND order_status = 'completed'
    ORDER BY created_at DESC
");

$stmt->execute([":user_id" => $user_id]);

$completed_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
$active_count_stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM orders
    WHERE assigned_to = :user_id
    AND order_status IN ('pending', 'processing')
");

$active_count_stmt->execute([":user_id" => $user_id]);

$active_assigned_orders_count =
    (int) $active_count_stmt->fetchColumn();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sales Dashboard | Stock Smart</title>

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <link rel="stylesheet" href="css/dashboard.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>

        .sales-summary {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin: 25px 0;
        }

        .summary-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }

        .summary-card i {
            font-size: 25px;
            color: #198754;
            margin-bottom: 12px;
        }

        .summary-card h3 {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
        }

        .summary-card p {
            font-size: 25px;
            font-weight: bold;
            color: #176b3a;
        }

        .sales-chart-container {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 30px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }

        .sales-chart-container h2 {
            color: #176b3a;
            margin-bottom: 20px;
        }

        .sales-chart-area {
            position: relative;
            height: 350px;
        }

        .no-sales {
            text-align: center;
            color: #777;
            padding: 35px 10px;
        }

        .assigned-badge {
            background: #dc3545;
            color: white;
            padding: 3px 8px;
            border-radius: 20px;
            font-size: 11px;
            margin-left: auto;
        }

        .chart-description {
            color: #777;
            font-size: 14px;
            margin-top: -10px;
            margin-bottom: 20px;
        }

        @media (max-width: 768px) {

            .sales-summary {
                grid-template-columns: 1fr;
            }

            .sales-chart-area {
                height: 280px;
            }

        }

    </style>

</head>

<body>

<div class="dashboard-container">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="sidebar-brand">
            <i class="fa-solid fa-cube"></i>
            <h2>Stock <span>Smart</span></h2>
        </div>

        <p class="menu-heading">SALES MENU</p>

        <nav>

            <a href="sales_dashboard.php" class="active">
                <i class="fa-solid fa-house"></i>
                Dashboard
            </a>

            <a href="available_products.php">
                <i class="fa-solid fa-box"></i>
                Available Products
            </a>

            <a href="record_sale.php">
                <i class="fa-solid fa-cart-shopping"></i>
                Record Sales
            </a>

            <a href="stock_levels.php">
                <i class="fa-solid fa-chart-column"></i>
                Check Stock Levels
            </a>

            <a href="low_stock.php">
                <i class="fa-solid fa-triangle-exclamation"></i>
                Stock Alerts
            </a>

            <a href="notifications.php">
                <i class="fa-solid fa-bell"></i>
                <span>Stock Notifications</span>
            </a>

            <a href="my_sales.php">
                <i class="fa-solid fa-clock-rotate-left"></i>
                <span>My Sales History</span>
            </a>

            <!-- MY ASSIGNED ORDERS -->
            <a href="my_assigned_orders.php">

                <i class="fa-solid fa-clipboard-list"></i>

                <span>My Assigned Orders</span>

                <?php if ($active_assigned_orders_count > 0): ?>

                    <span class="assigned-badge">
                        <?php echo $active_assigned_orders_count; ?>
                    </span>

                <?php endif; ?>

            </a>

            <a href="change_password.php">
                <i class="fa-solid fa-lock"></i>
                <span>Change Password</span>
            </a>

        </nav>

        <div class="sidebar-bottom">

            <a href="logout.php">
                <i class="fa-solid fa-right-from-bracket"></i>
                Logout
            </a>

        </div>

    </aside>


    <!-- MAIN CONTENT -->
    <main class="main-content">

        <header class="topbar">

            
      
<div>
    <h1>Sales Representative Dashboard</h1>
    <p>View products and record your sales activities.</p>
</div>

<div class="user-profile">

    <i class="fa-solid fa-circle-user"></i>

    <div class="user-details">

        <div class="user-name-status">
            <strong>
                <?php echo htmlspecialchars($full_name); ?>
            </strong>

            <small class="account-status">
                <i class="fa-solid fa-circle-check"></i>
                Active
            </small>
        </div>

        <small class="rep-id">
            Sales Representative ID:
            <?php echo htmlspecialchars($sales_rep_id); ?>
        </small>

    </div>

</div>



        </header>


        <!-- WELCOME BANNER -->
        <section class="welcome-banner">

            <div>

                <h2>
                    Welcome, <?php echo htmlspecialchars($full_name); ?>!
                </h2>

                <p>
                    Check product availability, record sales and
                    stay updated on stock information.
                </p>

            </div>

            <i class="fa-solid fa-cart-shopping"></i>

        </section>


        <!-- ORDER PROCESSING MESSAGE -->
        <?php if (!empty($order_message)): ?>

            <div style="
                background: #eaf5ed;
                color: #176b3a;
                padding: 15px;
                border-radius: 8px;
                margin: 20px 0;
            ">

                <?php echo htmlspecialchars($order_message); ?>

            </div>

        <?php endif; ?>


        <!-- TODAY'S SALES SUMMARY -->
        <section class="sales-summary">

            <div class="summary-card">

                <i class="fa-solid fa-money-bill-wave"></i>

                <h3>Today's Revenue</h3>

                <p>
                    ₦<?php echo number_format((float)$total_revenue, 2); ?>
                </p>

            </div>

            <div class="summary-card">

                <i class="fa-solid fa-boxes-stacked"></i>

                <h3>Items Sold Today</h3>

                <p>
                    <?php echo number_format((int)$total_items); ?>
                </p>

            </div>

            <div class="summary-card">

                <i class="fa-solid fa-receipt"></i>

                <h3>Customer Transactions</h3>

                <p>
                    <?php echo number_format((int)$total_transactions); ?>
                </p>

            </div>

        </section>


<!-- THIS MONTH'S SALES SUMMARY -->
<section class="sales-summary">

    <div class="summary-card">

        <i class="fa-solid fa-money-bill-trend-up"></i>

        <h3>This Month's Revenue</h3>

        <p>
            ₦<?php echo number_format((float)$monthly_revenue, 2); ?>
        </p>

    </div>

    <div class="summary-card">

        <i class="fa-solid fa-boxes-stacked"></i>

        <h3>Items Sold This Month</h3>

        <p>
            <?php echo number_format((int)$monthly_items); ?>
        </p>

    </div>

    <div class="summary-card">

        <i class="fa-solid fa-receipt"></i>

        <h3>Transactions This Month</h3>

        <p>
            <?php echo number_format((int)$monthly_transactions); ?>
        </p>

    </div>

</section>


        <!-- DAILY SALES CHART -->
        <section class="sales-chart-container">

            <h2>
                <i class="fa-solid fa-chart-column"></i>
                Products Sold Today
            </h2>

            <?php if (empty($daily_sales)): ?>

                <div class="no-sales">

                    <i class="fa-solid fa-chart-simple fa-2x"></i>

                    <p>No sales have been recorded today.</p>

                    <p>
                        Your daily sales chart will appear here
                        after recording a sale.
                    </p>

                </div>

            <?php else: ?>

                <div class="sales-chart-area">

                    <canvas id="dailySalesChart"></canvas>

                </div>

            <?php endif; ?>

        </section>


        <!-- MONTHLY SALES REVENUE CHART -->
        <section class="sales-chart-container">

            <h2>
                <i class="fa-solid fa-chart-line"></i>
                Monthly Sales Revenue
            </h2>

            <p class="chart-description">
                Your total sales revenue over the last six months.
            </p>

            <div class="sales-chart-area">

                <canvas id="monthlySalesChart"></canvas>

            </div>

        </section>


<!-- MY COMPLETED CUSTOMER ORDERS -->
<section class="sales-chart-container">

    <h2>
        <i class="fa-solid fa-circle-check"></i>
        My Completed Customer Orders
    </h2>

    <?php if (empty($completed_orders)): ?>

        <div class="no-sales">

            <i class="fa-solid fa-clipboard-check fa-2x"></i>

            <p>You have not completed any customer orders yet.</p>

        </div>

    <?php else: ?>

        <div style="overflow-x: auto;">

            <table style="
                width: 100%;
                border-collapse: collapse;
                text-align: left;
            ">

                <thead>

                    <tr style="background: #eaf5ed;">

                        <th style="padding: 14px;">Order Number</th>

                        <th style="padding: 14px;">Customer Name</th>

                        <th style="padding: 14px;">Order Date</th>

                        <th style="padding: 14px;">Total Amount</th>

                        <th style="padding: 14px;">Status</th>

                        <th style="padding: 14px;">Receipt</th>

                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($completed_orders as $order): ?>

                        <tr style="border-bottom: 1px solid #eee;">

                            <td style="padding: 14px;">
                                <?php echo htmlspecialchars($order["order_number"]); ?>
                            </td>

                            <td style="padding: 14px;">
                                <?php echo htmlspecialchars($order["customer_name"]); ?>
                            </td>

                            <td style="padding: 14px;">
                                <?php echo date(
                                    "d M Y",
                                    strtotime($order["created_at"])
                                ); ?>
                            </td>

                            <td style="padding: 14px;">
                                ₦<?php echo number_format(
                                    (float)$order["total_amount"],
                                    2
                                ); ?>
                            </td>

                            <td style="padding: 14px;">

                                <span style="
                                    background: #d1e7dd;
                                    color: #176b3a;
                                    padding: 6px 10px;
                                    border-radius: 20px;
                                    font-size: 12px;
                                    font-weight: bold;
                                ">
                                    Completed
                                </span>

                            </td>

                            <td style="padding: 14px;">

                                <a
                                    href="receipt.php?number=<?php echo urlencode($order["order_number"]); ?>"
                                    target="_blank"
                                    style="
                                        color: #198754;
                                        text-decoration: none;
                                        font-weight: bold;
                                    "
                                >
                                    <i class="fa-solid fa-print"></i>
                                    View Receipt
                                </a>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php endif; ?>

</section>


        <!-- QUICK ACTIONS -->
        <section class="quick-actions">

            <h2>Sales Activities</h2>

            <div class="action-grid">

                <a href="available_products.php" class="action-card">

                    <i class="fa-solid fa-box-open"></i>

                    <h3>Available Products</h3>

                    <p>View products currently available for sale.</p>

                </a>

                <a href="record_sale.php" class="action-card">

                    <i class="fa-solid fa-cart-plus"></i>

                    <h3>Record Sales</h3>

                    <p>Record products sold to customers.</p>

                </a>

                <a href="stock_levels.php" class="action-card">

                    <i class="fa-solid fa-chart-column"></i>

                    <h3>Check Stock Levels</h3>

                    <p>See the remaining quantity of products.</p>

                </a>

                <a href="low_stock.php" class="action-card">

                    <i class="fa-solid fa-bell"></i>

                    <h3>Stock Alerts</h3>

                    <p>Check products that are running low.</p>

                </a>

            </div>

        </section>


        <footer class="dashboard-footer">

            &copy; <?php echo date("Y"); ?> Stock Smart.

        </footer>

    </main>

</div>


<!-- DAILY SALES CHART SCRIPT -->
<?php if (!empty($daily_sales)): ?>

<script>

    const chartLabels = <?php
        echo json_encode(
            $chart_labels,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    ?>;

    const chartValues = <?php echo json_encode($chart_values); ?>;

    const ctx = document.getElementById("dailySalesChart");

    new Chart(ctx, {

        type: "bar",

        data: {

            labels: chartLabels,

            datasets: [{

                label: "Quantity Sold Today",

                data: chartValues,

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

                    ticks: {
                        precision: 0
                    },

                    title: {
                        display: true,
                        text: "Quantity Sold"
                    }

                },

                x: {

                    title: {
                        display: true,
                        text: "Products"
                    }

                }

            }

        }

    });

</script>

<?php endif; ?>


<!-- MONTHLY SALES CHART SCRIPT -->
<script>

    const monthlyLabels = <?php
        echo json_encode(
            $monthly_labels,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    ?>;

    const monthlyValues = <?php
        echo json_encode($monthly_values);
    ?>;

    const monthlyCtx = document.getElementById("monthlySalesChart");

    new Chart(monthlyCtx, {

        type: "line",

        data: {

            labels: monthlyLabels,

            datasets: [{

                label: "Monthly Revenue (₦)",

                data: monthlyValues,

                borderColor: "#198754",

                backgroundColor: "rgba(25, 135, 84, 0.12)",

                borderWidth: 3,

                fill: true,

                tension: 0.35,

                pointRadius: 5,

                pointHoverRadius: 7,

                pointBackgroundColor: "#198754"

            }]

        },

        options: {

            responsive: true,

            maintainAspectRatio: false,

            plugins: {

                legend: {
                    display: true
                },

                tooltip: {

                    callbacks: {

                        label: function(context) {

                            return "Revenue: ₦" +
                                Number(context.raw).toLocaleString(
                                    "en-NG",
                                    {
                                        minimumFractionDigits: 2,
                                        maximumFractionDigits: 2
                                    }
                                );

                        }

                    }

                }

            },

            scales: {

                y: {

                    beginAtZero: true,

                    title: {

                        display: true,

                        text: "Revenue (₦)"

                    },

                    ticks: {

                        callback: function(value) {

                            return "₦" +
                                Number(value).toLocaleString("en-NG");

                        }

                    }

                },

                x: {

                    title: {

                        display: true,

                        text: "Months"

                    }

                }

            }

        }

    });

</script>

</body>
</html>
