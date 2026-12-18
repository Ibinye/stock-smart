
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";
require_once "includes/activity_logger.php";

// Only managers and administrators can receive stock
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["administrator", "manager"], true)
) {
    header("Location: login.php");
    exit;
}

$message = "";
$message_type = "";

// Create CSRF token
if (empty($_SESSION["receive_stock_token"])) {
    $_SESSION["receive_stock_token"] = bin2hex(random_bytes(32));
}

// Process goods receipt
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";
    $purchase_id = filter_input(INPUT_POST, "purchase_id", FILTER_VALIDATE_INT);

    if (
        !$token ||
        !hash_equals($_SESSION["receive_stock_token"], $token)
    ) {
        $message = "Invalid request. Please refresh the page and try again.";
        $message_type = "error";

    } elseif (!$purchase_id || $purchase_id < 1) {

        $message = "Invalid purchase selected.";
        $message_type = "error";

    } else {

        try {
            $conn->beginTransaction();

            // Lock the purchase so it cannot be received twice
            $stmt = $conn->prepare("
                SELECT id, purchase_number, purchase_status
                FROM purchases
                WHERE id = ?
                FOR UPDATE
            ");
            $stmt->execute([$purchase_id]);
            $purchase = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$purchase) {
                throw new Exception("Purchase not found.");
            }

            if ($purchase["purchase_status"] !== "pending") {
                throw new Exception(
                    "This purchase has already been received or is no longer pending."
                );
            }

            // Get all items in this purchase
            $stmt = $conn->prepare("
                SELECT product_id, product_name, quantity, unit_cost
                FROM purchase_items
                WHERE purchase_id = ?
                ORDER BY product_id ASC
            ");
            $stmt->execute([$purchase_id]);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($items)) {
                throw new Exception("This purchase has no products.");
            }

            // Lock product records in a consistent order
            $product_ids = array_column($items, "product_id");
            $product_ids = array_values(array_unique(array_map("intval", $product_ids)));
            sort($product_ids);

            $placeholders = implode(
                ",",
                array_fill(0, count($product_ids), "?")
            );

            $stmt = $conn->prepare("
                SELECT id
                FROM products
                WHERE id IN ($placeholders)
                ORDER BY id ASC
                FOR UPDATE
            ");
            $stmt->execute($product_ids);

            $existing_ids = array_map(
                "intval",
                $stmt->fetchAll(PDO::FETCH_COLUMN)
            );

            if ($existing_ids !== $product_ids) {
                throw new Exception(
                    "One or more products in this purchase no longer exist."
                );
            }

            // Increase stock and update purchase cost
            $update_product = $conn->prepare("
                UPDATE products
                SET quantity = quantity + ?,
                    cost_price = ?
                WHERE id = ?
            ");

            foreach ($items as $item) {

                $quantity = (int)$item["quantity"];
                $unit_cost = (float)$item["unit_cost"];
                $product_id = (int)$item["product_id"];

                if (
                    $quantity < 1 ||
                    !is_finite($unit_cost) ||
                    $unit_cost <= 0
                ) {
                    throw new Exception(
                        "Invalid quantity or purchase cost for " .
                        $item["product_name"]
                    );
                }

                $update_product->execute([
                    $quantity,
                    number_format($unit_cost, 2, ".", ""),
                    $product_id
                ]);
            }

            // Mark purchase as received
            $stmt = $conn->prepare("
                UPDATE purchases
                SET purchase_status = 'received'
                WHERE id = ?
            ");
            $stmt->execute([$purchase_id]);

            $conn->commit();

            // Record activity after successful receipt
            if (function_exists("logActivity")) {
                logActivity(
                    $conn,
                    (int)$_SESSION["user_id"],
                    "Received supplier purchase " . $purchase["purchase_number"]
                );
            }

            $_SESSION["receive_stock_token"] = bin2hex(random_bytes(32));

            header("Location: receive_stock.php?success=1");
            exit;

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log("Stock receipt error: " . $e->getMessage());

            $message = $e instanceof PDOException
                ? "Unable to receive this purchase. Please check the database and try again."
                : $e->getMessage();

            $message_type = "error";
        }
    }
}

// Success message
if (isset($_GET["success"])) {
    $message = "Goods received successfully. Stock quantities and purchase costs have been updated.";
    $message_type = "success";
}

// Get pending purchases
$stmt = $conn->query("
    SELECT
        p.id,
        p.purchase_number,
        p.purchase_date,
        p.total_amount,
        p.purchase_status,
        s.supplier_name,
        s.company_name
    FROM purchases p
    INNER JOIN suppliers s ON p.supplier_id = s.id
    WHERE p.purchase_status = 'pending'
    ORDER BY p.created_at DESC
");

$pending_purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get items for each pending purchase
$item_stmt = $conn->prepare("
    SELECT product_name, quantity, unit_cost, subtotal
    FROM purchase_items
    WHERE purchase_id = ?
    ORDER BY id ASC
");

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Receive Stock | Stock Smart</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            font-family: Arial, sans-serif;
            background: #f4f7f5;
            color: #26352d;
        }

        .container {
            max-width: 1100px;
            margin: auto;
        }

        .page-header {
            margin-bottom: 25px;
        }

        .page-header h1 {
            margin-bottom: 8px;
            color: #176b3a;
        }

        .page-header p {
            color: #68766d;
        }

        .message {
            padding: 14px;
            margin-bottom: 20px;
            border-radius: 6px;
        }

        .success {
            background: #e2f6e9;
            color: #176b3a;
        }

        .error {
            background: #fde8e8;
            color: #a12626;
        }

        .purchase-card {
            background: #fff;
            padding: 22px;
            margin-bottom: 22px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .purchase-heading {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 15px;
        }

        .purchase-heading h3 {
            margin: 0;
            color: #176b3a;
        }

        .details {
            line-height: 1.8;
            color: #536158;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
        }

        th, td {
            padding: 12px;
            border-bottom: 1px solid #e5ebe7;
            text-align: left;
        }

        th {
            background: #f0f6f2;
            color: #176b3a;
        }

        .receive-btn {
            display: inline-block;
            margin-top: 18px;
            padding: 12px 20px;
            border: none;
            border-radius: 6px;
            background: #198754;
            color: white;
            font-size: 15px;
            cursor: pointer;
        }

        .receive-btn:hover {
            background: #126b40;
        }

        .empty-state {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 10px;
            color: #68766d;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #176b3a;
            text-decoration: none;
        }

        @media (max-width: 650px) {
            body {
                padding: 15px;
            }

            .purchase-card {
                padding: 15px;
                overflow-x: auto;
            }

            table {
                min-width: 500px;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <a href="manager_dashboard.php" class="back-link">
        <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
    </a>

    <div class="page-header">
        <h1><i class="fa-solid fa-boxes-stacked"></i> Receive Stock</h1>
        <p>
            Confirm supplier deliveries to update product quantities
            and purchase costs.
        </p>
    </div>

    <?php if ($message): ?>
        <div class="message <?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <?php if (empty($pending_purchases)): ?>

        <div class="empty-state">
            <i class="fa-solid fa-circle-check fa-2x"></i>
            <h3>No Pending Purchases</h3>
            <p>There are currently no supplier purchases waiting to be received.</p>
        </div>

    <?php else: ?>

        <?php foreach ($pending_purchases as $purchase): ?>

            <?php
            $item_stmt->execute([$purchase["id"]]);
            $items = $item_stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>

            <div class="purchase-card">

                <div class="purchase-heading">
                    <h3>
                        <?= htmlspecialchars($purchase["purchase_number"]) ?>
                    </h3>

                    <strong>
                        ₦<?= number_format((float)$purchase["total_amount"], 2) ?>
                    </strong>
                </div>

                <div class="details">
                    <strong>Supplier:</strong>
                    <?= htmlspecialchars($purchase["supplier_name"]) ?>

                    <?php if (!empty($purchase["company_name"])): ?>
                        (<?= htmlspecialchars($purchase["company_name"]) ?>)
                    <?php endif; ?>

                    <br>

                    <strong>Purchase Date:</strong>
                    <?= htmlspecialchars($purchase["purchase_date"]) ?>

                    <br>

                    <strong>Status:</strong> Pending Receipt
                </div>

                <h4>Products in this Purchase</h4>

                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Quantity</th>
                            <th>Unit Cost</th>
                            <th>Subtotal</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?= htmlspecialchars($item["product_name"]) ?></td>
                                <td><?= (int)$item["quantity"] ?></td>
                                <td>
                                    ₦<?= number_format((float)$item["unit_cost"], 2) ?>
                                </td>
                                <td>
                                    ₦<?= number_format((float)$item["subtotal"], 2) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <form method="POST"
                      onsubmit="return confirm('Confirm that all goods in this purchase have been received? Stock quantities and purchase costs will be updated.');">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= htmlspecialchars($_SESSION["receive_stock_token"]) ?>">

                    <input type="hidden"
                           name="purchase_id"
                           value="<?= (int)$purchase["id"] ?>">

                    <button type="submit" class="receive-btn">
                        <i class="fa-solid fa-check"></i>
                        Confirm Goods Received
                    </button>

                </form>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
