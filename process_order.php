
<?php
session_start();

require_once "config/db.php";
require_once "includes/activity_logger.php";

// Only sales representatives can complete assigned orders
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "sales_representative"
) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];
$full_name = $_SESSION["full_name"] ?? "Sales Representative";

// Only accept POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: my_assigned_orders.php");
    exit;
}

// Verify CSRF token
if (
    !isset($_POST["csrf_token"], $_SESSION["order_csrf_token"]) ||
    !hash_equals(
        $_SESSION["order_csrf_token"],
        $_POST["csrf_token"]
    )
) {
    exit("Invalid request. Please return to your dashboard and try again.");
}

// Validate order ID and action
$order_id = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);
$action = $_POST["action"] ?? "";

if (!$order_id || $action !== "complete") {
    exit("Invalid order request.");
}

try {

    $conn->beginTransaction();

    // Lock the order and verify that it belongs to this representative
    $stmt = $conn->prepare("
        SELECT
            id,
            order_number,
            order_status,
            payment_status
        FROM orders
        WHERE id = :order_id
        AND assigned_to = :user_id
        FOR UPDATE
    ");

    $stmt->execute([
        ":order_id" => $order_id,
        ":user_id" => $user_id
    ]);

    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        throw new Exception(
            "This order is not assigned to your account."
        );
    }

    // Confirm that payment has been verified by the Cashier
    if ($order["payment_status"] !== "paid") {
        throw new Exception(
            "This order cannot be completed because payment has not been confirmed."
        );
    }

    // Only processing orders can be completed
    if ($order["order_status"] !== "processing") {
        throw new Exception(
            "Only processing orders can be completed."
        );
    }

    // Retrieve products belonging to this order
    $stmt = $conn->prepare("
        SELECT
            product_id,
            product_name,
            quantity,
            unit_price,
            subtotal
        FROM order_items
        WHERE order_id = :order_id
        ORDER BY id ASC
    ");

    $stmt->execute([
        ":order_id" => $order_id
    ]);

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($items)) {
        throw new Exception(
            "This order has no products and cannot be completed."
        );
    }

    // Prevent duplicate sales records for this order
    $stmt = $conn->prepare("
        SELECT COUNT(*)
        FROM sales
        WHERE receipt_number = :receipt_number
    ");

    $stmt->execute([
        ":receipt_number" => $order["order_number"]
    ]);

    if ((int) $stmt->fetchColumn() > 0) {
        throw new Exception(
            "Sales records already exist for this order. Please contact the administrator."
        );
    }

    // Prepare sales record insertion
    $sale_stmt = $conn->prepare("
        INSERT INTO sales (
            product_id,
            user_id,
            quantity_sold,
            unit_price,
            total_amount,
            receipt_number
        )
        VALUES (
            :product_id,
            :user_id,
            :quantity_sold,
            :unit_price,
            :total_amount,
            :receipt_number
        )
    ");

    // Insert one sales record for each ordered product
    foreach ($items as $item) {

        if (empty($item["product_id"])) {
            throw new Exception(
                "A product in this order has an invalid product reference."
            );
        }

        $sale_stmt->execute([
            ":product_id" => $item["product_id"],
            ":user_id" => $user_id,
            ":quantity_sold" => $item["quantity"],
            ":unit_price" => $item["unit_price"],
            ":total_amount" => $item["subtotal"],
            ":receipt_number" => $order["order_number"]
        ]);
    }

    // Mark the order as completed
    $stmt = $conn->prepare("
        UPDATE orders
        SET order_status = 'completed'
        WHERE id = :order_id
        AND assigned_to = :user_id
        AND payment_status = 'paid'
        AND order_status = 'processing'
    ");

    $stmt->execute([
        ":order_id" => $order_id,
        ":user_id" => $user_id
    ]);

    if ($stmt->rowCount() !== 1) {
        throw new Exception(
            "The order status could not be updated."
        );
    }

    // Record the activity
    logActivity(
        $conn,
        "Order Completed",
        "Sales representative " . $full_name .
        " completed customer order " .
        $order["order_number"] .
        " and its sales records were generated."
    );

    // Save all changes together
    $conn->commit();

    $_SESSION["order_message"] =
        "Order " . $order["order_number"] .
        " has been completed successfully and added to your sales records.";

    header("Location: my_assigned_orders.php");
    exit;

} catch (Exception $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    $_SESSION["order_message"] = $e->getMessage();

    header("Location: my_assigned_orders.php");
    exit;
}
?>
