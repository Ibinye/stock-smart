
<?php
session_start();
require_once "config/db.php";

// Only accept checkout form submissions
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: shop.php");
    exit;
}

// Confirm that the cart is not empty
if (empty($_SESSION["cart"])) {
    header("Location: shop.php");
    exit;
}

// Verify checkout security token
$submitted_token = $_POST["checkout_token"] ?? "";
$session_token = $_SESSION["checkout_token"] ?? "";

if (
    !is_string($submitted_token) ||
    !is_string($session_token) ||
    $session_token === "" ||
    !hash_equals($session_token, $submitted_token)
) {
    exit("Invalid checkout request. Please return to your cart and try again.");
}

// Collect customer information
$customer_name = trim($_POST["customer_name"] ?? "");
$customer_phone = trim($_POST["customer_phone"] ?? "");
$customer_email = trim($_POST["customer_email"] ?? "");
$delivery_method = $_POST["delivery_method"] ?? "";
$delivery_address = trim($_POST["delivery_address"] ?? "");
$payment_method = $_POST["payment_method"] ?? "";

// Validate customer information
if (
    $customer_name === "" ||
    strlen($customer_name) > 150 ||
    $customer_phone === "" ||
    strlen($customer_phone) > 30
) {
    exit("Please provide a valid name and phone number.");
}

if (
    $customer_email !== "" &&
    (
        !filter_var($customer_email, FILTER_VALIDATE_EMAIL) ||
        strlen($customer_email) > 100
    )
) {
    exit("Please provide a valid email address.");
}

// Validate delivery method
if (!in_array($delivery_method, ["delivery", "pickup"], true)) {
    exit("Please select a valid delivery method.");
}

// Validate payment method
$allowed_payment_methods = [
    "bank_transfer",
    "cash_on_delivery",
    "pay_on_pickup"
];

if (!in_array($payment_method, $allowed_payment_methods, true)) {
    exit("Please select a valid payment method.");
}

// Check that payment method matches delivery method
if (
    $payment_method === "cash_on_delivery" &&
    $delivery_method !== "delivery"
) {
    exit("Cash on Delivery is only available for delivery orders.");
}

if (
    $payment_method === "pay_on_pickup" &&
    $delivery_method !== "pickup"
) {
    exit("Pay on Pickup is only available for pickup orders.");
}

// Validate delivery address
if (
    $delivery_method === "delivery" &&
    $delivery_address === ""
) {
    exit("Please provide your delivery address.");
}

if (strlen($delivery_address) > 1000) {
    exit("Your delivery address is too long.");
}

// Validate cart product IDs and quantities
$cart = $_SESSION["cart"];
$product_ids = [];

foreach ($cart as $id => $quantity) {

    $product_id = filter_var($id, FILTER_VALIDATE_INT);
    $quantity = filter_var($quantity, FILTER_VALIDATE_INT);

    if (
        !$product_id ||
        $quantity === false ||
        $quantity < 1
    ) {
        exit("Your cart contains invalid product information.");
    }

    $product_ids[] = $product_id;
}

// Lock products in a consistent order
sort($product_ids, SORT_NUMERIC);

