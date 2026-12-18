
<?php
session_start();
require_once "config/db.php";

// Customers must have products in their cart
if (empty($_SESSION["cart"])) {
    header("Location: shop.php");
    exit;
}

// Get administrator discount settings
$settings_stmt = $conn->query("
    SELECT discount_enabled, discount_percent
    FROM store_settings
    WHERE id = 1
");

$settings = $settings_stmt->fetch(PDO::FETCH_ASSOC);

if (!$settings) {
    exit("Store settings could not be loaded.");
}

$discount_enabled = (int)$settings["discount_enabled"] === 1;
$discount_percent = $discount_enabled
    ? (float)$settings["discount_percent"]
    : 0;

// Get products in the cart
$cart_items = [];
$subtotal_kobo = 0;

$ids = array_keys($_SESSION["cart"]);
$placeholders = implode(",", array_fill(0, count($ids), "?"));

$stmt = $conn->prepare("
    SELECT id, product_name, category, price, quantity, vat_category
FROM products
WHERE id IN ($placeholders)
ORDER BY id ASC
");

$stmt->execute($ids);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate individual product subtotals
foreach ($products as $product) {

    $id = (int)$product["id"];
    $requested = (int)$_SESSION["cart"][$id];
    $available = (int)$product["quantity"];

    if ($available < 1) {
        unset($_SESSION["cart"][$id]);
        continue;
    }

    $cart_quantity = min($requested, $available);
    $_SESSION["cart"][$id] = $cart_quantity;

    $unit_price_kobo = (int)round(
        (float)$product["price"] * 100
    );

    $item_subtotal_kobo = $unit_price_kobo * $cart_quantity;

    $subtotal_kobo += $item_subtotal_kobo;

    $product["cart_quantity"] = $cart_quantity;
    $product["subtotal_kobo"] = $item_subtotal_kobo;

    $product["vat_category"] = in_array(
        $product["vat_category"],
        ["standard", "zero_rated", "exempt"],
        true
    ) ? $product["vat_category"] : "standard";

    $cart_items[] = $product;
}

if (empty($cart_items)) {
    header("Location: shop.php");
    exit;
}

// Calculate total discount in kobo
$discount_kobo = (int)round(
    $subtotal_kobo * $discount_percent / 100
);

// Allocate discount proportionally to each product
$allocated_discount = 0;
$vat_kobo = 0;
$last_index = count($cart_items) - 1;

foreach ($cart_items as $index => &$item) {

    if ($index === $last_index) {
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

    $taxable_amount_kobo =
        $item["subtotal_kobo"] - $item_discount;

    // Only standard-rated products attract 7.5% VAT
    if ($item["vat_category"] === "standard") {
        $item["vat_kobo"] = (int)round(
            $taxable_amount_kobo * 0.075
        );
    } else {
        $item["vat_kobo"] = 0;
    }

    $vat_kobo += $item["vat_kobo"];

    $item["final_kobo"] =
        $taxable_amount_kobo + $item["vat_kobo"];
}

unset($item);

// Calculate final amount
$total_kobo = $subtotal_kobo - $discount_kobo + $vat_kobo;

// Convert kobo to naira for display
$subtotal = $subtotal_kobo / 100;
$discount_amount = $discount_kobo / 100;
$vat_amount = $vat_kobo / 100;
$grand_total = $total_kobo / 100;

// Generate a CSRF token
if (empty($_SESSION["checkout_token"])) {
    $_SESSION["checkout_token"] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Checkout | Stock Smart</title>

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
        }

        header a {
            color: white;
            text-decoration: none;
            font-weight: bold;
        }

        .container {
            width: 90%;
            max-width: 1100px;
            margin: 40px auto;
        }

        h1, h2 {
            color: #176b3a;
        }

        h1 {
            margin-bottom: 10px;
        }

        .checkout-grid {
            display: grid;
            grid-template-columns: 1.2fr 0.8fr;
            gap: 25px;
            margin-top: 25px;
        }

        .checkout-box {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
        }

        .checkout-box h2 {
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            margin-bottom: 7px;
            font-weight: bold;
        }

        input, select, textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccd5ce;
            border-radius: 6px;
            font-size: 15px;
        }

        textarea {
            resize: vertical;
            min-height: 90px;
        }

        .order-item {
            padding: 15px 0;
            border-bottom: 1px solid #e5eae5;
        }

        .item-top {
            display: flex;
            justify-content: space-between;
            gap: 12px;
        }

        .item-details {
            color: #777;
            font-size: 13px;
            line-height: 1.7;
            margin-top: 7px;
        }

        .vat-label {
            display: inline-block;
            background: #eef5ef;
            color: #176b3a;
            padding: 4px 7px;
            border-radius: 4px;
            font-size: 11px;
            margin-top: 5px;
        }

        .summary-line {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 12px 0;
            border-bottom: 1px solid #e5eae5;
        }

        .discount-line {
            color: #198754;
        }

        .grand-total {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            font-size: 20px;
            font-weight: bold;
            color: #176b3a;
            margin-top: 18px;
        }

        .submit-btn {
            width: 100%;
            padding: 14px;
            border: none;
            background: #198754;
            color: white;
            border-radius: 6px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 20px;
        }

        .submit-btn:hover {
            background: #126b40;
        }

        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: #176b3a;
            text-decoration: none;
            font-weight: bold;
        }

        #address-group {
            display: none;
        }

        .payment-option {
            border: 1px solid #dce5dd;
            padding: 14px;
            border-radius: 7px;
            margin-bottom: 12px;
            cursor: pointer;
        }

        .payment-option:hover {
            border-color: #198754;
            background: #f5faf6;
        }

        .payment-option input {
            width: auto;
            margin-right: 8px;
        }

        .payment-option label {
            display: inline;
            cursor: pointer;
        }

        .payment-description {
            display: block;
            font-size: 12px;
            color: #777;
            margin: 7px 0 0 25px;
            line-height: 1.5;
        }

        .simulation-note {
            background: #eaf5ed;
            border-left: 4px solid #198754;
            padding: 12px;
            border-radius: 5px;
            font-size: 13px;
            color: #315b3e;
            line-height: 1.5;
            margin-bottom: 18px;
        }

        .tax-note {
            font-size: 12px;
            color: #777;
            line-height: 1.6;
            margin-top: 15px;
        }

        @media(max-width: 750px) {
            .checkout-grid {
                grid-template-columns: 1fr;
            }
        }

    </style>

