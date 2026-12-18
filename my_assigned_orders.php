
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only sales representatives can access this page
if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "sales_representative"
) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION["user_id"];
$full_name = $_SESSION["full_name"];

// Create CSRF token if it does not exist
if (!isset($_SESSION["order_csrf_token"])) {
    $_SESSION["order_csrf_token"] = bin2hex(random_bytes(32));
}

// Get active orders assigned to this sales representative
$stmt = $conn->prepare("
    SELECT *
    FROM orders
    WHERE assigned_to = :user_id
    AND order_status IN ('pending', 'processing')
    ORDER BY created_at DESC
");

$stmt->execute([":user_id" => $user_id]);
$assigned_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Assigned Orders | Stock Smart</title>

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <link rel="stylesheet" href="css/dashboard.css">

    <style>
        .orders-container {
            padding: 25px;
        }

        .order-card {
            background: #fff;
            padding: 22px;
            margin-bottom: 25px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.07);
        }

        .order-header {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 15px;
        }

        .order-details p {
            margin: 8px 0;
        }

        .order-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        .order-table th,
        .order-table td {
            padding: 12px;
            border-bottom: 1px solid #eee;
            text-align: left;
        }

        .order-table th {
            background: #f0f7f1;
        }

        .status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
        }

        .pending {
            background: #fff3cd;
            color: #856404;
        }

        .processing {
            background: #d1ecf1;
            color: #0c5460;
        }

        .order-actions {
            margin-top: 20px;
        }

        .action-btn {
            padding: 11px 18px;
            border: none;
            border-radius: 6px;
            background: #198754;
            color: white;
            cursor: pointer;
            font-weight: bold;
        }

        .action-btn:hover {
            background: #146c43;
        }

        .empty-orders {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 10px;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #198754;
            text-decoration: none;
            font-weight: bold;
        }
    </style>
</head>

<body>

<div class="orders-container">

    <a href="sales_dashboard.php" class="back-link">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Dashboard
    </a>

    <h1><i class="fa-solid fa-clipboard-list"></i> My Assigned Orders</h1>

    <p>View and manage customer orders assigned to you.</p>

    <?php if (empty($assigned_orders)): ?>

        <div class="empty-orders">
            <i class="fa-solid fa-box-open fa-2x"></i>
            <h3>No Active Assigned Orders</h3>
            <p>You currently have no pending or processing customer orders.</p>
        </div>

    <?php else: ?>

        <?php foreach ($assigned_orders as $order): ?>

            <?php
            $item_stmt = $conn->prepare("
                SELECT *
                FROM order_items
                WHERE order_id = :order_id
            ");

            $item_stmt->execute([
                ":order_id" => $order["id"]
            ]);

            $items = $item_stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>

            <div class="order-card">

                <div class="order-header">

                    <h3>
                        Order: <?= htmlspecialchars($order["order_number"]) ?>
                    </h3>

                    <span class="status <?= htmlspecialchars($order["order_status"]) ?>">
                        <?= ucfirst(htmlspecialchars($order["order_status"])) ?>
                    </span>

                </div>

                <div class="order-details">

                    <p><strong>Customer:</strong>
                        <?= htmlspecialchars($order["customer_name"]) ?>
                    </p>

                    <p><strong>Phone:</strong>
                        <?= htmlspecialchars($order["customer_phone"]) ?>
                    </p>

                    <p><strong>Order Date:</strong>
                        <?= htmlspecialchars($order["created_at"]) ?>
                    </p>

                    <p><strong>Delivery Method:</strong>
                        <?= ucfirst(htmlspecialchars($order["delivery_method"])) ?>
                    </p>

                    <?php if (!empty($order["delivery_address"])): ?>
                        <p><strong>Delivery Address:</strong>
                            <?= htmlspecialchars($order["delivery_address"]) ?>
                        </p>
                    <?php endif; ?>

                </div>

                <h4>Products Ordered</h4>

                <table class="order-table">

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
                                    <?= htmlspecialchars($item["product_name"]) ?>
                                </td>

                                <td>
                                    <?= (int) $item["quantity"] ?>
                                </td>

                                <td>
                                    ₦<?= number_format((float) $item["unit_price"], 2) ?>
                                </td>

                                <td>
                                    ₦<?= number_format((float) $item["subtotal"], 2) ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

                <h3>
                    Total: ₦<?= number_format((float) $order["total_amount"], 2) ?>
                </h3>

                <div class="order-actions">

                    <?php if ($order["order_status"] === "pending"): ?>

                        <form method="POST" action="process_order.php">

                            <input type="hidden" name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION["order_csrf_token"]) ?>">

                            <input type="hidden" name="order_id"
                            value="<?= (int) $order["id"] ?>">

                            <input type="hidden" name="action" value="start">

                            <button type="submit" class="action-btn">
                                <i class="fa-solid fa-play"></i>
                                Start Processing
                            </button>

                        </form>

                    <?php elseif ($order["order_status"] === "processing"): ?>

                        <form method="POST" action="process_order.php"
                        onsubmit="return confirm('Are you sure this order has been fulfilled and should be marked as completed?');">

                            <input type="hidden" name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION["order_csrf_token"]) ?>">

                            <input type="hidden" name="order_id"
                            value="<?= (int) $order["id"] ?>">

                            <input type="hidden" name="action" value="complete">

                            <button type="submit" class="action-btn">
                                <i class="fa-solid fa-check"></i>
                                Mark as Completed
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
