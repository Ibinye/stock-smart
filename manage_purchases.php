
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";
require_once "includes/activity_logger.php";

// Only Manager and Administrator can record purchases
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
if (empty($_SESSION["purchase_token"])) {
    $_SESSION["purchase_token"] = bin2hex(random_bytes(32));
}

// Get suppliers
$supplier_stmt = $conn->query("
    SELECT id, supplier_name, company_name
    FROM suppliers
    ORDER BY supplier_name ASC
");

$suppliers = $supplier_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get products
$product_stmt = $conn->query("
    SELECT id, product_name, price, cost_price, quantity
    FROM products
    ORDER BY product_name ASC
");

$products = $product_stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle purchase submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["token"] ?? "";

    if (
        empty($token) ||
        !hash_equals($_SESSION["purchase_token"], $token)
    ) {
        die("Invalid request. Please refresh the page.");
    }

    $supplier_id = filter_input(
        INPUT_POST,
        "supplier_id",
        FILTER_VALIDATE_INT
    );

    $purchase_date = trim($_POST["purchase_date"] ?? "");
    $product_ids = $_POST["product_id"] ?? [];
    $quantities = $_POST["quantity"] ?? [];
    $unit_costs = $_POST["unit_cost"] ?? [];
    $notes = trim($_POST["notes"] ?? "");

    try {

        if (!$supplier_id || $purchase_date === "") {
            throw new Exception("Please select a supplier and purchase date.");
        }

        // Validate date
        $date = DateTime::createFromFormat("Y-m-d", $purchase_date);

        if (!$date || $date->format("Y-m-d") !== $purchase_date) {
            throw new Exception("Please enter a valid purchase date.");
        }

        if ($purchase_date > date("Y-m-d")) {
            throw new Exception("Purchase date cannot be in the future.");
        }

        // Confirm supplier exists
        $supplier_check = $conn->prepare("
            SELECT id FROM suppliers WHERE id = ?
        ");

        $supplier_check->execute([$supplier_id]);

        if (!$supplier_check->fetchColumn()) {
            throw new Exception("Selected supplier does not exist.");
        }

        // Validate product rows
        if (
            !is_array($product_ids) ||
            !is_array($quantities) ||
            !is_array($unit_costs) ||
            count($product_ids) === 0 ||
            count($product_ids) !== count($quantities) ||
            count($product_ids) !== count($unit_costs) ||
            count($product_ids) > 50
        ) {
            throw new Exception("Please provide valid purchase items.");
        }

        $purchase_items = [];
        $total_kobo = 0;
        $seen_products = [];

        foreach ($product_ids as $index => $product_id_raw) {

            $product_id = filter_var(
                $product_id_raw,
                FILTER_VALIDATE_INT
            );

            $quantity = filter_var(
                $quantities[$index] ?? null,
                FILTER_VALIDATE_INT
            );

            $cost_raw = trim((string)($unit_costs[$index] ?? ""));

            if (
                !$product_id ||
                !$quantity ||
                $quantity < 1 ||
                $quantity > 1000000 ||
                !preg_match('/^\d{1,10}(\.\d{1,2})?$/', $cost_raw)
            ) {
                throw new Exception("One or more purchase items contain invalid information.");
            }

            if (isset($seen_products[$product_id])) {
                throw new Exception("Please select each product only once.");
            }

            $seen_products[$product_id] = true;

            $cost_parts = explode(".", $cost_raw);
            $whole = (int)$cost_parts[0];
            $fraction = isset($cost_parts[1])
                ? (int)str_pad($cost_parts[1], 2, "0")
                : 0;

            $unit_cost_kobo = ($whole * 100) + $fraction;

            if ($unit_cost_kobo <= 0) {
                throw new Exception("Purchase cost must be greater than zero.");
            }

            $subtotal_kobo = $unit_cost_kobo * $quantity;

            if ($subtotal_kobo > 999999999999) {
                throw new Exception("Purchase amount is too large.");
            }

            $total_kobo += $subtotal_kobo;

            if ($total_kobo > 999999999999) {
                throw new Exception("Total purchase amount is too large.");
            }

            $purchase_items[] = [
                "product_id" => $product_id,
                "quantity" => $quantity,
                "unit_cost_kobo" => $unit_cost_kobo,
                "subtotal_kobo" => $subtotal_kobo
            ];
        }

        if (empty($purchase_items)) {
            throw new Exception("Please add at least one product.");
        }

        // Convert kobo to naira for database storage
        $total_amount = $total_kobo / 100;

        // Generate purchase number
        $purchase_number = "PUR-" .
            date("Ymd") . "-" .
            strtoupper(bin2hex(random_bytes(4)));

        $conn->beginTransaction();

        // Lock selected product records
        $ids = array_column($purchase_items, "product_id");
        sort($ids);

        $placeholders = implode(",", array_fill(0, count($ids), "?"));

        $lock_stmt = $conn->prepare("
            SELECT id, product_name
            FROM products
            WHERE id IN ($placeholders)
            ORDER BY id ASC
            FOR UPDATE
        ");

        $lock_stmt->execute($ids);

        $product_records = $lock_stmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($product_records) !== count($purchase_items)) {
            throw new Exception("One or more selected products do not exist.");
        }

        $product_lookup = [];

        foreach ($product_records as $product) {
            $product_lookup[$product["id"]] = $product["product_name"];
        }

        // Create purchase record
        $purchase_stmt = $conn->prepare("
            INSERT INTO purchases (
                purchase_number,
                supplier_id,
                purchase_date,
                total_amount,
                amount_paid,
                balance,
                payment_status,
                purchase_status,
                recorded_by,
                notes
            )
            VALUES (?, ?, ?, ?, 0.00, ?, 'unpaid', 'pending', ?, ?)
        ");

        $purchase_stmt->execute([
            $purchase_number,
            $supplier_id,
            $purchase_date,
            $total_amount,
            $total_amount,
            (int)$_SESSION["user_id"],
            $notes !== "" ? $notes : null
        ]);

        $purchase_id = (int)$conn->lastInsertId();

        // Save individual purchase items
        $item_insert = $conn->prepare("
            INSERT INTO purchase_items (
                purchase_id,
                product_id,
                product_name,
                quantity,
                unit_cost,
                subtotal
            )
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        foreach ($purchase_items as $item) {

            $product_id = $item["product_id"];

            $item_insert->execute([
                $purchase_id,
                $product_id,
                $product_lookup[$product_id],
                $item["quantity"],
                $item["unit_cost_kobo"] / 100,
                $item["subtotal_kobo"] / 100
            ]);
        }

        $conn->commit();

        logActivity(
            $conn,
            "Supplier Purchase Recorded",
            "Purchase " . $purchase_number .
            " was recorded for ₦" .
            number_format($total_amount, 2) . "."
        );

        $_SESSION["purchase_token"] = bin2hex(random_bytes(32));

        header("Location: manage_purchases.php?success=1");
        exit;

    } catch (Throwable $e) {

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $message = $e instanceof PDOException
            ? "A database error occurred while recording the purchase. Please check your database structure."
            : $e->getMessage();

        $message_type = "error";
    }
}

if (isset($_GET["success"])) {
    $message = "Supplier purchase successfully recorded as pending.";
    $message_type = "success";
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Record Purchase | Stock Smart</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 25px;
            font-family: Arial, sans-serif;
            background: #f4f8f5;
            color: #26352b;
        }

        .container {
            max-width: 1100px;
            margin: auto;
        }

        h1, h2 {
            color: #176b3a;
        }

        .purchase-box {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.07);
            margin-top: 20px;
        }

        label {
            display: block;
            margin: 14px 0 7px;
            font-weight: bold;
        }

        input, select, textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 14px;
        }

        textarea {
            resize: vertical;
        }

        .item-row {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 12px;
            align-items: end;
            margin-bottom: 15px;
            padding: 15px;
            background: #f7faf7;
            border: 1px solid #e0e9e2;
            border-radius: 8px;
        }

        .remove-btn {
            background: #b42318;
            color: white;
            border: none;
            padding: 11px;
            border-radius: 5px;
            cursor: pointer;
        }

        .add-btn, .submit-btn, .back-btn {
            display: inline-block;
            background: #176b3a;
            color: white;
            padding: 11px 16px;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            cursor: pointer;
            margin-top: 12px;
        }

        .add-btn:hover, .submit-btn:hover, .back-btn:hover {
            background: #10532c;
        }

        .total-box {
            margin-top: 20px;
            padding: 18px;
            background: #edf6ef;
            border-radius: 8px;
            font-size: 20px;
            font-weight: bold;
            color: #176b3a;
        }

        .message {
            padding: 12px;
            border-radius: 5px;
            margin-top: 15px;
        }

        .success {
            background: #e8f5e9;
            color: #176b3a;
        }

        .error {
            background: #f8d7da;
            color: #842029;
        }

        .note {
            background: #fff3cd;
            color: #856404;
            padding: 12px;
            border-radius: 5px;
            margin-top: 15px;
        }

        @media(max-width: 700px) {
            body {
                padding: 12px;
            }

            .purchase-box {
                padding: 16px;
            }

            .item-row {
                grid-template-columns: 1fr;
            }
        }

    </style>

</head>

<body>

<div class="container">

    <h1>Record Supplier Purchase</h1>

    <p>
        Record products purchased from suppliers.
        Stock will not increase until the goods are confirmed as received.
    </p>

    <a href="manager_dashboard.php" class="back-btn">
        Back to Dashboard
    </a>

    <?php if ($message !== ""): ?>

        <div class="message <?= $message_type === "success" ? "success" : "error" ?>">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>

    <div class="purchase-box">

        <form method="POST">

            <input
                type="hidden"
                name="token"
                value="<?= htmlspecialchars($_SESSION["purchase_token"]) ?>"
            >

            <h2>Purchase Information</h2>

            <label>Select Supplier</label>

            <select name="supplier_id" required>

                <option value="">Choose supplier</option>

                <?php foreach ($suppliers as $supplier): ?>

                    <option value="<?= (int)$supplier["id"] ?>">
                        <?= htmlspecialchars($supplier["supplier_name"]) ?>
                        <?= $supplier["company_name"]
                            ? " - " . htmlspecialchars($supplier["company_name"])
                            : "" ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <label>Purchase Date</label>

            <input
                type="date"
                name="purchase_date"
                value="<?= date("Y-m-d") ?>"
                max="<?= date("Y-m-d") ?>"
                required
            >

            <h2>Products Purchased</h2>

            <div id="purchase-items">

                <div class="item-row">

                    <div>
                        <label>Product</label>

                        <select name="product_id[]" required>

                            <option value="">Choose product</option>

                            <?php foreach ($products as $product): ?>

                                <option value="<?= (int)$product["id"] ?>">
                                    <?= htmlspecialchars($product["product_name"]) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div>
                        <label>Quantity</label>

                        <input
                            type="number"
                            name="quantity[]"
                            min="1"
                            max="1000000"
                            value="1"
                            required
                        >
                    </div>

                    <div>
                        <label>Unit Purchase Cost (₦)</label>

                        <input
                            type="number"
                            name="unit_cost[]"
                            min="0.01"
                            step="0.01"
                            placeholder="Enter cost"
                            required
                        >
                    </div>

                    <div>
                        <button
                            type="button"
                            class="remove-btn"
                            onclick="removeItem(this)"
                            disabled
                        >
                            Remove
                        </button>
                    </div>

                </div>

            </div>

            <button type="button" class="add-btn" onclick="addItem()">
                + Add Another Product
            </button>

            <label>Purchase Notes (Optional)</label>

            <textarea
                name="notes"
                rows="3"
                placeholder="Additional purchase information"
            ></textarea>

            <div class="note">
                <strong>Important:</strong>
                Recording this purchase does not increase inventory.
                The Manager must confirm receipt of the goods first.
            </div>

            <button type="submit" class="submit-btn">
                Save Purchase
            </button>

        </form>

    </div>

</div>

<script>

const productOptions = <?= json_encode(
    array_map(function ($product) {
        return [
            "id" => (int)$product["id"],
            "name" => $product["product_name"]
        ];
    }, $products),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
) ?>;

function addItem() {

    const container = document.getElementById("purchase-items");

    if (container.children.length >= 50) {
        alert("You can add a maximum of 50 different products.");
        return;
    }

    const row = document.createElement("div");
    row.className = "item-row";

    const productDiv = document.createElement("div");
    const productLabel = document.createElement("label");
    productLabel.textContent = "Product";

    const select = document.createElement("select");
    select.name = "product_id[]";
    select.required = true;

    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = "Choose product";
    select.appendChild(placeholder);

    productOptions.forEach(function(product) {
        const option = document.createElement("option");
        option.value = product.id;
        option.textContent = product.name;
        select.appendChild(option);
    });

    productDiv.appendChild(productLabel);
    productDiv.appendChild(select);

    const quantityDiv = document.createElement("div");
    const quantityLabel = document.createElement("label");
    quantityLabel.textContent = "Quantity";

    const quantity = document.createElement("input");
    quantity.type = "number";
    quantity.name = "quantity[]";
    quantity.min = "1";
    quantity.max = "1000000";
    quantity.value = "1";
    quantity.required = true;

    quantityDiv.appendChild(quantityLabel);
    quantityDiv.appendChild(quantity);

    const costDiv = document.createElement("div");
    const costLabel = document.createElement("label");
    costLabel.textContent = "Unit Purchase Cost (₦)";

    const cost = document.createElement("input");
    cost.type = "number";
    cost.name = "unit_cost[]";
    cost.min = "0.01";
    cost.step = "0.01";
    cost.placeholder = "Enter cost";
    cost.required = true;

    costDiv.appendChild(costLabel);
    costDiv.appendChild(cost);

    const buttonDiv = document.createElement("div");
    const removeButton = document.createElement("button");

    removeButton.type = "button";
    removeButton.className = "remove-btn";
    removeButton.textContent = "Remove";
    removeButton.onclick = function() {
        removeItem(removeButton);
    };

    buttonDiv.appendChild(removeButton);

    row.appendChild(productDiv);
    row.appendChild(quantityDiv);
    row.appendChild(costDiv);
    row.appendChild(buttonDiv);

    container.appendChild(row);

    updateRemoveButtons();
}

function removeItem(button) {

    button.closest(".item-row").remove();
    updateRemoveButtons();
}

function updateRemoveButtons() {

    const rows = document.querySelectorAll(".item-row");

    rows.forEach(function(row) {
        const button = row.querySelector(".remove-btn");
        button.disabled = rows.length === 1;
    });
}

</script>

</body>
</html>
