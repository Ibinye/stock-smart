
<?php
session_start();

require_once "config/db.php";

// Protect the customer dashboard
if (!isset($_SESSION["customer_id"])) {
    header("Location: customer_login.php");
    exit;
}

$customer_name = $_SESSION["customer_name"] ?? "Customer";
$customer_email = $_SESSION["customer_email"] ?? "";

// Get orders associated with this customer's account email
$stmt = $conn->prepare("
    SELECT *
    FROM orders
    WHERE customer_email = ?
    ORDER BY created_at DESC
");

$stmt->execute([$customer_email]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Account | Stock Smart</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            background: #f0f5f1;
            color: #333;
        }

        header {
            background: #198754;
            color: white;
            padding: 22px;
            text-align: center;
        }

        .container {
            max-width: 1000px;
            margin: 35px auto;
            padding: 15px;
        }

        .welcome, .order-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 25px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
        }

        .welcome {
            text-align: center;
        }

        .links {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 12px;
            margin-top: 20px;
        }

        .links a {
            background: #198754;
            color: white;
            padding: 12px 18px;
            border-radius: 6px;
            text-decoration: none;
        }

        .links a:hover {
            background: #146c43;
        }

        h2, h3 {
            color: #198754;
        }

        .order-card p {
            line-height: 1.7;
        }

        .status {
            display: inline-block;
            background: #e8f5ec;
            color: #198754;
            padding: 5px 10px;
            border-radius: 5px;
            font-weight: bold;
        }

        .empty {
            background: white;
            padding: 25px;
            text-align: center;
            border-radius: 10px;
        }

        .items {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        .items th, .items td {
            padding: 10px;
            border-bottom: 1px solid #ddd;
            text-align: left;
        }

        .items th {
            background: #e8f5ec;
        }

        @media(max-width: 600px) {
            .items {
                font-size: 13px;
            }

            .items th, .items td {
                padding: 7px;
            }
        }
    </style>
</head>

<body>

<header>
    <h1>Stock Smart</h1>
    <p>Customer Dashboard</p>
</header>

<div class="container">

    <div class="welcome">

        <h2>
            Welcome, <?php echo htmlspecialchars($customer_name); ?>!
        </h2>

        <p>Manage your shopping activities and view your orders.</p>

        <div class="links">
            <a href="shop.php">Browse Products</a>
            <a href="track_order.php">Track My Order</a>
            <a href="customer_logout.php">Sign Out</a>
        </div>

    </div>

    <h2>My Order History</h2>

    <?php if (count($orders) > 0): ?>

        <?php foreach ($orders as $order): ?>

            <div class="order-card">

                <h3>
                    Order: <?php echo htmlspecialchars($order["order_number"]); ?>
                </h3>

                <p>
                    <strong>Date:</strong>
                    <?php echo htmlspecialchars($order["created_at"]); ?>
                </p>

                <p>
                    <strong>Total Amount:</strong>
                    ₦<?php echo number_format((float)$order["total_amount"], 2); ?>
                </p>

                <p>
                    <strong>Payment Status:</strong>
                    <span class="status">
                        <?php echo htmlspecialchars(ucwords(str_replace("_", " ", $order["payment_status"]))); ?>
                    </span>
                </p>

                <p>
                    <strong>Order Status:</strong>
                    <span class="status">
                        <?php echo htmlspecialchars(ucwords(str_replace("_", " ", $order["order_status"]))); ?>
                    </span>
                </p>

                <p>
                    <strong>Payment Method:</strong>
                    <?php echo htmlspecialchars(ucwords(str_replace("_", " ", $order["payment_method"]))); ?>
                </p>

                <h4>Products Ordered</h4>

                <?php
                $item_stmt = $conn->prepare("
                    SELECT product_name, quantity, unit_price, subtotal
                    FROM order_items
                    WHERE order_id = ?
                ");

                $item_stmt->execute([$order["id"]]);
                $items = $item_stmt->fetchAll(PDO::FETCH_ASSOC);
                ?>

                <?php if (count($items) > 0): ?>

                    <table class="items">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Quantity</th>
                                <th>Unit Price</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($items as $item): ?>

                                <tr>
                                    <td>
                                        <?php echo htmlspecialchars($item["product_name"]); ?>
                                    </td>

                                    <td>
                                        <?php echo (int)$item["quantity"]; ?>
                                    </td>

                                    <td>
                                        ₦<?php echo number_format((float)$item["unit_price"], 2); ?>
                                    </td>

                                    <td>
                                        ₦<?php echo number_format((float)$item["subtotal"], 2); ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        </tbody>
                    </table>

                <?php else: ?>

                    <p>No product details found for this order.</p>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="empty">
            <h3>No Orders Yet</h3>
            <p>You have not placed any orders using this account email.</p>
            <a href="shop.php">Start Shopping</a>
        </div>

    <?php endif; ?>

</div>

</body>
</html>
