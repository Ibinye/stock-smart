
<?php
session_start();
require_once "config/db.php";

// Only administrators and managers can update stock
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"], ["administrator", "manager"])
) {
    header("Location: login.php");
    exit;
}

$message = "";
$message_type = "";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Process stock update
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $message = "Invalid request. Please refresh the page and try again.";
        $message_type = "error";

    } else {

        $product_id = filter_input(INPUT_POST, "product_id", FILTER_VALIDATE_INT);
        $additional_quantity = filter_input(
            INPUT_POST,
            "additional_quantity",
            FILTER_VALIDATE_INT
        );

        if (
            !$product_id ||
            !$additional_quantity ||
            $additional_quantity < 1
        ) {
            $message = "Please select a product and enter a valid quantity.";
            $message_type = "error";

        } else {

            try {
                $conn->beginTransaction();

                // Lock the product row while updating its stock
                $stmt = $conn->prepare("
                    SELECT product_name, quantity
                    FROM products
                    WHERE id = :id
                    FOR UPDATE
                ");

                $stmt->execute([":id" => $product_id]);
                $product = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$product) {
                    throw new Exception("The selected product was not found.");
                }

                $previous_quantity = (int)$product["quantity"];
                $new_quantity = $previous_quantity + $additional_quantity;

                // Update product quantity
                $stmt = $conn->prepare("
                    UPDATE products
                    SET quantity = :quantity
                    WHERE id = :id
                ");

                $stmt->execute([
                    ":quantity" => $new_quantity,
                    ":id" => $product_id
                ]);

                // Create notification for sales representatives
                $notification_message =
                    $product["product_name"] . " has been restocked.";

                $stmt = $conn->prepare("
                    INSERT INTO stock_notifications
                    (
                        product_id,
                        updated_by,
                        previous_quantity,
                        new_quantity,
                        message
                    )
                    VALUES (
                        :product_id,
                        :updated_by,
                        :previous_quantity,
                        :new_quantity,
                        :message
                    )
                ");

                $stmt->execute([
                    ":product_id" => $product_id,
                    ":updated_by" => $_SESSION["user_id"],
                    ":previous_quantity" => $previous_quantity,
                    ":new_quantity" => $new_quantity,
                    ":message" => $notification_message
                ]);

                $conn->commit();

                $message = "Stock successfully updated! "
                    . $product["product_name"]
                    . " now has "
                    . $new_quantity
                    . " units.";
                $message_type = "success";

            } catch (Throwable $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                error_log($e->getMessage());

                $message = "Stock update failed. Please try again.";
                $message_type = "error";
            }
        }
    }
}

// Get all products
$stmt = $conn->query("
    SELECT id, product_name, quantity
    FROM products
    ORDER BY product_name ASC
");

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Dashboard link based on user role
if ($_SESSION["role"] === "administrator") {
    $dashboard = "admin_dashboard.php";
} else {
    $dashboard = "manager_dashboard.php";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Update Stock | Stock Smart</title>

    <link rel="stylesheet" href="css/dashboard.css">

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        body {
            background: #f4f8f5;
            font-family: Arial, sans-serif;
        }

        .stock-container {
            max-width: 650px;
            margin: 50px auto;
            padding: 30px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.06);
        }

        .stock-container h1 {
            color: #176b3a;
            margin-bottom: 10px;
        }

        .stock-container p {
            color: #666;
            line-height: 1.6;
        }

        .form-group {
            margin-top: 22px;
        }

        .form-group label {
            display: block;
            margin-bottom: 9px;
            font-weight: bold;
        }

        .form-group select,
        .form-group input {
            width: 100%;
            padding: 13px;
            border: 1px solid #ccc;
            border-radius: 7px;
            font-size: 15px;
            box-sizing: border-box;
        }

        .update-btn {
            width: 100%;
            margin-top: 25px;
            padding: 14px;
            background: #198754;
            color: white;
            border: none;
            border-radius: 7px;
            font-size: 16px;
            cursor: pointer;
        }

        .update-btn:hover {
            background: #146c43;
        }

        .message {
            padding: 13px;
            border-radius: 7px;
            margin-top: 20px;
        }

        .success {
            background: #e5f6eb;
            color: #176b3a;
        }

        .error {
            background: #fdeaea;
            color: #a12626;
        }

        .back-btn {
            display: inline-block;
            margin-top: 22px;
            color: #176b3a;
            text-decoration: none;
            font-weight: bold;
        }

        .back-btn:hover {
            text-decoration: underline;
        }
    </style>
</head>

<body>

<div class="stock-container">

    <h1>
        <i class="fa-solid fa-boxes-stacked"></i>
        Update Stock
    </h1>

    <p>
        Record additional products received into the store.
        Sales representatives will automatically receive a notification.
    </p>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if (count($products) > 0): ?>

        <form method="POST" action="update_stock.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
            >

            <div class="form-group">
                <label for="product_id">Select Product</label>

                <select name="product_id" id="product_id" required>
                    <option value="">Choose a product</option>

                    <?php foreach ($products as $product): ?>
                        <option value="<?php echo (int)$product["id"]; ?>">
                            <?php
                            echo htmlspecialchars($product["product_name"]);
                            ?>
                            (Current stock:
                            <?php echo (int)$product["quantity"]; ?>)
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="form-group">
                <label for="additional_quantity">
                    Additional Quantity Received
                </label>

                <input
                    type="number"
                    name="additional_quantity"
                    id="additional_quantity"
                    min="1"
                    step="1"
                    placeholder="Enter quantity received"
                    required
                >
            </div>

            <button type="submit" class="update-btn">
                <i class="fa-solid fa-plus"></i>
                Update Stock
            </button>

        </form>

    <?php else: ?>

        <p>No products have been added yet. Add a product before updating stock.</p>

    <?php endif; ?>

    <a href="<?php echo htmlspecialchars($dashboard); ?>" class="back-btn">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Dashboard
    </a>

</div>

</body>
</html>
