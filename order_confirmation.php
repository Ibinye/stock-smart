
<?php
session_start();
require_once "config/db.php";

// Get order number from URL
$order_number = trim($_GET["number"] ?? "");

if ($order_number === "" || strlen($order_number) > 50) {
    exit("Invalid order number.");
}

// Retrieve order
$stmt = $conn->prepare("
    SELECT *
    FROM orders
    WHERE order_number = ?
");
$stmt->execute([$order_number]);

$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    exit("Order not found.");
}

// Retrieve order items
$stmt = $conn->prepare("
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
$stmt->execute([$order["id"]]);

$order_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Payment method labels
$payment_methods = [
    "bank_transfer" => "Bank Transfer (Simulation)",
    "cash_on_delivery" => "Cash on Delivery",
    "pay_on_pickup" => "Pay on Pickup"
];

$payment_method = $payment_methods[$order["payment_method"]]
    ?? "Not specified";

// Payment status message
$payment_message = "";

if ($order["payment_status"] === "paid") {
    $payment_message = "Your payment has been confirmed by the Cashier.";
} elseif ($order["payment_status"] === "refunded") {
    $payment_message = "Your payment has been refunded.";
} elseif ($order["payment_status"] === "refund_pending") {
    $payment_message = "Your refund is awaiting processing by the Accounts Officer.";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Order Confirmation | Stock Smart</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f4f8f4;
            color: #26352b;
            padding: 30px 15px;
        }

        .container {
            max-width: 850px;
            margin: 30px auto;
            background: white;
            padding: 35px;
            border-radius: 12px;
            box-shadow: 0 4px 18px rgba(0,0,0,0.07);
        }

        .success {
            text-align: center;
            margin-bottom: 30px;
        }

        .success-icon {
            width: 75px;
            height: 75px;
            background: #dff4e5;
            color: #198754;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 38px;
            margin: 0 auto 18px;
        }

        h1 {
            color: #176b3a;
            margin-bottom: 10px;
        }

        h2 {
            color: #176b3a;
            margin: 25px 0 15px;
        }

        .order-number {
            background: #eaf5ed;
            padding: 15px;
            border-radius: 7px;
            margin-top: 20px;
        }

        .order-number strong {
            color: #176b3a;
            font-size: 18px;
        }

        .details {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-top: 25px;
        }

        .detail-box {
            background: #f7faf7;
            padding: 15px;
            border-radius: 7px;
        }

        .detail-box p {
            margin-top: 7px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            padding: 14px 10px;
            border-bottom: 1px solid #e5eae5;
            text-align: left;
        }

        th {
            background: #eaf5ed;
            color: #176b3a;
        }

        .payment-box {
            background: #f7faf7;
            border: 1px solid #dce9df;
            border-radius: 8px;
            padding: 20px;
            margin-top: 20px;
        }

        .payment-box p {
            margin: 10px 0;
        }

        .status {
            display: inline-block;
            background: #fff3cd;
            color: #856404;
            padding: 7px 13px;
            border-radius: 20px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .payment-status {
            display: inline-block;
            padding: 7px 13px;
            border-radius: 20px;
            background: #fff3cd;
            color: #856404;
            font-weight: bold;
            text-transform: capitalize;
        }

        .paid {
            background: #dff4e5;
            color: #176b3a;
        }

        .payment-message {
            background: #dff4e5;
            color: #176b3a;
            padding: 14px;
            border-radius: 7px;
            margin-top: 15px;
            line-height: 1.5;
        }

        .payment-note {
            background: #fff8e5;
            color: #775b13;
            padding: 14px;
            border-radius: 7px;
            margin-top: 15px;
            line-height: 1.5;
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

        .grand-total {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            font-size: 22px;
            font-weight: bold;
            color: #176b3a;
            margin-top: 20px;
            padding-top: 18px;
            border-top: 2px solid #e5eae5;
        }

        .buttons {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin-top: 35px;
            flex-wrap: wrap;
        }

        .buttons a {
            display: inline-block;
            background: #176b3a;
            color: white;
            padding: 13px 22px;
            text-decoration: none;
            border-radius: 6px;
            font-weight: bold;
        }

        .buttons a:hover {
            background: #10532c;
        }

        @media(max-width: 600px) {
            .container {
                padding: 20px;
            }

            .details {
                grid-template-columns: 1fr;
            }

            .table-wrapper {
                overflow-x: auto;
            }

            table {
                min-width: 650px;
            }

            .grand-total {
                font-size: 19px;
            }
        }

        @media print {
            .buttons {
                display: none;
            }

            body {
                background: white;
            }

            .container {
                box-shadow: none;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="success">

        <div class="success-icon">✓</div>

        <h1>Order Placed Successfully!</h1>

        <p>
            Thank you for shopping with Stock Smart.
            Your order has been received.
        </p>

        <div class="order-number">
            <p>Your Order Number</p>

            <strong>
                <?php echo htmlspecialchars($order["order_number"]); ?>
            </strong>
        </div>

    </div>

    <h2>Customer Details</h2>

    <div class="details">

        <div class="detail-box">
            <strong>Customer Name</strong>
            <p>
                <?php echo htmlspecialchars($order["customer_name"]); ?>
            </p>
        </div>

        <div class="detail-box">
            <strong>Phone Number</strong>
            <p>
                <?php echo htmlspecialchars($order["customer_phone"]); ?>
            </p>
        </div>

        <div class="detail-box">
            <strong>Delivery Method</strong>
            <p>
                <?php echo $order["delivery_method"] === "delivery"
                    ? "Home Delivery"
                    : "Store Pickup"; ?>
            </p>
        </div>

        <div class="detail-box">
            <strong>Order Status</strong>
            <p>
                <span class="status">
                    <?php echo htmlspecialchars($order["order_status"]); ?>
                </span>
            </p>
        </div>

    </div>

    <?php if ($order["delivery_method"] === "delivery"): ?>

        <h2>Delivery Address</h2>

        <p>
            <?php echo nl2br(htmlspecialchars($order["delivery_address"] ?? "")); ?>
        </p>

    <?php endif; ?>

    <h2>Payment Information</h2>

    <div class="payment-box">

        <p>
            <strong>Payment Method:</strong>
            <?php echo htmlspecialchars($payment_method); ?>
        </p>

        <p>
            <strong>Payment Status:</strong>

            <span class="payment-status <?php echo $order["payment_status"] === "paid" ? "paid" : ""; ?>">
                <?php echo htmlspecialchars($order["payment_status"]); ?>
            </span>
        </p>

        <?php if ($payment_message !== ""): ?>

            <div class="payment-message">
                <?php echo htmlspecialchars($payment_message); ?>
            </div>

        <?php elseif ($order["payment_status"] === "pending"): ?>

            <div class="payment-note">

                <?php if ($order["payment_method"] === "bank_transfer"): ?>

                    Your bank transfer is awaiting verification by the Cashier.
                    This is a simulated payment for demonstration purposes.
                    No real money will be transferred.

                <?php elseif ($order["payment_method"] === "cash_on_delivery"): ?>

                    Your payment will be collected upon delivery.
                    The Cashier will confirm payment when it is received.

                <?php elseif ($order["payment_method"] === "pay_on_pickup"): ?>

                    Your payment will be collected when you pick up your order.
                    The Cashier will confirm payment when it is received.

                <?php endif; ?>

                <p>
                    Please keep your order number for tracking.
                    Your order will be processed after payment confirmation.
                </p>

            </div>

        <?php endif; ?>

    </div>

    <h2>Order Summary</h2>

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

                        <td>
                            <?php echo htmlspecialchars(
                                ucfirst(str_replace("_", " ", $item["vat_category"]))
                            ); ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>

    <div class="summary">

        <div class="summary-row">
            <span>Subtotal</span>

            <strong>
                ₦<?php echo number_format((float)$order["subtotal_amount"], 2); ?>
            </strong>
        </div>

        <div class="summary-row">
            <span>
                Discount
                (<?php echo number_format((float)$order["discount_percent"], 2); ?>%)
            </span>

            <strong class="discount">
                - ₦<?php echo number_format((float)$order["discount_amount"], 2); ?>
            </strong>
        </div>

        <div class="summary-row">
            <span>VAT</span>

            <strong>
                ₦<?php echo number_format((float)$order["vat_amount"], 2); ?>
            </strong>
        </div>

        <div class="grand-total">

            <span>Final Amount</span>

            <span>
                ₦<?php echo number_format((float)$order["total_amount"], 2); ?>
            </span>

        </div>

    </div>

    <div class="buttons">

        <a href="shop.php">Continue Shopping</a>

        <a href="#" onclick="window.print(); return false;">
            Print Order
        </a>

    </div>

</div>

</body>
</html>
