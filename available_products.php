
<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare("
        SELECT * FROM products
        WHERE quantity > 0
        AND (product_name LIKE ? OR category LIKE ?)
        ORDER BY product_name ASC
    ");

    $term = "%" . $search . "%";
    $stmt->execute([$term, $term]);

} else {
    $stmt = $conn->query("
        SELECT * FROM products
        WHERE quantity > 0
        ORDER BY product_name ASC
    ");
}

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Available Products | Stock Smart</title>

    <link rel="stylesheet" href="css/dashboard.css">

    <style>
        .main-content {
            padding-bottom: 20px;
        }

        .products-card {
            background: white;
            padding: 25px;
            margin: 10px 25px 0;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }

        .products-card h2 {
            color: #176b3a;
            margin-bottom: 10px;
        }

        .products-card p {
            color: #666;
            margin-bottom: 20px;
        }

        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .search-form input {
            flex: 1;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
        }

        .search-form button {
            background: #198754;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 7px;
            cursor: pointer;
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
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        th {
            background: #f0f8f2;
            color: #176b3a;
        }

        .available-badge {
            background: #d1e7dd;
            color: #0f5132;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
        }

        .empty-message {
            padding: 15px;
            text-align: center;
            color: #777;
        }

        .back-button-container {
            padding: 15px 25px;
            text-align: right;
        }

        .back-button {
            display: inline-block;
            background: #198754;
            color: white;
            padding: 8px 14px;
            border-radius: 5px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
        }

        .back-button:hover {
            background: #146c43;
        }
    </style>
</head>

<body>

<div class="dashboard-container">

    <main class="main-content">

        <!-- PAGE HEADER -->
        <div class="topbar">
            <h1>Available Products</h1>

            <span>
                Welcome,
                <?php echo htmlspecialchars($_SESSION["full_name"]); ?>
            </span>
        </div>

        <!-- PRODUCTS CONTAINER -->
        <div class="products-card">

            <h2>Products Available for Sale</h2>

            <p>View products currently available in the store inventory.</p>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search product or category..."
                    value="<?php echo htmlspecialchars($search); ?>"
                >

                <button type="submit">Search</button>

            </form>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>Product Name</th>
                            <th>Category</th>
                            <th>Available Quantity</th>
                            <th>Price</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($products) > 0): ?>

                        <?php foreach ($products as $product): ?>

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

                                <td>
                                    <span class="available-badge">
                                        Available
                                    </span>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="empty-message">
                                No available products found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- BACK TO DASHBOARD -->
        <div class="back-button-container">

            <a href="sales_dashboard.php" class="back-button">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Dashboard
            </a>

        </div>

    </main>

</div>

</body>
</html>
