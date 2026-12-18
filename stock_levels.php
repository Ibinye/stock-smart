
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$stmt = $conn->query("
    SELECT id, product_name, category, quantity, price, low_stock_level
    FROM products
    ORDER BY product_name ASC
");

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_products = count($products);
$total_quantity = 0;
$low_stock_count = 0;
$out_of_stock_count = 0;

foreach ($products as $product) {
    $quantity = (int)$product["quantity"];

    $total_quantity += $quantity;

    if ($quantity === 0) {
        $out_of_stock_count++;
    } elseif ($quantity <= (int)$product["low_stock_level"]) {
        $low_stock_count++;
    }
}

$role = $_SESSION["role"];

$dashboard = "sales_dashboard.php";

if ($role === "administrator") {
    $dashboard = "admin_dashboard.php";
} elseif ($role === "manager") {
    $dashboard = "manager_dashboard.php";
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Stock Levels | Stock Smart</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <link rel="stylesheet" href="css/dashboard.css">

    <style>
        .stock-content {
            padding: 25px;
        }

        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .summary-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .summary-card h3 {
            color: #666;
            font-size: 14px;
            margin-bottom: 12px;
        }

        .summary-card p {
            font-size: 27px;
            font-weight: bold;
            color: #176b3a;
        }

        .stock-table-container {
            background: white;
            padding: 22px;
            border-radius: 12px;
            overflow-x: auto;
        }

        .stock-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        .stock-table th,
        .stock-table td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .stock-table th {
            background: #f1f8f3;
            color: #176b3a;
        }

        .status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            display: inline-block;
        }

        .available {
            background: #d1e7dd;
            color: #0f5132;
        }

        .low {
            background: #fff3cd;
            color: #856404;
        }

        .out {
            background: #f8d7da;
            color: #842029;
        }

        .empty-message {
            text-align: center;
            padding: 25px;
            color: #777;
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

        <nav>
            <a href="<?php echo $dashboard; ?>">
                <i class="fa-solid fa-house"></i>
                Dashboard
            </a>

            <a href="stock_levels.php" class="active">
                <i class="fa-solid fa-boxes-stacked"></i>
                Stock Levels
            </a>

            <a href="low_stock.php">
                <i class="fa-solid fa-triangle-exclamation"></i>
                Low Stock Alerts
            </a>

            <?php if ($role !== "sales_representative"): ?>

                <a href="add_product.php">
                    <i class="fa-solid fa-plus"></i>
                    Add Product
                </a>

                <a href="manage_products.php">
                    <i class="fa-solid fa-box"></i>
                    Manage Products
                </a>

            <?php else: ?>

                <a href="available_products.php">
                    <i class="fa-solid fa-store"></i>
                    Available Products
                </a>

            <?php endif; ?>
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
            <h2>Stock Levels</h2>

            <p>
                Welcome,
                <?php echo htmlspecialchars($_SESSION["full_name"]); ?>
            </p>
        </header>

        <section class="stock-content">

            <div class="summary-cards">

                <div class="summary-card">
                    <h3>Total Products</h3>
                    <p><?php echo $total_products; ?></p>
                </div>

                <div class="summary-card">
                    <h3>Total Stock Quantity</h3>
                    <p><?php echo $total_quantity; ?></p>
                </div>

                <div class="summary-card">
                    <h3>Low Stock Products</h3>
                    <p><?php echo $low_stock_count; ?></p>
                </div>

                <div class="summary-card">
                    <h3>Out of Stock</h3>
                    <p><?php echo $out_of_stock_count; ?></p>
                </div>

            </div>

            <div class="stock-table-container">

                <h2>Product Stock Overview</h2>

                <table class="stock-table">

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Quantity</th>
                            <th>Price</th>
                            <th>Stock Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($products)): ?>

                        <?php foreach ($products as $product): ?>

                            <?php
                            $quantity = (int)$product["quantity"];
                            $limit = (int)$product["low_stock_level"];

                            if ($quantity === 0) {
                                $status = "Out of Stock";
                                $class = "out";
                            } elseif ($quantity <= $limit) {
                                $status = "Low Stock";
                                $class = "low";
                            } else {
                                $status = "Available";
                                $class = "available";
                            }
                            ?>

                            <tr>
                                <td><?php echo (int)$product["id"]; ?></td>

                                <td>
                                    <?php echo htmlspecialchars($product["product_name"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($product["category"]); ?>
                                </td>

                                <td><?php echo $quantity; ?></td>

                                <td>
                                    ₦<?php echo number_format((float)$product["price"], 2); ?>
                                </td>

                                <td>
                                    <span class="status <?php echo $class; ?>">
                                        <?php echo $status; ?>
                                    </span>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="empty-message">
                                No products have been added yet.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>
    </main>

</div>

</body>
</html>