try {

    $conn->beginTransaction();

    // Get administrator discount settings
    $settings_stmt = $conn->prepare("
        SELECT discount_enabled, discount_percent
        FROM store_settings
        WHERE id = 1
        FOR UPDATE
    ");

    $settings_stmt->execute();
    $settings = $settings_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$settings) {
        throw new Exception("Store discount settings could not be found.");
    }

    $discount_enabled = (int)$settings["discount_enabled"] === 1;
    $discount_percent = $discount_enabled
        ? (float)$settings["discount_percent"]
        : 0;

    if ($discount_percent < 0 || $discount_percent > 100) {
        throw new Exception("The store discount setting is invalid.");
    }

    // VAT rate
    $vat_rate = 0.075;

    $ordered_products = [];
    $subtotal_kobo = 0;

    // Check product availability and lock product rows
    foreach ($product_ids as $product_id) {

        $stmt = $conn->prepare("
            SELECT
                id,
                product_name,
                price,
                quantity,
                vat_category
            FROM products
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->execute([$product_id]);

        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            throw new Exception(
                "A product in your cart is no longer available."
            );
        }

        $ordered_quantity = (int)$cart[$product_id];
        $available_quantity = (int)$product["quantity"];

        if ($ordered_quantity > $available_quantity) {
            throw new Exception(
                $product["product_name"] .
                " does not have enough stock. Please update your cart."
            );
        }

        // Validate VAT category
        $vat_category = $product["vat_category"];

        if (!in_array(
            $vat_category,
            ["standard", "zero_rated", "exempt"],
            true
        )) {
            throw new Exception(
                "Invalid VAT category for " .
                $product["product_name"] . "."
            );
        }

        // Calculate prices in kobo
        $unit_price_kobo = (int)round(
            (float)$product["price"] * 100
        );

        $item_subtotal_kobo = $unit_price_kobo * $ordered_quantity;

        $subtotal_kobo += $item_subtotal_kobo;

        $ordered_products[] = [
            "id" => $product_id,
            "name" => $product["product_name"],
            "quantity" => $ordered_quantity,
            "unit_price" => number_format(
                $unit_price_kobo / 100,
                2,
                ".",
                ""
            ),
            "subtotal_kobo" => $item_subtotal_kobo,
            "vat_category" => $vat_category
        ];
    }

    if ($subtotal_kobo <= 0) {
        throw new Exception("Your order total is invalid.");
    }

    // Calculate total discount in kobo
    $discount_kobo = (int)round(
        $subtotal_kobo * $discount_percent / 100
    );

    // Allocate discount proportionally to each product
    $allocated_discount = 0;
    $vat_kobo = 0;

    $last_index = count($ordered_products) - 1;

    foreach ($ordered_products as $index => &$item) {

        if ($index === $last_index) {

            // Assign remaining kobo to the final item
            $item_discount = $discount_kobo - $allocated_discount;

        } else {

            $item_discount = (int)floor(
                $discount_kobo *
                $item["subtotal_kobo"] /
                $subtotal_kobo
            );
        }

        $allocated_discount += $item_discount;

        $item["discount_kobo"] = $item_discount;

        // Discount is deducted before VAT
        $taxable_amount_kobo =
            $item["subtotal_kobo"] - $item_discount;

        // Only standard-rated products attract VAT
        if ($item["vat_category"] === "standard") {

            $item_vat = (int)round(
                $taxable_amount_kobo * $vat_rate
            );

        } else {

            $item_vat = 0;
        }

        $item["vat_kobo"] = $item_vat;

        $item["final_kobo"] =
            $taxable_amount_kobo + $item_vat;

        $vat_kobo += $item_vat;
    }

    unset($item);

    // Calculate final order amount
    $total_kobo = $subtotal_kobo - $discount_kobo + $vat_kobo;

    $subtotal_amount = number_format(
        $subtotal_kobo / 100,
        2,
        ".",
        ""
    );

    $discount_amount = number_format(
        $discount_kobo / 100,
        2,
        ".",
        ""
    );

    $vat_amount = number_format(
        $vat_kobo / 100,
        2,
        ".",
        ""
    );

    $grand_total = number_format(
        $total_kobo / 100,
        2,
        ".",
        ""
    );

    // Generate a unique order number
    $order_number = "SS-" .
        date("Ymd") . "-" .
        strtoupper(bin2hex(random_bytes(4)));

    // Save the order with its VAT and discount breakdown
    $stmt = $conn->prepare("
        INSERT INTO orders (
            order_number,
            customer_name,
            customer_email,
            customer_phone,
            delivery_method,
            delivery_address,
            subtotal_amount,
            discount_percent,
            discount_amount,
            vat_amount,
            total_amount,
            order_status,
            payment_method,
            payment_status
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, 'pending')
    ");

    $stmt->execute([
        $order_number,
        $customer_name,
        $customer_email !== "" ? $customer_email : null,
        $customer_phone,
        $delivery_method,
        $delivery_method === "delivery" ? $delivery_address : null,
        $subtotal_amount,
        $discount_percent,
        $discount_amount,
        $vat_amount,
        $grand_total,
        $payment_method
    ]);

    $order_id = $conn->lastInsertId();

    // Save individual order products and their VAT details
    $item_stmt = $conn->prepare("
        INSERT INTO order_items (
            order_id,
            product_id,
            product_name,
            quantity,
            unit_price,
            subtotal,
            vat_category,
            discount_amount,
            vat_amount
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    foreach ($ordered_products as $item) {

        $item_stmt->execute([
            $order_id,
            $item["id"],
            $item["name"],
            $item["quantity"],
            $item["unit_price"],
            number_format(
                $item["subtotal_kobo"] / 100,
                2,
                ".",
                ""
            ),
            $item["vat_category"],
            number_format(
                $item["discount_kobo"] / 100,
                2,
                ".",
                ""
            ),
            number_format(
                $item["vat_kobo"] / 100,
                2,
                ".",
                ""
            )
        ]);
    }

    // IMPORTANT:
    // Stock is NOT deducted here.
    // The Cashier deducts stock after payment confirmation.

    $conn->commit();

    // Empty cart after successful order placement
    $_SESSION["cart"] = [];
    unset($_SESSION["checkout_token"]);

    // Redirect to order confirmation
    header(
        "Location: order_confirmation.php?number=" .
        urlencode($order_number)
    );

    exit;

} catch (Exception $e) {

    if ($conn->inTransaction()) {
        $conn->rollBack();
    }

    $error_message = $e instanceof PDOException
        ? "A database error occurred while placing your order. Please try again."
        : $e->getMessage();

    echo "<!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        <title>Order Error | Stock Smart</title>
        <style>
            body {
                font-family: Arial, sans-serif;
                background: #f4f8f4;
                text-align: center;
                padding: 60px 20px;
            }
            .box {
                background: white;
                max-width: 500px;
                margin: auto;
                padding: 30px;
                border-radius: 10px;
            }
            h2 { color: #176b3a; }
            p { margin: 20px 0; }
            a {
                display: inline-block;
                background: #176b3a;
                color: white;
                padding: 12px 20px;
                border-radius: 6px;
                text-decoration: none;
            }
        </style>
    </head>
    <body>
        <div class='box'>
            <h2>Unable to Place Order</h2>
            <p>" . htmlspecialchars($error_message, ENT_QUOTES, "UTF-8") . "</p>
            <a href='cart.php'>Return to Cart</a>
        </div>
    </body>
    </html>";

    exit;
}
?>
