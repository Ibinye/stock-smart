
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only sales representatives can record sales
if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "sales_representative"
) {
    header("Location: login.php");
    exit;
}

$message = "";
$message_type = "";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// Get available products
$stmt = $conn->query("
    SELECT id, product_name, category, quantity, price
    FROM products
    WHERE quantity > 0
    ORDER BY product_name ASC
");

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Process the sale
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $message = "Invalid request. Please refresh the page.";
        $message_type = "error";

    } else {

        $product_ids = $_POST["product_id"] ?? [];
        $quantities = $_POST["quantity"] ?? [];

        if (
            !is_array($product_ids) ||
            !is_array($quantities) ||
            count($product_ids) === 0 ||
            count($product_ids) !== count($quantities) ||
            count($product_ids) > 50
        ) {
            $message = "Please enter a valid list of products.";
            $message_type = "error";

        } else {

            $items = [];
            $seen_products = [];
            $valid = true;

            foreach ($product_ids as $index => $raw_id) {

                $product_id = filter_var(
                    $raw_id,
                    FILTER_VALIDATE_INT
                );

                $quantity = filter_var(
                    $quantities[$index] ?? null,
                    FILTER_VALIDATE_INT
                );

                if (
                    !$product_id ||
                    !$quantity ||
                    $quantity < 1 ||
                    isset($seen_products[$product_id])
                ) {
                    $valid = false;
                    break;
                }

                $seen_products[$product_id] = true;

                $items[] = [
                    "product_id" => $product_id,
                    "quantity" => $quantity
                ];
            }

            if (!$valid) {
                $message = "Please select valid products and quantities. "
                    . "Do not add the same product twice.";
                $message_type = "error";

            } else {

                try {

                    $conn->beginTransaction();

                    // Generate one receipt number for this purchase
                    $receipt_number = "SS-" . date("Ymd") . "-"
                        . strtoupper(bin2hex(random_bytes(4)));

                    $grand_total = 0;

                    // Check and lock each product before recording the sale
                    $product_query = $conn->prepare("
                        SELECT id, product_name, quantity, price
                        FROM products
                        WHERE id = :id
                        FOR UPDATE
                    ");

                    $insert_sale = $conn->prepare("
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
                            :quantity,
                            :unit_price,
                            :total_amount,
                            :receipt_number
                        )
                    ");

                    $update_stock = $conn->prepare("
                        UPDATE products
                        SET quantity = quantity - :quantity
                        WHERE id = :id
                    ");

                    foreach ($items as $item) {

                        $product_query->execute([
                            ":id" => $item["product_id"]
                        ]);

                        $product = $product_query->fetch(PDO::FETCH_ASSOC);

                        if (!$product) {
                            throw new Exception("A selected product was not found.");
                        }

                        if ($item["quantity"] > (int)$product["quantity"]) {
                            throw new Exception(
                                "Not enough stock for "
                                . $product["product_name"]
                                . ". Available quantity: "
                                . $product["quantity"]
                            );
                        }

                        $unit_price = (float)$product["price"];
                        $line_total = round(
                            $unit_price * $item["quantity"],
                            2
                        );

                        // Record this product under the same receipt number
                        $insert_sale->execute([
                            ":product_id" => $product["id"],
                            ":user_id" => $_SESSION["user_id"],
                            ":quantity" => $item["quantity"],
                            ":unit_price" => $unit_price,
                            ":total_amount" => $line_total,
                            ":receipt_number" => $receipt_number
                        ]);

                        // Reduce the available stock
                        $update_stock->execute([
                            ":quantity" => $item["quantity"],
                            ":id" => $product["id"]
                        ]);

                        $grand_total += $line_total;
                    }

                    $conn->commit();

                    // Redirect to the combined receipt
                    header(
                        "Location: receipt.php?number="
                        . urlencode($receipt_number)
                    );
                    exit;

                } catch (Throwable $e) {

                    if ($conn->inTransaction()) {
                        $conn->rollBack();
                    }

                    error_log($e->getMessage());

                    $message = $e instanceof PDOException
                        ? "The sale could not be saved. Please try again."
                        : $e->getMessage();

                    $message_type = "error";
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Record Sale | Stock Smart</title>

    <link rel="stylesheet" href="css/dashboard.css">

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        body {
            background: #f4f8f5;
            font-family: Arial, sans-serif;
        }

        .sale-container {
            max-width: 950px;
            margin: 35px auto;
            padding: 25px;
        }

        .sale-container h1 {
            color: #176b3a;
            margin-bottom: 10px;
        }

        .sale-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            margin-top: 25px;
        }

        .product-row {
            display: grid;
            grid-template-columns: 2fr 1fr auto;
            gap: 12px;
            align-items: end;
            padding: 15px;
            background: #f7faf8;
            border: 1px solid #e1ebe4;
            border-radius: 9px;
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #333;
        }

        .form-group select,
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 7px;
            box-sizing: border-box;
            font-size: 14px;
        }

        .line-total {
            margin-top: 10px;
            color: #176b3a;
            font-weight: bold;
        }

        .remove-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 12px;
            border-radius: 7px;
            cursor: pointer;
        }

        .add-btn {
            background: #eaf5ee;
            color: #176b3a;
            border: none;
            padding: 12px 16px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: bold;
        }

        .total-box {
            background: #eaf5ee;
            padding: 20px;
            border-radius: 9px;
            margin-top: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .total-box h2 {
            color: #176b3a;
            margin: 0;
        }

        .submit-btn {
            width: 100%;
            background: #198754;
            color: white;
            border: none;
            padding: 15px;
            margin-top: 20px;
            border-radius: 7px;
            font-size: 16px;
            cursor: pointer;
        }

        .submit-btn:hover {
            background: #146c43;
        }

        .message {
            padding: 14px;
            border-radius: 7px;
            margin-top: 15px;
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
            margin-top: 20px;
            color: #176b3a;
            text-decoration: none;
            font-weight: bold;
        }

        @media(max-width: 650px) {
            .product-row {
                grid-template-columns: 1fr;
            }

            .sale-container {
                padding: 15px;
            }
        }
    </style>
</head>

<body>

<div class="sale-container">

    <h1>
        <i class="fa-solid fa-cart-shopping"></i>
        Record New Sale
    </h1>

    <p>
        Add all the products purchased by one customer below.
        Each purchase will receive one combined receipt.
    </p>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if (count($products) > 0): ?>

        <div class="sale-card">

            <form method="POST" action="record_sale.php" id="saleForm">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                >

                <h2>Customer's Purchased Products</h2>

                <div id="productRows"></div>

                <button type="button" class="add-btn" id="addProduct">
                    <i class="fa-solid fa-plus"></i>
                    Add Another Product
                </button>

                <div class="total-box">
                    <strong>Grand Total:</strong>
                    <h2 id="grandTotal">₦0.00</h2>
                </div>

                <button type="submit" class="submit-btn">
                    <i class="fa-solid fa-check"></i>
                    Complete Sale and Generate Receipt
                </button>

            </form>

        </div>

    <?php else: ?>

        <div class="sale-card">
            <p>No products are currently available for sale.</p>
        </div>

    <?php endif; ?>

    <a href="sales_dashboard.php" class="back-btn">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Dashboard
    </a>

</div>

<?php if (count($products) > 0): ?>

<script>
const products = <?php echo json_encode($products); ?>;

const productRows = document.getElementById("productRows");
const addProductButton = document.getElementById("addProduct");
const grandTotalDisplay = document.getElementById("grandTotal");

function formatMoney(amount) {
    return "₦" + amount.toLocaleString("en-NG", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

function updateTotal() {
    let grandTotal = 0;

    document.querySelectorAll(".product-row").forEach(row => {
        const select = row.querySelector(".product-select");
        const quantityInput = row.querySelector(".quantity-input");
        const selectedProduct = products.find(
            product => product.id == select.value
        );

        let lineTotal = 0;

        if (selectedProduct) {
            const quantity = Number(quantityInput.value) || 0;
            lineTotal = Number(selectedProduct.price) * quantity;
        }

        row.querySelector(".line-total").textContent =
            "Subtotal: " + formatMoney(lineTotal);

        grandTotal += lineTotal;
    });

    grandTotalDisplay.textContent = formatMoney(grandTotal);
}

function addProductRow() {
    const row = document.createElement("div");
    row.className = "product-row";

    const options = products.map(product => `
        <option value="${product.id}">
            ${escapeHTML(product.product_name)}
            (${escapeHTML(product.category)})
            - ${formatMoney(Number(product.price))}
            | Available: ${product.quantity}
        </option>
    `).join("");

    row.innerHTML = `
        <div class="form-group">
            <label>Select Product</label>
            <select name="product_id[]" class="product-select" required>
                <option value="">Choose a product</option>
                ${options}
            </select>
            <div class="line-total">Subtotal: ₦0.00</div>
        </div>

        <div class="form-group">
            <label>Quantity</label>
            <input
                type="number"
                name="quantity[]"
                class="quantity-input"
                min="1"
                step="1"
                placeholder="Enter quantity"
                required
            >
        </div>

        <button type="button" class="remove-btn" title="Remove product">
            <i class="fa-solid fa-trash"></i>
            Remove
        </button>
    `;

    row.querySelector(".product-select").addEventListener(
        "change",
        updateTotal
    );

    row.querySelector(".quantity-input").addEventListener(
        "input",
        updateTotal
    );

    row.querySelector(".remove-btn").addEventListener("click", () => {
        row.remove();
        updateTotal();
    });

    productRows.appendChild(row);
    updateTotal();
}

function escapeHTML(value) {
    return String(value).replace(/[&<>"']/g, character => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#039;"
    })[character]);
}

addProductButton.addEventListener("click", addProductRow);

addProductRow();

document.getElementById("saleForm").addEventListener("submit", event => {
    if (productRows.children.length === 0) {
        event.preventDefault();
        alert("Please add at least one product.");
    }
});
</script>

<?php endif; ?>

</body>
</html>
