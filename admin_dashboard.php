
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";

// Protect the administrator dashboard
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "administrator"
) {
    header("Location: login.php");
    exit;
}

// 1. Total number of products
$total_products = (int)$conn->query("
    SELECT COUNT(*) FROM products
")->fetchColumn();

// 2. Total quantity of stock
$total_stock = (int)$conn->query("
    SELECT COALESCE(SUM(quantity), 0) FROM products
")->fetchColumn();

// 3. Low-stock products
$low_stock = (int)$conn->query("
    SELECT COUNT(*) FROM products
    WHERE quantity > 0 AND quantity <= low_stock_level
")->fetchColumn();

// 4. Out-of-stock products
$out_of_stock = (int)$conn->query("
    SELECT COUNT(*) FROM products
    WHERE quantity = 0
")->fetchColumn();

// 5. Products with healthy stock
$in_stock = (int)$conn->query("
    SELECT COUNT(*) FROM products
    WHERE quantity > low_stock_level
")->fetchColumn();

// 6. Product categories
$category_query = $conn->query("
    SELECT category, COUNT(*) AS product_count
    FROM products
    GROUP BY category
    ORDER BY product_count DESC
");

$categories = $category_query->fetchAll(PDO::FETCH_ASSOC);

$category_labels = [];
$category_values = [];

foreach ($categories as $category) {
    $category_labels[] = $category["category"];
    $category_values[] = (int)$category["product_count"];
}

// 7. Recently added products
$recent_query = $conn->query("
    SELECT product_name, category, quantity, price, created_at
    FROM products
    ORDER BY created_at DESC, id DESC
    LIMIT 5
");

$recent_products = $recent_query->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Administrator Dashboard | Stock Smart</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <link rel="stylesheet" href="css/dashboard.css">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>

        .welcome-banner {
            background: linear-gradient(135deg, #176b3a, #28a745);
            color: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
        }

        .welcome-banner h2 {
            margin-bottom: 10px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            border-left: 5px solid #198754;
        }

        .stat-card h3 {
            font-size: 14px;
            color: #777;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            font-size: 28px;
            color: #176b3a;
        }

        .stat-card.warning {
            border-left-color: #ffc107;
        }

        .stat-card.danger {
            border-left-color: #dc3545;
        }

        .charts-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 25px;
        }

        .chart-card,
        .recent-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            min-width: 0;
        }

        .chart-card h3,
        .recent-card h3 {
            color: #176b3a;
            margin-bottom: 20px;
        }

        .chart-area {
            position: relative;
            height: 300px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        .recent-card table {
            width: 100%;
            border-collapse: collapse;
            min-width: 500px;
        }

        .recent-card th,
        .recent-card td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .recent-card th {
            background: #f0f8f2;
            color: #176b3a;
        }

        .quick-links {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 25px;
        }

        .quick-links a {
            background: #198754;
            color: white;
            text-decoration: none;
            padding: 11px 17px;
            border-radius: 7px;
        }

        .quick-links a:hover {
            background: #146c43;
        }

        @media(max-width: 1000px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .charts-grid {
                grid-template-columns: 1fr;
            }
        }

        @media(max-width: 550px) {
            .stats-grid {
                grid-template-columns: 1fr;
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

        <p class="menu-heading">ADMINISTRATOR MENU</p>

        <nav>

            <a href="admin_dashboard.php">
                <i class="fa-solid fa-gauge"></i>
                <span>Dashboard</span>
            </a>

            <a href="manage_users.php">
                <i class="fa-solid fa-users"></i>
                <span>Manage Users</span>
            </a>

            <a href="add_product.php">
                <i class="fa-solid fa-plus"></i>
                <span>Add Product</span>
            </a>

            <a href="manage_products.php">
                <i class="fa-solid fa-box"></i>
                <span>Manage Products</span>
            </a>

            <a href="manage_suppliers.php">
                <i class="fa-solid fa-truck-field"></i>
                <span>Supplier Management</span>
            </a>

            <a href="manage_discount.php">
            <i class="fa-solid fa-percent"></i>
            <span>Discount Settings</span>
             </a>

            <a href="stock_levels.php">
                <i class="fa-solid fa-boxes-stacked"></i>
                <span>Stock Levels</span>
            </a>

            <a href="low_stock.php">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <span>Low Stock Alerts</span>
            </a>

            <a href="activity_logs.php">
                <i class="fa-solid fa-clock-rotate-left"></i>
                <span>System Activity Logs</span>
            </a>

            <a href="change_password.php">
                <i class="fa-solid fa-lock"></i>
                <span>Change Password</span>
            </a>

            <a href="logout.php">
                <i class="fa-solid fa-right-from-bracket"></i>
                <span>Logout</span>
            </a>

        </nav>

    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <div class="topbar">

            <h1>Administrator Dashboard</h1>

            <span>
                Welcome,
                <?php echo htmlspecialchars($_SESSION["full_name"]); ?>
            </span>

        </div>

        <section class="welcome-banner">

            <h2>Welcome to Stock Smart!</h2>

            <p>
                Monitor your inventory, manage products and oversee
                stock activities from one place.
            </p>

        </section>

        <!-- STATISTICS -->
        <section class="stats-grid">

            <div class="stat-card">
                <h3>Total Products</h3>
                <h2><?php echo number_format($total_products); ?></h2>
            </div>

            <div class="stat-card">
                <h3>Total Stock Quantity</h3>
                <h2><?php echo number_format($total_stock); ?></h2>
            </div>

            <div class="stat-card warning">
                <h3>Low Stock Products</h3>
                <h2><?php echo number_format($low_stock); ?></h2>
            </div>

            <div class="stat-card danger">
                <h3>Out of Stock Products</h3>
                <h2><?php echo number_format($out_of_stock); ?></h2>
            </div>

        </section>

        <!-- CHARTS -->
        <section class="charts-grid">

            <div class="chart-card">

                <h3>Inventory Distribution</h3>

                <div class="chart-area">
                    <canvas id="inventoryChart"></canvas>
                </div>

            </div>

            <div class="chart-card">

                <h3>Products by Category</h3>

                <div class="chart-area">
                    <canvas id="categoryChart"></canvas>
                </div>

            </div>

        </section>

        <!-- RECENT PRODUCTS -->
        <section class="recent-card">

            <h3>Recently Added Products</h3>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Quantity</th>
                            <th>Price</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($recent_products) > 0): ?>

                        <?php foreach ($recent_products as $product): ?>

                            <tr>

                                <td>
                                    <?php echo htmlspecialchars($product["product_name"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($product["category"]); ?>
                                </td>

                                <td>
                                    <?php echo (int)$product["quantity"]; ?>
                                </td>

                                <td>
                                    ₦<?php echo number_format((float)$product["price"], 2); ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="4">No products have been added yet.</td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <!-- QUICK LINKS -->
        <br>

        <h3>Administrator Activities</h3>

        <div class="quick-links">

            <a href="manage_users.php">Manage Users</a>
            <a href="add_product.php">Add Product</a>
            <a href="manage_products.php">Manage Products</a>
            <a href="manage_suppliers.php">
                <i class="fa-solid fa-truck-field"></i>
                Supplier Management
            </a>
            <a href="manage_discount.php">
            <i class="fa-solid fa-percent"></i>
            Discount Settings
            </a>
            <a href="stock_levels.php">View Stock Levels</a>
            <a href="low_stock.php">View Stock Alerts</a>
            <a href="activity_logs.php">System Activity Logs</a>

        </div>

    </main>

</div>

<!-- CHART JAVASCRIPT -->
<script>

// Inventory Distribution Doughnut Chart
const inventoryChart = document.getElementById("inventoryChart");

new Chart(inventoryChart, {

    type: "doughnut",

    data: {

        labels: [
            "In Stock",
            "Low Stock",
            "Out of Stock"
        ],

        datasets: [{

            data: [
                <?php echo $in_stock; ?>,
                <?php echo $low_stock; ?>,
                <?php echo $out_of_stock; ?>
            ],

            backgroundColor: [
                "#198754",
                "#ffc107",
                "#dc3545"
            ],

            borderWidth: 2

        }]

    },

    options: {

        responsive: true,
        maintainAspectRatio: false,

        plugins: {

            legend: {
                position: "bottom"
            }

        }

    }

});


// Products by Category Bar Chart
const categoryChart = document.getElementById("categoryChart");

new Chart(categoryChart, {

    type: "bar",

    data: {

        labels: <?php echo json_encode(
            $category_labels,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        ); ?>,

        datasets: [{

            label: "Number of Products",

            data: <?php echo json_encode($category_values); ?>,

            backgroundColor: "#198754",
            borderRadius: 6

        }]

    },

    options: {

        responsive: true,
        maintainAspectRatio: false,

        scales: {

            y: {

                beginAtZero: true,

                ticks: {
                    precision: 0
                }

            }

        },

        plugins: {

            legend: {
                display: false
            }

        }

    }

});

</script>

</body>
</html>
