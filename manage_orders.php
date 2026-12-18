
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";
require_once "includes/activity_logger.php";

// Only managers and administrators can access this page
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["administrator", "manager"], true)
) {
    header("Location: login.php");
    exit;
}

$message = "";
$message_type = "";

// Record when the manager or administrator views orders
$manager_id = (int)$_SESSION["user_id"];

$read_stmt = $conn->prepare("
    INSERT INTO order_notification_reads (manager_id, last_viewed_at)
    VALUES (?, NOW())
    ON DUPLICATE KEY UPDATE last_viewed_at = NOW()
");
$read_stmt->execute([$manager_id]);

// Create CSRF token
if (empty($_SESSION["orders_token"])) {
    $_SESSION["orders_token"] = bin2hex(random_bytes(32));
}

// Handle order assignment
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["token"] ?? "";

    if (
        empty($token) ||
        !hash_equals($_SESSION["orders_token"], $token)
    ) {
        die("Invalid request. Please refresh the page.");
    }

    $order_id = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);
    $sales_rep_id = filter_input(
        INPUT_POST,
        "sales_rep_id",
        FILTER_VALIDATE_INT
    );

    if (!$order_id || !$sales_rep_id) {

        $message = "Please select a valid order and sales representative.";
        $message_type = "error";

    } else {

        // Check that the selected sales representative is active
        $check_rep = $conn->prepare("
            SELECT id, full_name
            FROM users
            WHERE id = ?
              AND role = 'sales_representative'
              AND account_status = 'active'
        ");

        $check_rep->execute([$sales_rep_id]);
        $rep = $check_rep->fetch(PDO::FETCH_ASSOC);

        if (!$rep) {

            $message = "Selected sales representative is invalid or inactive.";
            $message_type = "error";

        } else {

            try {

                // Only assign orders that have been paid and await assignment
                $update = $conn->prepare("
                    UPDATE orders
                    SET assigned_to = ?,
                        order_status = 'processing'
                    WHERE id = ?
                      AND payment_status = 'paid'
                      AND order_status = 'awaiting_assignment'
                      AND assigned_to IS NULL
                ");

                $update->execute([$sales_rep_id, $order_id]);

                if ($update->rowCount() === 1) {

                    // Get the order number
                    $order_number_stmt = $conn->prepare("
                        SELECT order_number
                        FROM orders
                        WHERE id = ?
                    ");

                    $order_number_stmt->execute([$order_id]);
                    $order_number = $order_number_stmt->fetchColumn();

                    // Record assignment in activity logs
                    logActivity(
                        $conn,
                        "Order Assigned",
                        "Order " . $order_number .
                        " was assigned to sales representative " .
                        $rep["full_name"] . "."
                    );

                    $message = "Order successfully assigned to " .
                               $rep["full_name"] . ".";

                    $message_type = "success";

                } else {

                    $message = "Assignment failed. This order may be unpaid, already assigned, or no longer awaiting assignment.";

                    $message_type = "error";
                }

            } catch (PDOException $e) {

                $message = "A database error occurred while assigning the order.";
                $message_type = "error";
            }
        }
    }
}

// Get active sales representatives
$rep_stmt = $conn->query("
    SELECT id, full_name
    FROM users
    WHERE role = 'sales_representative'
      AND account_status = 'active'
    ORDER BY full_name ASC
");

$sales_reps = $rep_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all customer orders and assigned staff names
$stmt = $conn->query("
    SELECT orders.*,
           users.full_name AS sales_rep_name
    FROM orders
    LEFT JOIN users ON orders.assigned_to = users.id
    ORDER BY orders.created_at DESC
");

$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Payment method labels
$payment_methods = [
    "bank_transfer" => "Bank Transfer (Simulation)",
    "cash_on_delivery" => "Cash on Delivery",
    "pay_on_pickup" => "Pay on Pickup"
];

// VAT category labels
function vatCategoryLabel($category) {
    $categories = [
        "standard" => "Standard Rated",
        "zero_rated" => "Zero Rated",
        "exempt" => "Exempt"
    ];

    return $categories[$category] ?? ucfirst(str_replace("_", " ", $category));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Orders | Stock Smart</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            background: #f4f8f5;
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 25px;
            color: #26352b;
        }

        .container {
            max-width: 1150px;
            margin: auto;
        }

        h1 {
            color: #176b3a;
        }

        .order-card {
            background: white;
            padding: 20px;
            margin-bottom: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.07);
        }

        .assignment {
            background: #f0f7f1;
            padding: 15px;
            margin-top: 15px;
            border-radius: 8px;
        }

        .payment-box {
            background: #f7faf7;
            padding: 16px;
            margin-top: 18px;
            border: 1px solid #dce9df;
            border-radius: 8px;
        }

        .payment-box p {
            margin: 10px 0;
            line-height: 1.5;
        }

        .payment-breakdown {
            background: #f5faf6;
            border: 1px solid #dce9df;
            padding: 18px;
            border-radius: 8px;
            max-width: 480px;
            margin: 18px 0 18px auto;
        }

        .payment-breakdown h3 {
            color: #176b3a;
            margin-top: 0;
            margin-bottom: 12px;
        }

        .breakdown-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 9px 0;
            border-bottom: 1px solid #e1e9e2;
        }

        .breakdown-row span:last-child {
            font-weight: bold;
            text-align: right;
        }

        .final-total {
            color: #176b3a;
            font-size: 19px;
            font-weight: bold;
            border-bottom: none;
            padding-top: 14px;
        }

        select, button {
            padding: 10px;
            margin-top: 8px;
            border-radius: 5px;
        }

        select {
            width: 100%;
            max-width: 350px;
            border: 1px solid #ccc;
        }

        button, .back-btn {
            background: #176b3a;
            color: white;
            border: none;
            cursor: pointer;
            padding: 10px 15px;
            border-radius: 5px;
            text-decoration: none;
        }

        button:hover, .back-btn:hover {
            background: #10532c;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            background: #e8f5e9;
            color: #176b3a;
            font-size: 13px;
            font-weight: bold;
        }

        .pending {
            background: #fff3cd;
            color: #856404;
        }

        .paid {
            background: #dff4e5;
            color: #176b3a;
        }

        .processing, .awaiting_assignment {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .completed {
            background: #dff4e5;
            color: #176b3a;
        }

        .cancelled {
            background: #f8d7da;
            color: #842029;
        }

        .message {
            padding: 12px;
            border-radius: 5px;
            margin: 15px 0;
        }

        .success-message {
            background: #e8f5e9;
            color: #176b3a;
        }

        .error-message {
            background: #f8d7da;
            color: #842029;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            min-width: 750px;
        }

        th, td {
            padding: 11px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        th {
            background: #edf6ef;
            color: #176b3a;
        }

        .empty {
            background: white;
            padding: 25px;
            border-radius: 10px;
        }

        .assignment p {
            line-height: 1.5;
        }

        @media(max-width: 650px) {

            body {
                padding: 12px;
            }

            .order-card {
                padding: 15px;
            }

            .payment-breakdown {
                max-width: 100%;
            }

            .breakdown-row {
                font-size: 14px;
            }
        }

    </style>

</head>

<body>

<div class="container">

    <h1>Manage Customer Orders</h1>

    <p>
        Review customer orders, monitor payments and assign sales representatives.
    </p>

    <br>

    <a href="manager_dashboard.php" class="back-btn">
        Back to Dashboard
    </a>

    <?php if ($message !== ""): ?>

        <div class="message <?= $message_type === "success" ? "success-message" : "error-message" ?>">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>

    <br><br>

    <?php if (count($orders) > 0): ?>

        <?php foreach ($orders as $order): ?>

            <?php

            // Get order items, including VAT and discount information
            $item_stmt = $conn->prepare("
                SELECT
                    product_name,
                    quantity,
                    unit_price,
                    subtotal,
                    vat_category,
                    discount_amount,
                    vat_amount
                FROM order_items
                WHERE order_id = ?
                ORDER BY id ASC
            ");

            $item_stmt->execute([$order["id"]]);

            $items = $item_stmt->fetchAll(PDO::FETCH_ASSOC);

            // Financial breakdown
            $subtotal_amount = (float)($order["subtotal_amount"] ?? 0);
            $discount_percent = (float)($order["discount_percent"] ?? 0);
            $discount_amount = (float)($order["discount_amount"] ?? 0);
            $vat_amount = (float)($order["vat_amount"] ?? 0);
            $total_amount = (float)($order["total_amount"] ?? 0);

            ?>

            <div class="order-card">

                <h3>
                    Order:
                    <?= htmlspecialchars($order["order_number"]) ?>
                </h3>

                <p>
                    <strong>Customer:</strong>
                    <?= htmlspecialchars($order["customer_name"]) ?>
                </p>

                <p>
                    <strong>Phone:</strong>
                    <?= htmlspecialchars($order["customer_phone"]) ?>
                </p>

                <p>
                    <strong>Order Date:</strong>
                    <?= htmlspecialchars($order["created_at"]) ?>
                </p>

                <p>
                    <strong>Order Status:</strong>

                    <span class="status <?= htmlspecialchars($order["order_status"]) ?>">
                        <?= htmlspecialchars(ucwords(str_replace("_", " ", $order["order_status"]))) ?>
                    </span>
                </p>

                <p>
                    <strong>Delivery Method:</strong>

                    <?= $order["delivery_method"] === "delivery"
                        ? "Home Delivery"
                        : "Store Pickup" ?>
                </p>

                <?php if ($order["delivery_method"] === "delivery"): ?>

                    <p>
                        <strong>Address:</strong>
                        <?= nl2br(htmlspecialchars($order["delivery_address"] ?? "")) ?>
                    </p>

                <?php endif; ?>

                <div class="payment-box">

                    <h3>Payment Information</h3>

                    <p>
                        <strong>Payment Method:</strong>

                        <?= htmlspecialchars(
                            $payment_methods[$order["payment_method"]]
                            ?? "Not specified"
                        ) ?>
                    </p>

                    <p>
                        <strong>Payment Status:</strong>

                        <span class="status <?= htmlspecialchars($order["payment_status"]) ?>">
                            <?= htmlspecialchars(ucfirst($order["payment_status"])) ?>
                        </span>
                    </p>

                    <?php if ($order["payment_status"] === "pending"): ?>

                        <p style="color:#856404;">
                            Payment has not yet been confirmed by the Cashier.
                        </p>

                    <?php elseif ($order["payment_status"] === "paid"): ?>

                        <p style="color:#176b3a;">
                            Payment has been confirmed by the Cashier.
                        </p>

                    <?php endif; ?>

                </div>

                

<h3>Products Ordered</h3>

<div class="table-wrapper">

    <table>
        <thead>
            <tr>
                <th>Product</th>
                <th>Quantity</th>
                <th>Unit Price</th>
                <th>VAT Category</th>
                <th>Subtotal</th>
                <th>Discount</th>
                <th>VAT</th>
            </tr>
        </thead>

        <tbody>

            <?php foreach ($items as $item): ?>

                <tr>
                    <td>
                        <?= htmlspecialchars($item["product_name"]) ?>
                    </td>

                    <td>
                        <?= (int)$item["quantity"] ?>
                    </td>

                    <td>
                        ₦<?= number_format((float)$item["unit_price"], 2) ?>
                    </td>

                    <td>
                        <?= htmlspecialchars(
                            vatCategoryLabel($item["vat_category"] ?? "standard")
                        ) ?>
                    </td>

                    <td>
                        ₦<?= number_format((float)$item["subtotal"], 2) ?>
                    </td>

                    <td>
                        ₦<?= number_format((float)($item["discount_amount"] ?? 0), 2) ?>
                    </td>

                    <td>
                        ₦<?= number_format((float)($item["vat_amount"] ?? 0), 2) ?>
                    </td>
                </tr>

            <?php endforeach; ?>

        </tbody>
    </table>

</div>

<!-- ORDER PAYMENT BREAKDOWN -->
<div class="payment-breakdown">

    <h3>Order Payment Breakdown</h3>

    <div class="breakdown-row">
        <span>Subtotal:</span>
        <span>₦<?= number_format($subtotal_amount, 2) ?></span>
    </div>

    <div class="breakdown-row">
        <span>
            Discount (<?= number_format($discount_percent, 2) ?>%):
        </span>
        <span>- ₦<?= number_format($discount_amount, 2) ?></span>
    </div>

    <div class="breakdown-row">
        <span>VAT:</span>
        <span>₦<?= number_format($vat_amount, 2) ?></span>
    </div>

    <div class="breakdown-row final-total">
        <span>Final Amount:</span>
        <span>₦<?= number_format($total_amount, 2) ?></span>
    </div>

</div>

                <!-- ORDER ASSIGNMENT -->
                <div class="assignment">

                    <h3>Order Assignment</h3>

                    <?php if ($order["sales_rep_name"]): ?>

                        <p>
                            Assigned to:
                            <strong>
                                <?= htmlspecialchars($order["sales_rep_name"]) ?>
                            </strong>
                        </p>

                    <?php else: ?>

                        <p>
                            <strong>This order has not been assigned.</strong>
                        </p>

                    <?php endif; ?>

                    <?php if (
                        $order["payment_status"] === "paid" &&
                        $order["order_status"] === "awaiting_assignment" &&
                        $order["assigned_to"] === null &&
                        count($sales_reps) > 0
                    ): ?>

                        <p style="color:#176b3a;">
                            Payment confirmed. This order is ready for assignment.
                        </p>

                        <form method="POST">

                            <input
                                type="hidden"
                                name="token"
                                value="<?= htmlspecialchars($_SESSION["orders_token"]) ?>"
                            >

                            <input
                                type="hidden"
                                name="order_id"
                                value="<?= (int)$order["id"] ?>"
                            >

                            <label>Select Sales Representative:</label>

                            <br>

                            <select name="sales_rep_id" required>

                                <option value="">
                                    Choose sales representative
                                </option>

                                <?php foreach ($sales_reps as $rep): ?>

                                    <option value="<?= (int)$rep["id"] ?>">
                                        <?= htmlspecialchars($rep["full_name"]) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                            <br>

                            <button type="submit">
                                Assign Order
                            </button>

                        </form>

                    <?php elseif ($order["payment_status"] !== "paid"): ?>

                        <p style="color:#856404;">
                            Assignment is unavailable because payment has not been confirmed.
                        </p>

                    <?php elseif ($order["assigned_to"] !== null): ?>

                        <p style="color:#176b3a;">
                            This order has already been assigned.
                        </p>

                    <?php elseif ($order["order_status"] !== "awaiting_assignment"): ?>

                        <p>
                            This order is not currently awaiting assignment.
                        </p>

                    <?php elseif (count($sales_reps) === 0): ?>

                        <p>
                            No active sales representatives are available.
                        </p>

                    <?php endif; ?>

                </div>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="empty">

            <h3>No customer orders yet.</h3>

            <p>
                Orders placed through the online shop will appear here.
            </p>

        </div>

    <?php endif; ?>

</div>

</body>
</html>
