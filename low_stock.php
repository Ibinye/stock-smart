
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// Fetch products that have some stock but are at or below their alert level
$stmt = $conn->query("
    SELECT * FROM products
    WHERE quantity > 0
    AND quantity <= low_stock_level
    ORDER BY quantity ASC
");
$low_stock_products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch completely out-of-stock products
$stmt = $conn->query("
    SELECT * FROM products
    WHERE quantity = 0
    ORDER BY product_name ASC
");
$out_of_stock_products = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total_low_stock = count($low_stock_products);
$total_out_of_stock = count($out_of_stock_products);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Low Stock Alerts | Stock Smart</title>
    <link rel="stylesheet" href="css/dashboard.css">

    <style>
        .alert-container {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }

        .alert-container h2 {
            color: #176b3a;
            margin-bottom: 20px;
        }

        .alert-summary {
            display: flex;
            gap: 20px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .summary-card {
            background: #fff3cd;
            padding: 20px;
            border-radius: 10px;
            flex: 1;
            min-width: 180px;
        }

        .summary-card.out {
            background: #f8d7da;
        }

        .summary-card h3 {
            margin-bottom: 8px;
        }

        .summary-card strong {
            font-size: 28px;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 550px;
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
            border-radius: 7px;
            color: #176b3a;
        }
    </style>
</head>

<body>

<div class="dashboard-container">
    <main class="main-content">

        <div class="topbar">
            <h1>Stock Alerts</h1>
            <span>Welcome, <?php echo htmlspecialchars($_SESSION["full_name"]); ?></span>
        </div>

        <div class="alert-summary">

            <div class="summary-card">
                <h3>Low Stock Products</h3>
                <strong><?php echo $total_low_stock; ?></strong>
            </div>

            <div class="summary-card out">
                <h3>Out of Stock Products</h3>
                <strong><?php echo $total_out_of_stock; ?></strong>
            </div>

        </div>

        <div class="alert-container">

            <h2>Products Running Low</h2>

            <?php if ($total_low_stock > 0): ?>

                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Category</th>
                                <th>Available Quantity</th>
                                <th>Alert Level</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($low_stock_products as $product): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($product["product_name"]); ?></td>
                                    <td><?php echo htmlspecialchars($product["category"]); ?></td>
                                    <td><?php echo (int)$product["quantity"]; ?></td>
                                    <td><?php echo (int)$product["low_stock_level"]; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php else: ?>
                <p class="empty-message">No low-stock products at the moment.</p>
            <?php endif; ?>

        </div>

        <div class="alert-container">

            <h2>Out of Stock Products</h2>

            <?php if ($total_out_of_stock > 0): ?>

                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Category</th>
                                <th>Available Quantity</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($out_of_stock_products as $product): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($product["product_name"]); ?></td>
                                    <td><?php echo htmlspecialchars($product["category"]); ?></td>
                                    <td>0</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

            <?php else: ?>
                <p class="empty-message">No products are completely out of stock.</p>
            <?php endif; ?>

        </div>
   <div style="display:flex; justify-content:flex-end; padding:20px 25px;">
    <a href="<?php
        if ($_SESSION["role"] === "administrator") {
            echo "admin_dashboard.php";
        } elseif ($_SESSION["role"] === "manager") {
            echo "manager_dashboard.php";
        } elseif ($_SESSION["role"] === "sales_representative") {
            echo "sales_dashboard.php";
        }
    ?>"
       style="display:inline-block;
              background:#198754;
              color:white;
              padding:8px 14px;
              border-radius:6px;
              text-decoration:none;
              font-size:13px;
              font-weight:600;">
        ← Back to Dashboard
    </a>
</div>
    </main>
</div>

</body>
</html>