</head>

<body>

<header>
    <h2>Stock Smart</h2>
    <a href="cart.php">Back to Cart</a>
</header>

<div class="container">

    <h1>Customer Checkout</h1>

    <p>Please provide your details to complete your order.</p>

    <div class="checkout-grid">

        <!-- CUSTOMER INFORMATION -->

        <div class="checkout-box">

            <h2>Customer Information</h2>

            <form action="place_order.php" method="POST">

                <input
                    type="hidden"
                    name="checkout_token"
                    value="<?php echo htmlspecialchars($_SESSION["checkout_token"]); ?>"
                >

                <div class="form-group">
                    <label for="customer_name">Full Name *</label>

                    <input
                        type="text"
                        id="customer_name"
                        name="customer_name"
                        maxlength="100"
                        required
                        placeholder="Enter your full name"
                    >
                </div>

                <div class="form-group">
                    <label for="customer_phone">Phone Number *</label>

                    <input
                        type="tel"
                        id="customer_phone"
                        name="customer_phone"
                        maxlength="30"
                        required
                        placeholder="Enter your phone number"
                    >
                </div>

                <div class="form-group">
                    <label for="customer_email">Email Address (Optional)</label>

                    <input
                        type="email"
                        id="customer_email"
                        name="customer_email"
                        maxlength="100"
                        placeholder="Enter your email address"
                    >
                </div>

                <div class="form-group">
                    <label for="delivery_method">Delivery Method *</label>

                    <select id="delivery_method" name="delivery_method" required>
                        <option value="">Select delivery method</option>
                        <option value="delivery">Home Delivery</option>
                        <option value="pickup">Store Pickup</option>
                    </select>
                </div>

                <div class="form-group" id="address-group">
                    <label for="delivery_address">Delivery Address *</label>

                    <textarea
                        id="delivery_address"
                        name="delivery_address"
                        maxlength="1000"
                        placeholder="Enter your delivery address"
                    ></textarea>
                </div>

                <h2>Payment Method</h2>

                <div class="simulation-note">
                    <i class="fa-solid fa-circle-info"></i>
                    This is a demonstration payment system.
                    No real money will be transferred.
                </div>

                <div class="form-group">

                    <div class="payment-option">
                        <input
                            type="radio"
                            id="bank_transfer"
                            name="payment_method"
                            value="bank_transfer"
                            required
                        >

                        <label for="bank_transfer">
                            Bank Transfer (Simulation)
                        </label>

                        <span class="payment-description">
                            Confirm a simulated bank transfer after placing your order.
                        </span>
                    </div>

                    <div class="payment-option">
                        <input
                            type="radio"
                            id="cash_on_delivery"
                            name="payment_method"
                            value="cash_on_delivery"
                        >

                        <label for="cash_on_delivery">
                            Cash on Delivery
                        </label>

                        <span class="payment-description">
                            Pay when your order is delivered.
                        </span>
                    </div>

                    <div class="payment-option">
                        <input
                            type="radio"
                            id="pay_on_pickup"
                            name="payment_method"
                            value="pay_on_pickup"
                        >

                        <label for="pay_on_pickup">
                            Pay on Pickup
                        </label>

                        <span class="payment-description">
                            Pay when collecting your order from the store.
                        </span>
                    </div>

                </div>

                <button type="submit" class="submit-btn">
                    Place My Order
                </button>

            </form>

            <a href="cart.php" class="back-link">
                ← Return to Shopping Cart
            </a>

        </div>

        <!-- ORDER SUMMARY -->

        <div class="checkout-box">

            <h2>Your Order Summary</h2>

            <?php foreach ($cart_items as $item): ?>

                <div class="order-item">

                    <div class="item-top">

                        <div>
                            <strong>
                                <?php echo htmlspecialchars($item["product_name"]); ?>
                            </strong>

                            <div class="item-details">
                                Quantity: <?php echo $item["cart_quantity"]; ?>

                                <br>

                                ₦<?php echo number_format(
                                    (float)$item["price"], 2
                                ); ?> each

                                <br>

                                <?php
                                $vat_labels = [
                                    "standard" => "Standard VAT (7.5%)",
                                    "zero_rated" => "Zero-rated VAT (0%)",
                                    "exempt" => "VAT exempt"
                                ];
                                ?>

                                <?php echo htmlspecialchars(
                                    $vat_labels[$item["vat_category"]]
                                ); ?>
                            </div>
                        </div>

                        <strong>
                            ₦<?php echo number_format(
                                $item["subtotal_kobo"] / 100, 2
                            ); ?>
                        </strong>

                    </div>

                    <?php if ($item["discount_kobo"] > 0): ?>
                        <div class="item-details discount-line">
                            Discount:
                            -₦<?php echo number_format(
                                $item["discount_kobo"] / 100, 2
                            ); ?>
                        </div>
                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

            <div class="summary-line">
                <span>Subtotal</span>
                <strong>
                    ₦<?php echo number_format($subtotal, 2); ?>
                </strong>
            </div>

            <?php if ($discount_enabled && $discount_percent > 0): ?>

                <div class="summary-line discount-line">
                    <span>
                        Discount (<?php echo number_format($discount_percent, 2); ?>%)
                    </span>

                    <strong>
                        -₦<?php echo number_format($discount_amount, 2); ?>
                    </strong>
                </div>

            <?php endif; ?>

            <div class="summary-line">
                <span>VAT</span>

                <strong>
                    ₦<?php echo number_format($vat_amount, 2); ?>
                </strong>
            </div>

            <div class="grand-total">
                <span>Total to Pay</span>

                <span>
                    ₦<?php echo number_format($grand_total, 2); ?>
                </span>
            </div>

            <p class="tax-note">
                VAT is calculated according to the VAT category assigned
                to each product. Applicable discount is deducted before
                VAT calculation.
            </p>

        </div>

    </div>

</div>

<script>

    const deliveryMethod = document.getElementById("delivery_method");
    const addressGroup = document.getElementById("address-group");
    const deliveryAddress = document.getElementById("delivery_address");

    deliveryMethod.addEventListener("change", function () {

        if (this.value === "delivery") {
            addressGroup.style.display = "block";
            deliveryAddress.required = true;
        } else {
            addressGroup.style.display = "none";
            deliveryAddress.required = false;
            deliveryAddress.value = "";
        }

    });

</script>

<link rel="stylesheet"
href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

</body>
</html>
