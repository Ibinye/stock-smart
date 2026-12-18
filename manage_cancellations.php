
<?php
session_start();

require_once "config/db.php";

// Only Managers and Administrators can review cancellations
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["manager", "administrator"], true)
) {
    header("Location: login.php");
    exit;
}

$manager_id = (int) $_SESSION["user_id"];

$message = "";
$message_type = "";

// Create CSRF token
if (empty($_SESSION["cancellation_csrf_token"])) {
    $_SESSION["cancellation_csrf_token"] = bin2hex(random_bytes(32));
}

// Process approval or rejection
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";
    $order_id = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);
    $action = $_POST["action"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["cancellation_csrf_token"], $token)
    ) {
        $message = "Invalid request. Please refresh the page.";
        $message_type = "error";

    } elseif (!$order_id || !in_array($action, ["approve", "reject"], true)) {

        $message = "Invalid cancellation request.";
        $message_type = "error";

    } else {

        try {

            $conn->beginTransaction();

            // Lock the order so it cannot be reviewed twice
            $order_stmt = $conn->prepare("
                SELECT *
                FROM orders
                WHERE id = ?
                FOR UPDATE
            ");

            $order_stmt->execute([$order_id]);
            $order = $order_stmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                throw new Exception("Order not found.");
            }

            // Only requested, paid, unreleased orders can be reviewed
            if (
                $order["cancellation_status"] !== "requested" ||
                $order["payment_status"] !== "paid" ||
                !in_array(
                    $order["order_status"],
                    ["awaiting_assignment", "processing"],
                    true
                )
            ) {
                throw new Exception(
                    "This cancellation request has already been reviewed or the order is no longer eligible."
                );
            }

            if ($action === "approve") {

                // Get and lock the ordered products
                $items_stmt = $conn->prepare("
                    SELECT product_id, product_name, quantity
                    FROM order_items
                    WHERE order_id = ?
                    ORDER BY product_id
                    FOR UPDATE
                ");

                $items_stmt->execute([$order_id]);
                $items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);

                if (empty($items)) {
                    throw new Exception("No products were found for this order.");
                }

                // Restore each product quantity exactly once
                foreach ($items as $item) {

                    $product_stmt = $conn->prepare("
                        SELECT product_name, quantity
                        FROM products
                        WHERE id = ?
                        FOR UPDATE
                    ");

                    $product_stmt->execute([$item["product_id"]]);
                    $product = $product_stmt->fetch(PDO::FETCH_ASSOC);

                    if (!$product) {
                        throw new Exception(
                            "A product in this order could not be found."
                        );
                    }

                    $previous_stock = (int) $product["quantity"];
                    $restored_quantity = (int) $item["quantity"];
                    $new_stock = $previous_stock + $restored_quantity;

                    // Update product stock
                    $update_stock = $conn->prepare("
                        UPDATE products
                        SET quantity = ?
                        WHERE id = ?
                    ");

                    $update_stock->execute([
                        $new_stock,
                        $item["product_id"]
                    ]);

                    // Record the stock restoration
                    $movement_stmt = $conn->prepare("
                        INSERT INTO stock_movements (
                            product_id,
                            user_id,
                            movement_type,
                            quantity,
                            previous_stock,
                            new_stock,
                            notes
                        ) VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");

                    $movement_stmt->execute([
                        $item["product_id"],
                        $manager_id,
                        "stock_returned",
                        $restored_quantity,
                        $previous_stock,
                        $new_stock,
                        "Stock restored after cancellation approval for order "
                        . $order["order_number"]
                    ]);
                }

                // Approve cancellation and mark refund as outstanding
                $update_order = $conn->prepare("
                    UPDATE orders
                    SET
                        order_status = 'cancelled',
                        payment_status = 'refund_pending',
                        cancellation_status = 'approved',
                        cancelled_at = NOW(),
                        cancellation_reviewed_by = ?,
                        cancellation_reviewed_at = NOW()
                    WHERE id = ?
                      AND cancellation_status = 'requested'
                      AND payment_status = 'paid'
                ");

                $update_order->execute([
                    $manager_id,
                    $order_id
                ]);

                if ($update_order->rowCount() !== 1) {
                    throw new Exception(
                        "The order could not be updated. Please try again."
                    );
                }

                $conn->commit();

                $message = "Cancellation approved. Stock has been restored. The customer's refund is still pending.";
                $message_type = "success";

            } else {

                // Reject cancellation without changing stock
                $reject_stmt = $conn->prepare("
                    UPDATE orders
                    SET
                        cancellation_status = 'rejected',
                        cancellation_reviewed_by = ?,
                        cancellation_reviewed_at = NOW()
                    WHERE id = ?
                      AND cancellation_status = 'requested'
                ");

                $reject_stmt->execute([
                    $manager_id,
                    $order_id
                ]);

                if ($reject_stmt->rowCount() !== 1) {
                    throw new Exception(
                        "The cancellation request could not be rejected."
                    );
                }

                $conn->commit();

                $message = "Cancellation request rejected. The order remains active.";
                $message_type = "success";
            }

        } catch (Exception $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $message = $e->getMessage();
            $message_type = "error";

        } catch (PDOException $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $message = "A database error occurred. Please try again.";
            $message_type = "error";
        }
    }
}

// Get all cancellation requests awaiting review
$requests_stmt = $conn->query("
    SELECT
        o.*,
        u.full_name AS representative_name
    FROM orders o
    LEFT JOIN users u ON o.assigned_to = u.id
    WHERE o.cancellation_status = 'requested'
    ORDER BY o.cancellation_requested_at ASC
");

$requests = $requests_stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Cancellation Requests | Stock Smart</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            font-family: Arial, sans-serif;
            background: #f4f7f5;
            color: #26352c;
        }

        .container {
            max-width: 1150px;
            margin: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        h1 {
            margin: 0 0 8px;
            color: #176b3a;
        }

        .subtitle {
            color: #66736a;
            margin: 0;
        }

        .back-link {
            text-decoration: none;
            background: #176b3a;
            color: white;
            padding: 11px 16px;
            border-radius: 7px;
        }

        .message {
            padding: 14px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .success {
            background: #dff5e6;
            color: #176b3a;
        }

        .error {
            background: #ffe3e3;
            color: #a32121;
        }

        .request-card {
            background: white;
            padding: 22px;
            border-radius: 10px;
            margin-bottom: 20px;
            box-shadow: 0 2px 9px rgba(0,0,0,0.06);
        }

        .request-card h3 {
            margin-top: 0;
            color: #176b3a;
        }

        .details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 15px;
            margin: 18px 0;
        }

        .detail {
            background: #f5f8f6;
            padding: 12px;
            border-radius: 7px;
        }

        .detail strong {
            display: block;
            margin-bottom: 6px;
            color: #526057;
            font-size: 13px;
        }

        .reason {
            background: #fff8e7;
            border-left: 4px solid #e0a52c;
            padding: 13px;
            margin: 15px 0;
            border-radius: 5px;
        }

        .items {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
        }

        .items th,
        .items td {
            border-bottom: 1px solid #e7ece8;
            padding: 10px;
            text-align: left;
        }

        .items th {
            background: #edf5ef;
        }

        .actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 18px;
        }

        .actions button {
            border: none;
            padding: 11px 18px;
            border-radius: 6px;
            color: white;
            cursor: pointer;
            font-weight: bold;
        }

        .approve {
            background: #198754;
        }

        .reject {
            background: #dc3545;
        }

        .empty {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 10px;
            color: #66736a;
        }

        @media (max-width: 600px) {
            body {
                padding: 14px;
            }

            .request-card {
                padding: 15px;
                overflow-x: auto;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="header">
        <div>
            <h1><i class="fa-solid fa-ban"></i> Cancellation Requests</h1>
            <p class="subtitle">
                Review customer requests to cancel paid orders.
            </p>
        </div>

        <a href="manager_dashboard.php" class="back-link">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Dashboard
        </a>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo htmlspecialchars($message_type); ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if (empty($requests)): ?>

        <div class="empty">
            <i class="fa-solid fa-circle-check fa-2x"></i>

            <h3>No Pending Cancellation Requests</h3>

            <p>
                There are currently no customer cancellation requests
                waiting for review.
            </p>
        </div>

    <?php else: ?>

        <?php foreach ($requests as $request): ?>

            <div class="request-card">

                <h3>
                    Order:
                    <?php echo htmlspecialchars($request["order_number"]); ?>
                </h3>

                <div class="details">

                    <div class="detail">
                        <strong>Customer</strong>
                        <?php echo htmlspecialchars($request["customer_name"]); ?>
                    </div>

                    <div class="detail">
                        <strong>Phone</strong>
                        <?php echo htmlspecialchars($request["customer_phone"]); ?>
                    </div>

                    <div class="detail">
                        <strong>Total Amount</strong>
                        ₦<?php echo number_format((float)$request["total_amount"], 2); ?>
                    </div>

                    <div class="detail">
                        <strong>Payment Status</strong>
                        <?php echo htmlspecialchars($request["payment_status"]); ?>
                    </div>

                    <div class="detail">
                        <strong>Order Status</strong>
                        <?php echo htmlspecialchars($request["order_status"]); ?>
                    </div>

                    <div class="detail">
                        <strong>Assigned Representative</strong>
                        <?php
                        echo htmlspecialchars(
                            $request["representative_name"] ?? "Not assigned"
                        );
                        ?>
                    </div>

                    <div class="detail">
                        <strong>Request Date</strong>
                        <?php
                        echo htmlspecialchars(
                            $request["cancellation_requested_at"] ?? "Not available"
                        );
                        ?>
                    </div>

                </div>

                <div class="reason">
                    <strong>Customer's Reason:</strong><br>

                    <?php
                    echo nl2br(
                        htmlspecialchars(
                            $request["cancellation_reason"] ?? "No reason provided."
                        )
                    );
                    ?>
                </div>

                <?php
                $items_stmt = $conn->prepare("
                    SELECT product_name, quantity, unit_price, subtotal
                    FROM order_items
                    WHERE order_id = ?
                ");

                $items_stmt->execute([$request["id"]]);
                $order_items = $items_stmt->fetchAll(PDO::FETCH_ASSOC);
                ?>

                <h4>Ordered Products</h4>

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
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="actions">

                    <form method="POST"
                          onsubmit="return confirm('Approve this cancellation? The ordered quantities will be restored to stock and the payment will be marked refund pending.');">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?php echo htmlspecialchars($_SESSION["cancellation_csrf_token"]); ?>">

                        <input type="hidden"
                               name="order_id"
                               value="<?php echo (int)$request["id"]; ?>">

                        <input type="hidden"
                               name="action"
                               value="approve">

                        <button type="submit" class="approve">
                            <i class="fa-solid fa-check"></i>
                            Approve Cancellation
                        </button>

                    </form>

                    <form method="POST"
                          onsubmit="return confirm('Are you sure you want to reject this cancellation request?');">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?php echo htmlspecialchars($_SESSION["cancellation_csrf_token"]); ?>">

                        <input type="hidden"
                               name="order_id"
                               value="<?php echo (int)$request["id"]; ?>">

                        <input type="hidden"
                               name="action"
                               value="reject">

                        <button type="submit" class="reject">
                            <i class="fa-solid fa-xmark"></i>
                            Reject Request
                        </button>

                    </form>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
