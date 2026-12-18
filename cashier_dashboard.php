
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only cashiers can access this page
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "cashier"
) {
    header("Location: login.php");
    exit;
}

// Create CSRF token
if (empty($_SESSION["cashier_csrf_token"])) {
    $_SESSION["cashier_csrf_token"] = bin2hex(random_bytes(32));
}

// Display one-time messages
$message = $_SESSION["cashier_message"] ?? "";
$message_type = $_SESSION["cashier_message_type"] ?? "";

unset($_SESSION["cashier_message"], $_SESSION["cashier_message_type"]);

// Get orders waiting for payment confirmation
$stmt = $conn->prepare("
    SELECT *
    FROM orders
    WHERE payment_status = 'pending'
      AND order_status = 'pending'
      AND assigned_to IS NULL
    ORDER BY created_at ASC
");

$stmt->execute();
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Payment method labels
function paymentMethodLabel($method) {
    $methods = [
        "bank_transfer" => "Bank Transfer (Simulation)",
        "cash_on_delivery" => "Cash on Delivery",
        "pay_on_pickup" => "Pay on Pickup"
    ];

    return $methods[$method] ?? ucfirst(str_replace("_", " ", $method));
}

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

    <title>Cashier Dashboard | Stock Smart</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
        }

        body {
            background: #f4f7f4;
            color: #26352a;
        }

        header {
            background: #176b3a;
            color: white;
            padding: 20px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        header h1 {
            font-size: 23px;
        }

        header a {
            color: white;
            text-decoration: none;
            background: #104d2a;
            padding: 10px 16px;
            border-radius: 6px;
        }

        .container {
            width: 92%;
            max-width: 1150px;
            margin: 30px auto;
        }

        .welcome {
            margin-bottom: 22px;
        }

        .welcome h2 {
            color: #176b3a;
            margin-bottom: 8px;
        }

        .summary {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,.05);
        }

        .summary strong {
            display: block;
            font-size: 28px;
            color: #176b3a;
            margin-top: 8px;
        }

        .message {
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .success {
            background: #d9f5e2;
            color: #176b3a;
        }

        .error {
            background: #ffe1e1;
            color: #a32121;
        }

        .order-card {
            background: white;
            padding: 22px;
            border-radius: 10px;
            margin-bottom: 22px;
            box-shadow: 0 2px 8px rgba(0,0,0,.06);
        }

        .order-heading {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            border-bottom: 1px solid #e5e5e5;
            padding-bottom: 14px;
            margin-bottom: 15px;
        }

        .status {
            background: #fff0c2;
            color: #805b00;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 13px;
            margin-bottom: 18px;
        }

        .details p {
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        h3 {
            margin: 15px 0 10px;
            color: #176b3a;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
            min-width: 700px;
        }

        th, td {
            padding: 11px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        th {
            background: #edf5ef;
        }

        .payment-breakdown {
            background: #f5faf6;
            border: 1px solid #dceade;
            padding: 18px;
            border-radius: 8px;
            max-width: 450px;
            margin: 15px 0 20px auto;
        }

        .payment-breakdown h3 {
            margin: 0 0 15px;
        }

        .breakdown-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 8px 0;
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

        button {
            background: #176b3a;
            color: white;
            border: none;
            padding: 12px 18px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
        }

        button:hover {
            background: #104d2a;
        }

        .empty {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 10px;
        }

        .notice {
            background: #fff8df;
            color: #725400;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 18px;
            line-height: 1.5;
        }

        @media (max-width: 600px) {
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

<header>
    <h1>Stock Smart | Cashier</h1>
    <a href="logout.php">Logout</a>
</header>

<div class="container">

    <div class="welcome">
        <h2>
            Welcome, <?= htmlspecialchars($_SESSION["full_name"] ?? "Cashier") ?>
        </h2>

        <p>Review customer orders and confirm payments received.</p>
    </div>

    <?php if ($message !== ""): ?>

        <div class="message <?= $message_type === "success" ? "success" : "error" ?>">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>

    <div class="summary">
        Orders Awaiting Payment Confirmation

        <strong><?= count($orders) ?></strong>
    </div>

    <h2 style="margin-bottom: 18px;">Pending Customer Orders</h2>

    <?php if (empty($orders)): ?>

        <div class="empty">
            <h3>No pending orders</h3>

            <p>
                There are currently no customer orders awaiting payment confirmation.
            </p>
        </div>

    <?php else: ?>

        <?php foreach ($orders as $order): ?>

            <?php
            // Get order items and their VAT and discount information
            $itemStmt = $conn->prepare("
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

            $itemStmt->execute([$order["id"]]);

            $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

            // Order payment breakdown
            $subtotalAmount = (float)($order["subtotal_amount"] ?? 0);
            $discountPercent = (float)($order["discount_percent"] ?? 0);
            $discountAmount = (float)($order["discount_amount"] ?? 0);
            $vatAmount = (float)($order["vat_amount"] ?? 0);
            $totalAmount = (float)($order["total_amount"] ?? 0);
            ?>

            <div class="order-card">

                <div class="order-heading">

                    <div>
                        <h2><?= htmlspecialchars($order["order_number"]) ?></h2>

                        <p>
                            Placed:
                            <?= htmlspecialchars($order["created_at"]) ?>
                        </p>
                    </div>

                    <span class="status">PAYMENT PENDING</span>

                </div>

                <div class="details">

                    <p>
                        <strong>Customer:</strong><br>
                        <?= htmlspecialchars($order["customer_name"]) ?>
                    </p>

                    <p>
                        <strong>Phone:</strong><br>
                        <?= htmlspecialchars($order["customer_phone"]) ?>
                    </p>

                    <p>
                        <strong>Email:</strong><br>
                        <?= htmlspecialchars($order["customer_email"] ?? "Not provided") ?>
                    </p>

                    <p>
                        <strong>Payment Method:</strong><br>
                        <?= htmlspecialchars(paymentMethodLabel($order["payment_method"])) ?>
                    </p>

                    <p>
                        <strong>Delivery Method:</strong><br>
                        <?= htmlspecialchars(ucwords(str_replace("_", " ", $order["delivery_method"]))) ?>
                    </p>

                    <p>
                        <strong>Delivery Address:</strong><br>
                        <?= htmlspecialchars($order["delivery_address"] ?? "Not applicable") ?>
                    </p>

                </div>

                <h3>Order Items</h3>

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
                                        <?= htmlspecialchars(vatCategoryLabel($item["vat_category"] ?? "standard")) ?>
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

                <div class="payment-breakdown">

                    <h3>Payment Breakdown</h3>

                    <div class="breakdown-row">
                        <span>Subtotal:</span>

                        <span>
                            ₦<?= number_format($subtotalAmount, 2) ?>
                        </span>
                    </div>

                    <div class="breakdown-row">
                        <span>Discount (<?= number_format($discountPercent, 2) ?>%):</span>

                        <span>
                            - ₦<?= number_format($discountAmount, 2) ?>
                        </span>
                    </div>

                    <div class="breakdown-row">
                        <span>VAT:</span>

                        <span>
                            ₦<?= number_format($vatAmount, 2) ?>
                        </span>
                    </div>

                    <div class="breakdown-row final-total">
                        <span>Final Amount:</span>

                        <span>
                            ₦<?= number_format($totalAmount, 2) ?>
                        </span>
                    </div>

                </div>

                <div class="notice">
                    <strong>Cashier Reminder:</strong>
                    Verify that payment has actually been received before confirming
                    the order. Confirming payment will deduct the ordered quantities
                    from available stock and send the order to the Manager for assignment.
                </div>

                <form
                    method="POST"
                    action="confirm_payment.php"
                    onsubmit="return confirm('DEMO PAYMENT VERIFICATION: Are you sure you want to simulate successful payment for this order? This will deduct stock and send the order to the Manager for assignment.');"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION["cashier_csrf_token"]) ?>"
                    >

                    <input
                        type="hidden"
                        name="order_id"
                        value="<?= (int)$order["id"] ?>"
                    >

                    <button type="submit">
                        Simulate Payment Verification
                    </button>

                </form>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
