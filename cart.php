
<?php
session_start();
require_once "config/db.php";

// Create an empty cart if one does not exist
if (!isset($_SESSION["cart"])) {
    $_SESSION["cart"] = [];
}

$message = "";

// Remove a product from the cart
if (isset($_POST["remove_product"])) {
    $product_id = filter_input(
        INPUT_POST,
        "remove_product",
        FILTER_VALIDATE_INT
    );

    if ($product_id && isset($_SESSION["cart"][$product_id])) {
        unset($_SESSION["cart"][$product_id]);
        $message = "Product removed from your cart.";
    }
}

// Update cart quantities
if (isset($_POST["update_cart"]) && isset($_POST["quantities"])) {

    foreach ($_POST["quantities"] as $product_id => $quantity) {

        $product_id = filter_var($product_id, FILTER_VALIDATE_INT);
        $quantity = filter_var($quantity, FILTER_VALIDATE_INT);

        if (!$product_id || !isset($_SESSION["cart"][$product_id])) {
            continue;
        }

        if ($quantity === false || $quantity < 1) {
            unset($_SESSION["cart"][$product_id]);
            continue;
        }

        $stmt = $conn->prepare("
            SELECT quantity
            FROM products
            WHERE id = ?
        ");
        $stmt->execute([$product_id]);
        $available = $stmt->fetchColumn();

        if ($available === false || $available < 1) {
            unset($_SESSION["cart"][$product_id]);
        } else {
            $_SESSION["cart"][$product_id] = min(
                $quantity,
                (int)$available
            );
        }
    }

    $message = "Your cart has been updated.";
}

// Get current product details from the database
$cart_items = [];
$grand_total = 0;

if (!empty($_SESSION["cart"])) {

    $ids = array_keys($_SESSION["cart"]);
    $placeholders = implode(",", array_fill(0, count($ids), "?"));

    $stmt = $conn->prepare("
        SELECT id, product_name, category, price, quantity
        FROM products
        WHERE id IN ($placeholders)
    ");

    $stmt->execute($ids);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($products as $product) {

        $id = (int)$product["id"];
        $requested = (int)$_SESSION["cart"][$id];
        $available = (int)$product["quantity"];

        if ($available < 1) {
            unset($_SESSION["cart"][$id]);
            continue;
        }

        // Keep the cart quantity within available stock
        $cart_quantity = min($requested, $available);
        $_SESSION["cart"][$id] = $cart_quantity;

        $subtotal = $cart_quantity * (float)$product["price"];

        $product["cart_quantity"] = $cart_quantity;
        $product["subtotal"] = $subtotal;

        $grand_total += $subtotal;
        $cart_items[] = $product;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Shopping Cart | Stock Smart</title>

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
        }

        header {
            background: #176b3a;
            color: white;
            padding: 20px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        header a {
            color: white;
            text-decoration: none;
            margin-left: 18px;
            font-weight: bold;
        }

        .container {
            width: 90%;
            max-width: 1100px;
            margin: 40px auto;
        }

        h1 {
            color: #176b3a;
            margin-bottom: 10px;
        }

        .message {
            background: #e0f4e5;
            padding: 12px;
            border-radius: 6px;
            margin: 20px 0;
        }

        .cart-box {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
            margin-top: 25px;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
        }

        th, td {
            padding: 15px;
            border-bottom: 1px solid #e5eae5;
            text-align: left;
        }

        th {
            background: #eaf5ed;
            color: #176b3a;
        }

        input[type="number"] {
            width: 75px;
            padding: 9px;
            border: 1px solid #ccc;
            border-radius: 5px;
        }

        button, .btn {
            display: inline-block;
            padding: 10px 16px;
            border: none;
            border-radius: 6px;
            text-decoration: none;
            cursor: pointer;
            font-weight: bold;
            margin-top: 8px;
        }

        .update-btn {
            background: #176b3a;
            color: white;
        }

        .remove-btn {
            background: #dc3545;
            color: white;
        }

        .checkout-btn {
            background: #198754;
            color: white;
            padding: 13px 22px;
        }

        .continue-btn {
            background: #eaf5ed;
            color: #176b3a;
        }

        .total {
            text-align: right;
            margin-top: 25px;
            font-size: 22px;
            font-weight: bold;
            color: #176b3a;
        }

        .cart-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 20px;
        }

        .empty-cart {
            background: white;
            padding: 35px;
            border-radius: 10px;
            text-align: center;
            margin-top: 25px;
        }

        @media (max-width: 600px) {
            .container {
                width: 94%;
            }
        }
    </style>
</head>

<body>

<header>
    <h2>Stock Smart</h2>

    <nav>
        <a href="index.php">Home</a>
        <a href="shop.php">Continue Shopping</a>
    </nav>
</header>

<div class="container">

    <h1>Shopping Cart</h1>
    <p>Review your selected products before checkout.</p>

    <?php if ($message !== ""): ?>
        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($cart_items)): ?>

        <div class="cart-box">

            <form method="POST">

                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th>Unit Price</th>
                            <th>Quantity</th>
                            <th>Subtotal</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($cart_items as $item): ?>

                            <tr>
                                <td>
                                    <?php echo htmlspecialchars($item["product_name"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($item["category"]); ?>
                                </td>

                                <td>
                                    ₦<?php echo number_format($item["price"], 2); ?>
                                </td>

                                <td>
                                    <input
                                        type="number"
                                        name="quantities[<?php echo (int)$item["id"]; ?>]"
                                        value="<?php echo (int)$item["cart_quantity"]; ?>"
                                        min="1"
                                        max="<?php echo (int)$item["quantity"]; ?>"
                                    >
                                </td>

                                <td>
                                    ₦<?php echo number_format($item["subtotal"], 2); ?>
                                </td>

                                <td>
                                    <button
                                        type="submit"
                                        name="remove_product"
                                        value="<?php echo (int)$item["id"]; ?>"
                                        class="remove-btn"
                                        formnovalidate
                                    >
                                        Remove
                                    </button>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>
                </table>

                <div class="cart-actions">
                    <button
                        type="submit"
                        name="update_cart"
                        class="update-btn"
                    >
                        Update Cart
                    </button>

                    <a href="shop.php" class="btn continue-btn">
                        Continue Shopping
                    </a>
                </div>

            </form>

            <div class="total">
                Grand Total:
                ₦<?php echo number_format($grand_total, 2); ?>
            </div>

            <div style="text-align: right; margin-top: 20px;">
                <a href="checkout.php" class="btn checkout-btn">
                    Proceed to Checkout
                </a>
            </div>

        </div>

    <?php else: ?>

        <div class="empty-cart">
            <h2>Your cart is empty</h2>

            <p style="margin: 15px 0;">
                You have not added any products yet.
            </p>

            <a href="shop.php" class="btn checkout-btn">
                Browse Products
            </a>
        </div>

    <?php endif; ?>

</div>

</body>
</html>
