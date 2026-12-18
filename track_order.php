
<?php
session_start();
require_once "config/db.php";

$order = null;
$order_items = [];
$error = "";
$success = "";

// Create CSRF token
if (empty($_SESSION["tracking_csrf"])) {
    $_SESSION["tracking_csrf"] = bin2hex(random_bytes(32));
}

// Payment methods
$payment_methods = [
    "bank_transfer" => "Bank Transfer (Simulation)",
    "cash_on_delivery" => "Cash on Delivery",
    "pay_on_pickup" => "Pay on Pickup"
];

// Get order using order number and phone
function findCustomerOrder($conn, $order_number, $phone) {

    $stmt = $conn->prepare("
        SELECT *
        FROM orders
        WHERE order_number = ?
        AND customer_phone = ?
        LIMIT 1
    ");

    $stmt->execute([$order_number, $phone]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Process tracking and cancellation
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $order_number = trim($_POST["order_number"] ?? "");
    $phone = trim($_POST["customer_phone"] ?? "");
    $action = $_POST["action"] ?? "track";

    if (
        !isset($_POST["csrf_token"]) ||
        !is_string($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["tracking_csrf"], $_POST["csrf_token"])
    ) {

        $error = "Invalid request. Please refresh the page and try again.";

    } elseif (
        $order_number === "" ||
        strlen($order_number) > 50 ||
        $phone === "" ||
        strlen($phone) > 30
    ) {

        $error = "Please enter a valid order number and phone number.";

    } else {

        $order = findCustomerOrder($conn, $order_number, $phone);

        if (!$order) {

            $error = "No order was found. Please check your order number and phone number.";

        } elseif ($action === "cancel") {

            $reason = trim($_POST["cancellation_reason"] ?? "");

            if ($reason === "") {

                $error = "Please provide a reason for requesting cancellation.";

            } elseif (strlen($reason) > 2000) {

                $error = "Your cancellation reason is too long.";

            } elseif ($order["cancellation_status"] !== "none") {

                $error = "A cancellation request has already been submitted or processed.";

            } else {

                try {

                    // Unpaid pending orders can be cancelled directly
                    if (
                        $order["payment_status"] === "pending" &&
                        $order["order_status"] === "pending" &&
                        $order["assigned_to"] === null
                    ) {

                        $stmt = $conn->prepare("
                            UPDATE orders
                            SET
                                order_status = 'cancelled',
                                cancellation_status = 'approved',
                                cancellation_reason = ?,
                                cancellation_requested_at = NOW(),
                                cancelled_at = NOW()
                            WHERE id = ?
                              AND order_status = 'pending'
                              AND payment_status = 'pending'
                              AND assigned_to IS NULL
                              AND cancellation_status = 'none'
                        ");

                        $stmt->execute([$reason, $order["id"]]);

                        if ($stmt->rowCount() === 1) {

                            $success = "Your unpaid order has been cancelled successfully.";

                        } else {

                            $error = "The order could not be cancelled. Please refresh and check its latest status.";

                        }

                    // Paid orders require Manager review
                    } elseif (
                        $order["payment_status"] === "paid" &&
                        in_array(
                            $order["order_status"],
                            ["awaiting_assignment", "processing"],
                            true
                        )
                    ) {

                        $stmt = $conn->prepare("
                            UPDATE orders
                            SET
                                cancellation_status = 'requested',
                                cancellation_reason = ?,
                                cancellation_requested_at = NOW()
                            WHERE id = ?
                              AND payment_status = 'paid'
                              AND order_status IN ('awaiting_assignment', 'processing')
                              AND cancellation_status = 'none'
                        ");

                        $stmt->execute([$reason, $order["id"]]);

                        if ($stmt->rowCount() === 1) {

                            $success = "Your cancellation request has been submitted. A Manager must review it before the order can be cancelled.";

                        } else {

                            $error = "Your request could not be submitted. Please refresh and check the latest order status.";

                        }

                    } else {

                        $error = "This order is not eligible for customer cancellation.";

                    }

                } catch (PDOException $e) {

                    $error = "Something went wrong while processing your request. Please try again.";

                }

                // Refresh order information
                $order = findCustomerOrder($conn, $order_number, $phone);
            }
        }
    }
}

// Load order items
if ($order) {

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

    $order_items = $item_stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Determine whether customer can request cancellation
$can_cancel = false;

if ($order && $order["cancellation_status"] === "none") {

    if (
        $order["payment_status"] === "pending" &&
        $order["order_status"] === "pending" &&
        $order["assigned_to"] === null
    ) {

        $can_cancel = true;

    } elseif (
        $order["payment_status"] === "paid" &&
        in_array(
            $order["order_status"],
            ["awaiting_assignment", "processing"],
            true
        )
    ) {

        $can_cancel = true;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Track Your Order | Stock Smart</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f4f8f5;
            color: #26352b;
            padding: 30px 15px;
        }

        .container {
            max-width: 800px;
            margin: 30px auto;
        }

        .tracking-box,
        .result-box {
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.06);
            margin-bottom: 25px;
        }

        h1, h2 {
            color: #176b3a;
            margin-bottom: 15px;
        }

        .intro {
            color: #666;
            line-height: 1.6;
            margin-bottom: 25px;
        }

        label {
            display: block;
            font-weight: bold;
            margin: 18px 0 8px;
        }

        input, textarea {
            width: 100%;
            padding: 13px;
            border: 1px solid #ccc;
            border-radius: 6px;
            font-size: 15px;
        }

        textarea {
            min-height: 100px;
            resize: vertical;
        }

        button {
            width: 100%;
            margin-top: 22px;
            padding: 14px;
            background: #176b3a;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #10532c;
        }

        .cancel-button {
            background: #b42318;
        }

        .cancel-button:hover {
            background: #8f1d15;
        }

        .error {
            background: #f8d7da;
            color: #842029;
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 18px;
        }

        .success {
            background: #dff4e5;
            color: #176b3a;
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 18px;
        }

        .detail {
            background: #f7faf7;
            padding: 15px;
            border-radius: 7px;
            margin-bottom: 12px;
        }

        .detail strong {
            display: block;
            margin-bottom: 7px;
        }

        .status {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .pending, .requested, .refund_pending {
            background: #fff3cd;
            color: #856404;
        }

        .processing, .awaiting_assignment {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .completed, .paid, .approved, .refunded {
            background: #dff4e5;
            color: #176b3a;
        }

        .cancelled, .failed, .rejected {
            background: #f8d7da;
            color: #842029;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            padding: 12px 8px;
            border-bottom: 1px solid #eee;
            text-align: left;
        }

        th {
            background: #edf6ef;
            color: #176b3a;
        }

        .summary {
            margin-top: 20px;
            padding: 20px;
            background: #f7faf7;
            border-radius: 8px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 12px 0;
            border-bottom: 1px solid #e5eae5;
        }

        .summary-row:last-child {
            border-bottom: none;
        }

        .discount {
            color: #198754;
        }

        .total {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            font-size: 21px;
            font-weight: bold;
            color: #176b3a;
            margin-top: 20px;
            padding-top: 18px;
            border-top: 2px solid #e5eae5;
        }

        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: #176b3a;
            text-decoration: none;
            font-weight: bold;
        }

        .cancel-section {
            margin-top: 30px;
            padding-top: 25px;
            border-top: 1px solid #ddd;
        }

        .notice {
            background: #fff8e1;
            color: #765b13;
            padding: 14px;
            border-radius: 7px;
            line-height: 1.6;
            margin-top: 15px;
        }

        @media(max-width: 600px) {

            .tracking-box,
            .result-box {
                padding: 20px;
            }

            .table-wrapper {
                overflow-x: auto;
            }

            table {
                min-width: 650px;
            }

            .total {
                font-size: 18px;
            }
        }

    </style>

</head>

<body>

<div class="container">

    <div class="tracking-box">

        <h1>Track Your Order</h1>

        <p class="intro">
            Enter your order number and the phone number you used
            during checkout to check the latest status of your order.
        </p>

        <?php if ($error !== ""): ?>

            <div class="error">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>

        <?php if ($success !== ""): ?>

            <div class="success">
                <?= htmlspecialchars($success) ?>
            </div>

        <?php endif; ?>

        <form method="POST" action="track_order.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($_SESSION["tracking_csrf"]) ?>"
            >

            <input type="hidden" name="action" value="track">

            <label>Order Number</label>

            <input
                type="text"
                name="order_number"
                placeholder="Enter your order number"
                maxlength="50"
                required
                value="<?= htmlspecialchars($_POST["order_number"] ?? "") ?>"
            >

            <label>Phone Number</label>

            <input
                type="tel"
                name="customer_phone"
                placeholder="Enter your checkout phone number"
                maxlength="30"
                required
                value="<?= htmlspecialchars($_POST["customer_phone"] ?? "") ?>"
            >

            <button type="submit">Track My Order</button>

        </form>

        <a href="shop.php" class="back-link">
            ← Back to Shop
        </a>

    </div>

    <?php if ($order): ?>

        <div class="result-box">

            <h2>Order Tracking Details</h2>

            <div class="detail">
                <strong>Order Number</strong>
                <?= htmlspecialchars($order["order_number"]) ?>
            </div>

            <div class="detail">
                <strong>Customer Name</strong>
                <?= htmlspecialchars($order["customer_name"]) ?>
            </div>

            <div class="detail">
                <strong>Order Date</strong>
                <?= htmlspecialchars($order["created_at"]) ?>
            </div>

            <div class="detail">
                <strong>Order Status</strong>

                <span class="status <?= htmlspecialchars($order["order_status"]) ?>">
                    <?= htmlspecialchars(ucwords(str_replace("_", " ", $order["order_status"]))) ?>
                </span>
            </div>

            <div class="detail">
                <strong>Payment Method</strong>

                <?= htmlspecialchars(
                    $payment_methods[$order["payment_method"]] ?? "Not specified"
                ) ?>
            </div>

            <div class="detail">
                <strong>Payment Status</strong>

                <span class="status <?= htmlspecialchars($order["payment_status"]) ?>">
                    <?= htmlspecialchars(ucwords(str_replace("_", " ", $order["payment_status"]))) ?>
                </span>
            </div>

            <div class="detail">
                <strong>Cancellation Status</strong>

                <span class="status <?= htmlspecialchars($order["cancellation_status"]) ?>">
                    <?= htmlspecialchars(ucwords(str_replace("_", " ", $order["cancellation_status"]))) ?>
                </span>
            </div>

            <?php if (!empty($order["cancellation_reason"])): ?>

                <div class="detail">
                    <strong>Cancellation Reason</strong>

                    <?= nl2br(htmlspecialchars($order["cancellation_reason"])) ?>
                </div>

            <?php endif; ?>

            <h2>Products Ordered</h2>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Quantity</th>
                            <th>Unit Price</th>
                            <th>Subtotal</th>
                            <th>VAT Category</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($order_items as $item): ?>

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
                                    ₦<?= number_format((float)$item["subtotal"], 2) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars(
                                        ucfirst(str_replace("_", " ", $item["vat_category"]))
                                    ) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

            <h2>Payment Breakdown</h2>

            <div class="summary">

                <div class="summary-row">

                    <span>Subtotal</span>

                    <strong>
                        ₦<?= number_format((float)$order["subtotal_amount"], 2) ?>
                    </strong>

                </div>

                <div class="summary-row">

                    <span>
                        Discount
                        (<?= number_format((float)$order["discount_percent"], 2) ?>%)
                    </span>

                    <strong class="discount">
                        - ₦<?= number_format((float)$order["discount_amount"], 2) ?>
                    </strong>

                </div>

                <div class="summary-row">

                    <span>VAT</span>

                    <strong>
                        ₦<?= number_format((float)$order["vat_amount"], 2) ?>
                    </strong>

                </div>

                <div class="total">

                    <span>Final Amount</span>

                    <span>
                        ₦<?= number_format((float)$order["total_amount"], 2) ?>
                    </span>

                </div>

            </div>

            <?php if ($can_cancel): ?>

                <div class="cancel-section">

                    <h2>Request Order Cancellation</h2>

                    <?php if ($order["payment_status"] === "paid"): ?>

                        <div class="notice">
                            Your order has been paid for. Your cancellation request
                            will be sent to the Manager for review. Stock will not
                            be restored and any refund will not be processed until
                            the request is approved.
                        </div>

                    <?php else: ?>

                        <div class="notice">
                            This order has not been paid for. Cancelling it will
                            immediately change its order status to cancelled.
                        </div>

                    <?php endif; ?>

                    <form method="POST" action="track_order.php">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION["tracking_csrf"]) ?>"
                        >

                        <input type="hidden" name="action" value="cancel">

                        <input
                            type="hidden"
                            name="order_number"
                            value="<?= htmlspecialchars($order["order_number"]) ?>"
                        >

                        <input
                            type="hidden"
                            name="customer_phone"
                            value="<?= htmlspecialchars($order["customer_phone"]) ?>"
                        >

                        <label>Reason for Cancellation</label>

                        <textarea
                            name="cancellation_reason"
                            maxlength="2000"
                            placeholder="Please explain why you want to cancel this order."
                            required
                        ></textarea>

                        <button
                            type="submit"
                            class="cancel-button"
                            onclick="return confirm('Are you sure you want to submit this cancellation request?');"
                        >
                            Submit Cancellation Request
                        </button>

                    </form>

                </div>

            <?php elseif ($order["cancellation_status"] === "requested"): ?>

                <div class="notice">
                    Your cancellation request is awaiting Manager review.
                </div>

            <?php elseif ($order["cancellation_status"] === "approved"): ?>

                <div class="success">
                    This order has been cancelled.
                </div>

            <?php elseif ($order["cancellation_status"] === "rejected"): ?>

                <div class="notice">
                    Your cancellation request was rejected.
                    Please contact the supermarket for further information.
                </div>

            <?php endif; ?>

        </div>

    <?php endif; ?>

</div>

</body>
</html>
