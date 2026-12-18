
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

// Protect the manager dashboard
if (!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "manager") {
    header("Location: login.php");
    exit;
}

$full_name = $_SESSION["full_name"];

// Today's date boundaries
$today_start = date("Y-m-d 00:00:00");
$tomorrow_start = date("Y-m-d 00:00:00", strtotime("+1 day"));

// 1. Get overall business statistics
$stmt = $conn->query("
    SELECT
        COALESCE(SUM(total_amount), 0) AS total_revenue,
        COALESCE(SUM(quantity_sold), 0) AS total_units,
        COUNT(DISTINCT COALESCE(
            NULLIF(receipt_number, ''),
            CONCAT('sale-', id)
        )) AS total_transactions
    FROM sales
");
$overall = $stmt->fetch(PDO::FETCH_ASSOC);

// 2. Get today's sales statistics
$stmt = $conn->prepare("
    SELECT
        COALESCE(SUM(total_amount), 0) AS today_revenue,
        COALESCE(SUM(quantity_sold), 0) AS today_units,
        COUNT(DISTINCT COALESCE(
            NULLIF(receipt_number, ''),
            CONCAT('sale-', id)
        )) AS today_transactions
    FROM sales
    WHERE sale_date >= :today_start
    AND sale_date < :tomorrow_start
");
$stmt->execute([
    ":today_start" => $today_start,
    ":tomorrow_start" => $tomorrow_start
]);
$today = $stmt->fetch(PDO::FETCH_ASSOC);

// 3. Get product statistics
$total_products = (int) $conn->query("
    SELECT COUNT(*) FROM products
")->fetchColumn();

$low_stock_count = (int) $conn->query("
    SELECT COUNT(*)
    FROM products
    WHERE quantity <= low_stock_level
")->fetchColumn();

// 4. Count sales representatives
$total_reps = (int) $conn->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'sales_representative'
")->fetchColumn();

// 5. Compare this month with last month
$current_month_start = date("Y-m-01 00:00:00");

$next_month_start = date(
    "Y-m-01 00:00:00",
    strtotime("first day of next month")
);

$previous_month_start = date(
    "Y-m-01 00:00:00",
    strtotime("first day of last month")
);

$stmt = $conn->prepare("
    SELECT
        COALESCE(SUM(
            CASE
                WHEN sale_date >= :current_start
                AND sale_date < :next_start
                THEN total_amount ELSE 0
            END
        ), 0) AS current_revenue,

        COALESCE(SUM(
            CASE
                WHEN sale_date >= :previous_start
                AND sale_date < :previous_current_start
                THEN total_amount ELSE 0
            END
        ), 0) AS previous_revenue

    FROM sales
");

$stmt->execute([
    ":current_start" => $current_month_start,
    ":next_start" => $next_month_start,
    ":previous_start" => $previous_month_start,
    ":previous_current_start" => $current_month_start
]);

$growth = $stmt->fetch(PDO::FETCH_ASSOC);

$current_revenue = (float) $growth["current_revenue"];
$previous_revenue = (float) $growth["previous_revenue"];

if ($previous_revenue > 0) {
    $growth_percentage = (
        ($current_revenue - $previous_revenue) /
        $previous_revenue
    ) * 100;
} else {
    $growth_percentage = null;
}

// 6. Get monthly revenue for the last six months
$start_date = new DateTime("first day of this month");
$start_date->modify("-5 months");

$stmt = $conn->prepare("
    SELECT
        DATE_FORMAT(sale_date, '%Y-%m') AS sales_month,
        SUM(total_amount) AS monthly_revenue
    FROM sales
    WHERE sale_date >= :start_date
    AND sale_date < :end_date
    GROUP BY DATE_FORMAT(sale_date, '%Y-%m')
    ORDER BY sales_month ASC
");

$stmt->execute([
    ":start_date" => $start_date->format("Y-m-d"),
    ":end_date" => $next_month_start
]);

$monthly_results = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$month_labels = [];
$month_revenues = [];

$month_date = clone $start_date;

for ($i = 0; $i < 6; $i++) {
    $month_key = $month_date->format("Y-m");

    $month_labels[] = $month_date->format("M Y");
    $month_revenues[] = (float) (
        $monthly_results[$month_key] ?? 0
    );

    $month_date->modify("+1 month");
}

// 7. Get the five best-selling products
$stmt = $conn->query("
    SELECT
        products.product_name,
        SUM(sales.quantity_sold) AS units_sold
    FROM sales
    INNER JOIN products
        ON sales.product_id = products.id
    GROUP BY products.id, products.product_name
    ORDER BY units_sold DESC
    LIMIT 5
");

$top_products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$product_labels = [];
$product_quantities = [];

foreach ($top_products as $product) {
    $product_labels[] = $product["product_name"];
    $product_quantities[] = (int) $product["units_sold"];
}

// 8. Get sales representative performance
$stmt = $conn->query("
    SELECT
        users.full_name,
        COALESCE(SUM(sales.total_amount), 0) AS total_revenue,
        COALESCE(SUM(sales.quantity_sold), 0) AS units_sold
    FROM users
    LEFT JOIN sales
        ON users.id = sales.user_id
    WHERE users.role = 'sales_representative'
    GROUP BY users.id, users.full_name
    ORDER BY total_revenue DESC
");

$representatives = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 9. Customer order notifications
$manager_id = (int) $_SESSION["user_id"];

// Count all paid orders waiting for Manager assignment
$order_notification_stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM orders
    WHERE payment_status = 'paid'
      AND order_status = 'awaiting_assignment'
      AND assigned_to IS NULL
");

$order_notification_stmt->execute();

$new_orders_count = (int)$order_notification_stmt->fetchColumn();

// Count customer cancellation requests awaiting Manager review
$cancellation_notification_stmt = $conn->query("
    SELECT COUNT(*)
    FROM orders
    WHERE cancellation_status = 'requested'
");

$cancellation_requests_count = (int)
    $cancellation_notification_stmt->fetchColumn();

// Count new customer feedback
$new_feedback_count = (int) $conn->query("
    SELECT COUNT(*)
    FROM feedback
    WHERE status = 'new'
")->fetchColumn();

// Count assigned customer orders
$assigned_orders_count = (int) $conn->query("
    SELECT COUNT(*)
    FROM orders
    WHERE assigned_to IS NOT NULL
    AND order_status IN ('pending', 'processing')
")->fetchColumn();

// Count completed customer orders
$completed_orders_count = (int) $conn->query("
    SELECT COUNT(*)
    FROM orders
    WHERE order_status = 'completed'
")->fetchColumn();

// Get the five most recently completed orders
$completed_stmt = $conn->query("
    SELECT
        orders.order_number,
        orders.customer_name,
        orders.total_amount,
        orders.created_at,
        users.full_name AS sales_rep_name
    FROM orders
    LEFT JOIN users
        ON orders.assigned_to = users.id
    WHERE orders.order_status = 'completed'
    ORDER BY orders.created_at DESC
    LIMIT 5
");

$completed_orders = $completed_stmt->fetchAll(PDO::FETCH_ASSOC);

// 10. Get the five most recent customer orders
$order_stmt = $conn->query("
    SELECT
        orders.order_number,
        orders.customer_name,
        orders.total_amount,
        orders.order_status,
        orders.created_at,
        orders.assigned_to,
        users.full_name AS sales_rep_name
    FROM orders
    LEFT JOIN users ON orders.assigned_to = users.id
    ORDER BY orders.created_at DESC
    LIMIT 5
");

$recent_orders = $order_stmt->fetchAll(PDO::FETCH_ASSOC);

// 11. Count unread stock movements
$movement_notification_stmt = $conn->prepare("
    SELECT COUNT(*)
    FROM stock_movements sm
    LEFT JOIN stock_movement_reads smr
        ON smr.manager_id = ?
    WHERE smr.last_viewed_at IS NULL
       OR sm.created_at > smr.last_viewed_at
");

$movement_notification_stmt->execute([$manager_id]);

$new_stock_movements_count = (int)
    $movement_notification_stmt->fetchColumn();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manager Dashboard | Stock Smart</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <link rel="stylesheet" href="css/dashboard.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        .analytics-section {
            margin-top: 30px;
        }

        .analytics-section h2 {
            color: #176b3a;
            margin-bottom: 18px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 20px;
            margin: 25px 0;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            border-left: 4px solid #198754;
        }

        .stat-card .stat-icon {
            color: #198754;
            font-size: 24px;
            margin-bottom: 12px;
        }

        .stat-card p {
            color: #777;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .stat-card h3 {
            color: #222;
            font-size: 25px;
            margin-bottom: 5px;
        }

        .stat-card small {
            color: #777;
        }

        .growth-positive {
            color: #198754 !important;
        }

        .growth-negative {
            color: #dc3545 !important;
        }

        .charts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 22px;
            margin-bottom: 30px;
        }

        .chart-card {
            background: white;
            padding: 24px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            min-width: 0;
        }

        .chart-card h3 {
            color: #176b3a;
            margin-bottom: 20px;
        }

        .chart-area {
            position: relative;
            height: 300px;
        }

        .table-card {
            background: white;
            padding: 24px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            margin-bottom: 30px;
            overflow-x: auto;
        }

        .table-card h3 {
            color: #176b3a;
            margin-bottom: 18px;
        }

        .analytics-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 450px;
        }

        .analytics-table th,
        .analytics-table td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .analytics-table th {
            background: #f1f8f3;
            color: #176b3a;
        }

        .empty-message {
            color: #777;
            padding: 15px 0;
        }

        @media (max-width: 600px) {
            .chart-area {
                height: 250px;
            }
        }
    </style>
</head>

<body>

<div class="dashboard-container">

    <aside class="sidebar">

        <div class="sidebar-brand">
            <i class="fa-solid fa-cube"></i>
            <h2>Stock <span>Smart</span></h2>
        </div>

        <p class="menu-heading">MANAGER MENU</p>

        <nav>

            <a href="manager_dashboard.php" class="active">
                <i class="fa-solid fa-house"></i>
                Dashboard
            </a>

            <a href="add_product.php">
                <i class="fa-solid fa-plus"></i>
                Add Product
            </a>

            <a href="manage_products.php">
                <i class="fa-solid fa-boxes-stacked"></i>
                Manage Products
            </a>

            <a href="manage_suppliers.php">
                <i class="fa-solid fa-truck-field"></i>
                <span>Supplier Management</span>
            </a>

            <a href="manage_purchases.php">
    <i class="fa-solid fa-cart-shopping"></i>
    <span>Record Supplier Purchase</span>
</a>

            <a href="stock_levels.php">
                <i class="fa-solid fa-chart-column"></i>
                Stock Levels
            </a>

            <a href="low_stock.php">
                <i class="fa-solid fa-triangle-exclamation"></i>
                Low Stock Alerts
            </a>

            <a href="update_stock.php">
                <i class="fa-solid fa-boxes-stacked"></i>
                <span>Update Stock</span>
            </a>

            <a href="stock_movements.php">
                <i class="fa-solid fa-clock-rotate-left"></i>
                <span>Stock Movement History</span>

                <?php if ($new_stock_movements_count > 0): ?>
                    <span style="
                        background: #198754;
                        color: white;
                        padding: 3px 8px;
                        border-radius: 20px;
                        font-size: 11px;
                        margin-left: auto;
                    ">
                        <?php echo $new_stock_movements_count; ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="sales_reports.php">
                <i class="fa-solid fa-chart-line"></i>
                <span>Sales Reports</span>
            </a>

            <a href="export_reports_dashboard.php">
                <i class="fa-solid fa-file-export"></i>
                <span>Export Reports</span>
            </a>

            
<a href="manage_orders.php">
    <i class="fa-solid fa-clipboard-list"></i>
    <span>Customer Orders</span>

    <?php if ($new_orders_count > 0): ?>
        <span style="
            background: #dc3545;
            color: white;
            padding: 3px 8px;
            border-radius: 20px;
            font-size: 11px;
            margin-left: auto;
        ">
            <?php echo $new_orders_count; ?>
        </span>
    <?php endif; ?>
</a>

<a href="manage_cancellations.php">
    <i class="fa-solid fa-ban"></i>
    <span>Cancellation Requests</span>

    <?php if ($cancellation_requests_count > 0): ?>
        <span style="
            background: #dc3545;
            color: white;
            padding: 3px 8px;
            border-radius: 20px;
            font-size: 11px;
            margin-left: auto;
        ">
            <?php echo $cancellation_requests_count; ?>
        </span>
    <?php endif; ?>
</a>

                <?php if ($new_orders_count > 0): ?>
                    <span style="
                        background: #dc3545;
                        color: white;
                        padding: 3px 8px;
                        border-radius: 20px;
                        font-size: 11px;
                        margin-left: auto;
                    ">
                        <?php echo $new_orders_count; ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="manager_feedback.php">
                <i class="fa-solid fa-comments"></i>
                <span>Customer Feedback</span>

                <?php if ($new_feedback_count > 0): ?>
                    <span style="
                        background: #dc3545;
                        color: white;
                        padding: 3px 8px;
                        border-radius: 20px;
                        font-size: 11px;
                        margin-left: auto;
                    ">
                        <?php echo $new_feedback_count; ?>
                    </span>
                <?php endif; ?>
            </a>

            <a href="manager_notifications.php">
                <i class="fa-solid fa-bell"></i>
                <span>Notification Centre</span>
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

    <main class="main-content">

        <header class="topbar">
            <div>
                <h1>Manager Dashboard</h1>
                <p>Monitor business performance and inventory activities.</p>
            </div>

            <div class="user-profile">
                <i class="fa-solid fa-circle-user"></i>
                <span><?php echo htmlspecialchars($full_name); ?></span>
            </div>
        </header>

        <section class="welcome-banner">
            <div>
                <h2>Welcome, <?php echo htmlspecialchars($full_name); ?>!</h2>
                <p>
                    Here is an overview of your business performance
                    and inventory activities.
                </p>
            </div>

            <i class="fa-solid fa-briefcase"></i>
        </section>

        <!-- BUSINESS STATISTICS -->
        <section class="analytics-section">

            <h2>Business Overview</h2>

            <div class="stats-grid">

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fa-solid fa-wallet"></i>
                    </div>
                    <p>Total Sales Revenue</p>
                    <h3>₦<?php echo number_format((float)$overall["total_revenue"], 2); ?></h3>
                    <small>Revenue from all recorded sales</small>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fa-solid fa-calendar-day"></i>
                    </div>
                    <p>Today's Revenue</p>
                    <h3>₦<?php echo number_format((float)$today["today_revenue"], 2); ?></h3>
                    <small>
                        <?php echo (int)$today["today_transactions"]; ?>
                        transactions today
                    </small>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fa-solid fa-box-open"></i>
                    </div>
                    <p>Total Products</p>
                    <h3><?php echo number_format($total_products); ?></h3>
                    <small>Products registered in inventory</small>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fa-solid fa-cart-shopping"></i>
                    </div>
                    <p>Total Units Sold</p>
                    <h3><?php echo number_format((int)$overall["total_units"]); ?></h3>
                    <small>
                        <?php echo number_format((int)$today["today_units"]); ?>
                        units sold today
                    </small>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </div>
                    <p>Low / Out of Stock</p>
                    <h3><?php echo number_format($low_stock_count); ?></h3>
                    <small>
                        <a href="low_stock.php">View stock alerts</a>
                    </small>
                </div>

                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fa-solid fa-users"></i>
                    </div>
                    <p>Sales Representatives</p>
                    <h3><?php echo number_format($total_reps); ?></h3>
                    <small>Registered sales representatives</small>
                </div>

            </div>
        </section>

        <!-- MONTHLY BUSINESS GROWTH -->
        <section class="analytics-section">

            <h2>Business Growth & Analytics</h2>

            <div class="charts-grid">

                <div class="chart-card">
                    <h3>
                        <i class="fa-solid fa-chart-line"></i>
                        Monthly Revenue Performance
                    </h3>

                    <div class="chart-area">
                        <canvas id="monthlyRevenueChart"></canvas>
                    </div>
                </div>

                <div class="chart-card">
                    <h3>
                        <i class="fa-solid fa-chart-bar"></i>
                        Top-Selling Products
                    </h3>

                    <div class="chart-area">
                        <canvas id="topProductsChart"></canvas>
                    </div>
                </div>

            </div>
        </section>

        <!-- MONTHLY GROWTH COMPARISON -->
        <section class="table-card">

            <h3>
                <i class="fa-solid fa-arrow-trend-up"></i>
                Monthly Revenue Comparison
            </h3>

            <p>
                This month:
                <strong>
                    ₦<?php echo number_format($current_revenue, 2); ?>
                </strong>
            </p>

            <p>
                Last month:
                <strong>
                    ₦<?php echo number_format($previous_revenue, 2); ?>
                </strong>
            </p>

            <p>
                Change from last month:

                <?php if ($growth_percentage === null): ?>

                    <strong>
                        Not enough previous-month sales data to calculate growth.
                    </strong>

                <?php else: ?>

                    <strong class="<?php echo $growth_percentage >= 0 ? 'growth-positive' : 'growth-negative'; ?>">
                        <?php echo $growth_percentage >= 0 ? '+' : ''; ?>
                        <?php echo number_format($growth_percentage, 1); ?>%
                        <?php echo $growth_percentage >= 0 ? 'increase' : 'decrease'; ?>
                    </strong>

                <?php endif; ?>
            </p>

            <small>
                This comparison uses recorded revenue for the current
                and previous calendar months.
            </small>

        </section>

        <!-- SALES REPRESENTATIVE PERFORMANCE -->
        <section class="table-card">

            <h3>
                <i class="fa-solid fa-users"></i>
                Sales Representative Performance
            </h3>

            <?php if (count($representatives) > 0): ?>

                <table class="analytics-table">

                    <thead>
                        <tr>
                            <th>Sales Representative</th>
                            <th>Units Sold</th>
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
                                    <?php echo number_format((int)$rep["units_sold"]); ?>
                                </td>

                                <td>
                                    ₦<?php echo number_format((float)$rep["total_revenue"], 2); ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php else: ?>

                <p class="empty-message">
                    No sales representatives have been registered yet.
                </p>

            <?php endif; ?>

        </section>

        <!-- QUICK ACTIONS -->
        <section class="quick-actions">

            <h2>Manager Activities</h2>

            <div class="action-grid">

                <a href="add_product.php" class="action-card">
                    <i class="fa-solid fa-plus"></i>
                    <h3>Add New Product</h3>
                    <p>Register new products in your inventory.</p>
                </a>

                <a href="manage_products.php" class="action-card">
                    <i class="fa-solid fa-boxes-stacked"></i>
                    <h3>Manage Products</h3>
                    <p>Update product information and quantities.</p>
                </a>

                <a href="manage_suppliers.php" class="action-card">
                    <i class="fa-solid fa-truck-field"></i>
                    <h3>Supplier Management</h3>
                    <p>Add, update, search and manage suppliers.</p>
                </a>
                
                <a href="stock_levels.php" class="action-card">
                    <i class="fa-solid fa-chart-column"></i>
                    <h3>Stock Levels</h3>
                    <p>Monitor the quantity of available products.</p>
                </a>

                <a href="low_stock.php" class="action-card">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <h3>Low Stock Alerts</h3>
                    <p>Identify products that require restocking.</p>
                </a>

                <a href="sales_reports.php" class="action-card">
                    <i class="fa-solid fa-chart-line"></i>
                    <h3>Sales Reports</h3>
                    <p>View detailed sales records and performance.</p>
                </a>

                <a href="stock_movements.php" class="action-card">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <h3>Stock Movement History</h3>
                    <p>View recorded stock additions and removals.</p>
                </a>

                <a href="manager_feedback.php" class="action-card">
                    <i class="fa-solid fa-comments"></i>
                    <h3>Customer Feedback</h3>
                    <p>Review feedback submitted by customers.</p>
                </a>

            </div>

        </section>

        <footer class="dashboard-footer">
            &copy; <?php echo date("Y"); ?> Stock Smart.
            All Rights Reserved.
        </footer>

    </main>

</div>

<script>
const monthLabels = <?php
    echo json_encode(
        $month_labels,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
?>;

const monthRevenues = <?php
    echo json_encode($month_revenues);
?>;

const productLabels = <?php
    echo json_encode(
        $product_labels,
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
?>;

const productQuantities = <?php
    echo json_encode($product_quantities);
?>;

// Monthly revenue chart
new Chart(document.getElementById("monthlyRevenueChart"), {
    type: "line",

    data: {
        labels: monthLabels,

        datasets: [{
            label: "Monthly Revenue (₦)",
            data: monthRevenues,
            borderColor: "#198754",
            backgroundColor: "rgba(25, 135, 84, 0.15)",
            fill: true,
            tension: 0.35,
            pointRadius: 5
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
                    callback: function(value) {
                        return "₦" + Number(value).toLocaleString();
                    }
                }
            }
        }
    }
});

// Top-selling products chart
new Chart(document.getElementById("topProductsChart"), {
    type: "bar",

    data: {
        labels: productLabels,

        datasets: [{
            label: "Units Sold",
            data: productQuantities,
            backgroundColor: "#198754",
            borderRadius: 6
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        indexAxis: "y",

        plugins: {
            legend: {
                display: false
            }
        },

        scales: {
            x: {
                beginAtZero: true
            }
        }
    }
});
</script>

</body>
</html>
