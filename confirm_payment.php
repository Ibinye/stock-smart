
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";
require_once "includes/activity_logger.php";

// Only cashiers can confirm customer payments
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "cashier"
) {
    header("Location: login.php");
    exit;
}

function cashierRedirect($message, $type = "error") {
    $_SESSION["cashier_message"] = $message;
    $_SESSION["cashier_message_type"] = $type;

    header("Location: cashier_dashboard.php");
    exit;
}

// Accept POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: cashier_dashboard.php");
    exit;
}

// Validate CSRF token
$submittedToken = $_POST["csrf_token"] ?? "";
$sessionToken = $_SESSION["cashier_csrf_token"] ?? "";

if (
    $submittedToken === "" ||
    $sessionToken === "" ||
    !hash_equals($sessionToken, $submittedToken)
) {
    cashierRedirect("Invalid request. Please try again.");
}

// Validate order ID
$orderId = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);

if (!$orderId || $orderId < 1) {
    cashierRedirect("Invalid order selected.");
}

try {

    $conn->beginTransaction();

    // Lock the order so it cannot be confirmed twice simultaneously
    $orderStmt = $conn->prepare("
        SELECT *
        FROM orders
        WHERE id = ?
        FOR UPDATE
    ");
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        throw new Exception("The selected order was not found.");
    }

    // Confirm that the order is still awaiting payment
    if (
        $order["payment_status"] !== "pending" ||
        $order["order_status"] !== "pending" ||
        $order["assigned_to"] !== null
    ) {
        throw new Exception("This order has already been processed or is no longer awaiting payment.");
    }

    // Get all products ordered by the customer
    $itemsStmt = $conn->prepare("
        SELECT product_id, product_name, quantity
        FROM order_items
        WHERE order_id = ?
        ORDER BY product_id ASC
    ");
    $itemsStmt->execute([$orderId]);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($items)) {
        throw new Exception("This order has no products. Payment cannot be confirmed.");
    }

    // Check and lock stock for every ordered product
    foreach ($items as $item) {

        $productStmt = $conn->prepare("
            SELECT id, product_name, quantity
            FROM products
            WHERE id = ?
            FOR UPDATE
        ");
        $productStmt->execute([$item["product_id"]]);
        $product = $productStmt->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            throw new Exception(
                "A product in this order no longer exists. Payment was not confirmed."
            );
        }

        $orderedQuantity = (int)$item["quantity"];
        $availableQuantity = (int)$product["quantity"];

        if (
            $orderedQuantity < 1 ||
            $availableQuantity < $orderedQuantity
        ) {
            throw new Exception(
                "Insufficient stock for " . $product["product_name"] .
                ". Available: " . $availableQuantity .
                ", Ordered: " . $orderedQuantity .
                ". Payment was not confirmed."
            );
        }

        $previousStock = $availableQuantity;
        $newStock = $previousStock - $orderedQuantity;

        // Deduct stock
        $updateStock = $conn->prepare("
            UPDATE products
            SET quantity = ?
            WHERE id = ?
        ");
        $updateStock->execute([
            $newStock,
            $product["id"]
        ]);

        // Record the stock movement
        $movementStmt = $conn->prepare("
            INSERT INTO stock_movements (
                product_id,
                user_id,
                movement_type,
                quantity,
                previous_stock,
                new_stock,
                notes
            )
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $notes = "Customer order " . $order["order_number"] .
                 " - stock deducted after Cashier payment confirmation.";

        $movementStmt->execute([
            $product["id"],
            $_SESSION["user_id"],
            "stock_removed",
            $orderedQuantity,
            $previousStock,
            $newStock,
            $notes
        ]);
    }

    // Mark the order as paid and ready for Manager assignment
    $updateOrder = $conn->prepare("
        UPDATE orders
        SET payment_status = 'paid',
            order_status = 'awaiting_assignment'
        WHERE id = ?
          AND payment_status = 'pending'
          AND order_status = 'pending'
          AND assigned_to IS NULL
    ");

    $updateOrder->execute([$orderId]);

    if ($updateOrder->rowCount() !== 1) {
        throw new Exception("The order could not be updated. Please try again.");
    }

    // Save all changes together
    $conn->commit();

    // Record the activity
    logActivity(
        $conn,
        "Payment Confirmed",
        "Cashier confirmed payment for order " . $order["order_number"] .
        ". Stock was deducted and the order is awaiting Manager assignment."
    );

    cashierRedirect(
        "Payment confirmed successfully. Stock has been updated, and the order is now awaiting Manager assignment.",
        "success"
    );

} catch (Exception $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    // Show a useful message without exposing database details
    cashierRedirect(
        $e->getMessage(),
        "error"
    );

} catch (PDOException $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    cashierRedirect(
        "A database error occurred. No payment confirmation was completed. Please try again."
    );
}
