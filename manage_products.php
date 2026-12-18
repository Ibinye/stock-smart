
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";
require_once "includes/activity_logger.php";

// Only administrators and managers can manage products
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"], ["administrator", "manager"])
) {
    header("Location: login.php");
    exit;
}

$message = "";
$message_type = "";

// Generate CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// DELETE PRODUCT
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["delete_product"])
) {
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        die("Invalid request. Please refresh the page.");
    }

    $product_id = filter_input(INPUT_POST, "product_id", FILTER_VALIDATE_INT);

    if ($product_id) {
        try {
            // Get product name before deletion
            $name_stmt = $conn->prepare("
                SELECT product_name
                FROM products
                WHERE id = ?
            ");
            $name_stmt->execute([$product_id]);
            $product_name = $name_stmt->fetchColumn();

            $stmt = $conn->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$product_id]);

            if ($stmt->rowCount() > 0) {

                // Record successful deletion
                logActivity(
                    $conn,
                    "Product Deleted",
                    "Deleted product: " . $product_name .
                    " (Product ID: " . $product_id . ")."
                );

                $message = "Product deleted successfully.";
                $message_type = "success";

            } else {
                $message = "Product was not found.";
                $message_type = "error";
            }

        } catch (PDOException $e) {
            $message = "Unable to delete this product. It may have related sales records or stock movement history.";
            $message_type = "error";
        }
    }
}

// UPDATE PRODUCT AND RECORD STOCK MOVEMENT
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["update_product"])
) {
    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        die("Invalid request. Please refresh the page.");
    }

    $product_id = filter_input(INPUT_POST, "product_id", FILTER_VALIDATE_INT);
    $product_name = trim($_POST["product_name"] ?? "");
    $category = trim($_POST["category"] ?? "");
    $quantity = $_POST["quantity"] ?? "";
    $price = $_POST["price"] ?? "";
    $low_stock_level = $_POST["low_stock_level"] ?? "";

    if (
        !$product_id ||
        $product_name === "" ||
        $category === "" ||
        $quantity === "" ||
        $price === "" ||
        $low_stock_level === ""
    ) {
        $message = "Please complete all fields.";
        $message_type = "error";

    } elseif (
        !ctype_digit((string)$quantity) ||
        !ctype_digit((string)$low_stock_level) ||
        !is_numeric($price) ||
        (float)$price < 0 ||
        (int)$low_stock_level < 0
    ) {
        $message = "Please enter valid quantity, price and alert level.";
        $message_type = "error";

    } else {
        try {
            // Start transaction
            $conn->beginTransaction();

            // Lock product row and get its previous quantity
            $stmt = $conn->prepare("
                SELECT quantity
                FROM products
                WHERE id = ?
                FOR UPDATE
            ");
            $stmt->execute([$product_id]);

            $existing_product = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$existing_product) {
                throw new Exception("Product was not found.");
            }

            $previous_stock = (int)$existing_product["quantity"];
            $new_stock = (int)$quantity;

            // Update product information
            $stmt = $conn->prepare("
                UPDATE products
                SET product_name = ?,
                    category = ?,
                    quantity = ?,
                    price = ?,
                    low_stock_level = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $product_name,
                $category,
                $new_stock,
                (float)$price,
                (int)$low_stock_level,
                $product_id
            ]);

            // Record movement only if quantity changed
            if ($new_stock !== $previous_stock) {

                $difference = abs($new_stock - $previous_stock);

                if ($new_stock > $previous_stock) {
                    $movement_type = "stock_added";
                    $notes = "Stock increased while editing product.";
                } else {
                    $movement_type = "stock_removed";
                    $notes = "Stock reduced while editing product.";
                }

                $movement_stmt = $conn->prepare("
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

                $movement_stmt->execute([
                    $product_id,
                    $_SESSION["user_id"],
                    $movement_type,
                    $difference,
                    $previous_stock,
                    $new_stock,
                    $notes
                ]);
            }

            // Commit product update and movement record together
            $conn->commit();

            // Record successful product update
            logActivity(
                $conn,
                "Product Updated",
                "Updated product: " . $product_name .
                " (Product ID: " . $product_id . ")." .
                " Category: " . $category .
                ". Previous stock: " . $previous_stock .
                ". New stock: " . $new_stock .
                ". Price: ₦" . number_format((float)$price, 2) . "."
            );

            $message = "Product updated successfully.";

            if ($new_stock > $previous_stock) {
                $message .= " Stock increased by " .
                    ($new_stock - $previous_stock) . " units.";
            } elseif ($new_stock < $previous_stock) {
                $message .= " Stock reduced by " .
                    ($previous_stock - $new_stock) . " units.";
            }

            $message_type = "success";

        } catch (Exception $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $message = "Unable to update product. Please try again.";
            $message_type = "error";
        }
    }
}

// GET SEARCH TERM
$search = trim($_GET["search"] ?? "");

// FETCH PRODUCTS
if ($search !== "") {
    $stmt = $conn->prepare("
        SELECT * FROM products
        WHERE product_name LIKE ? OR category LIKE ?
        ORDER BY id DESC
    ");

    $term = "%" . $search . "%";
    $stmt->execute([$term, $term]);

} else {
    $stmt = $conn->query("
        SELECT * FROM products
        ORDER BY id DESC
    ");
}

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// GET PRODUCT FOR EDITING
$edit_product = null;

if (isset($_GET["edit"])) {
    $edit_id = filter_input(INPUT_GET, "edit", FILTER_VALIDATE_INT);

    if ($edit_id) {
        $stmt = $conn->prepare("SELECT * FROM products WHERE id = ?");
        $stmt->execute([$edit_id]);
        $edit_product = $stmt->fetch(PDO::FETCH_ASSOC);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Products | Stock Smart</title>

    <link rel="stylesheet" href="css/dashboard.css">

    <style>
        .content-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            margin-bottom: 25px;
        }

        .content-card h2 {
            color: #176b3a;
            margin-bottom: 20px;
        }

        .message {
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .success {
            background: #d1e7dd;
            color: #0f5132;
        }

        .error {
            background: #f8d7da;
            color: #842029;
        }

        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .search-form input {
            flex: 1;
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 7px;
        }

        .search-form button,
        .save-btn {
            background: #198754;
            color: white;
            border: none;
            padding: 11px 18px;
            border-radius: 6px;
            cursor: pointer;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th, td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        th {
            background: #f0f8f2;
            color: #176b3a;
        }

        .status {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .in-stock {
            background: #d1e7dd;
            color: #0f5132;
        }

        .low-stock {
            background: #fff3cd;
            color: #856404;
        }

        .out-stock {
            background: #f8d7da;
            color: #842029;
        }

        .action-link {
            color: #198754;
            text-decoration: none;
            font-weight: bold;
            margin-right: 10px;
        }

        .delete-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 7px 10px;
            border-radius: 5px;
            cursor: pointer;
        }

        .edit-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .edit-grid label {
            display: block;
            margin-bottom: 7px;
            font-weight: 600;
        }

        .edit-grid input {
            width: 100%;
            padding: 11px;
            border: 1px solid #ddd;
            border-radius: 6px;
            box-sizing: border-box;
        }

        .edit-grid .full-width {
            grid-column: 1 / -1;
        }

        @media(max-width: 600px) {
            .edit-grid {
                grid-template-columns: 1fr;
            }

            .edit-grid .full-width {
                grid-column: auto;
            }
        }
    </style>
</head>

<body>

<div class="dashboard-container">

    <main class="main-content">

        <div class="topbar">
            <h1>Manage Products</h1>
            <span>
                Welcome, <?php echo htmlspecialchars($_SESSION["full_name"]); ?>
            </span>
        </div>

        <div style="display:flex; justify-content:flex-end; padding:20px 25px;">
            <a href="<?php
                echo $_SESSION["role"] === "administrator"
                    ? "admin_dashboard.php"
                    : "manager_dashboard.php";
            ?>"
               style="display:inline-block;
                      background:#198754;
                      color:white;
                      padding:8px 14px;
                      border-radius:6px;
                      text-decoration:none;
                      font-size:13px;
                      font-weight:600;">
                ← Back to Dashboard
            </a>
        </div>

        <?php if ($message !== ""): ?>
            <div class="message <?php echo $message_type; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if ($edit_product): ?>

            <div class="content-card">
                <h2>Edit Product</h2>

                <form method="POST">

                    <input type="hidden" name="product_id"
                        value="<?php echo (int)$edit_product["id"]; ?>">

                    <input type="hidden" name="csrf_token"
                        value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                    <div class="edit-grid">

                        <div class="full-width">
                            <label>Product Name</label>
                            <input type="text" name="product_name"
                                maxlength="150"
                                value="<?php echo htmlspecialchars($edit_product["product_name"]); ?>"
                                required>
                        </div>

                        <div>
                            <label>Category</label>
                            <input type="text" name="category"
                                maxlength="100"
                                value="<?php echo htmlspecialchars($edit_product["category"]); ?>"
                                required>
                        </div>

                        <div>
                            <label>Quantity</label>
                            <input type="number" name="quantity" min="0"
                                value="<?php echo (int)$edit_product["quantity"]; ?>"
                                required>
                        </div>

                        <div>
                            <label>Price (₦)</label>
                            <input type="number" name="price" min="0" step="0.01"
                                value="<?php echo htmlspecialchars($edit_product["price"]); ?>"
                                required>
                        </div>

                        <div>
                            <label>Low Stock Level</label>
                            <input type="number" name="low_stock_level" min="0"
                                value="<?php echo (int)$edit_product["low_stock_level"]; ?>"
                                required>
                        </div>

                    </div>

                    <br>

                    <button type="submit" name="update_product" class="save-btn">
                        Save Changes
                    </button>

                    <a href="manage_products.php" class="action-link">
                        Cancel
                    </a>

                </form>
            </div>

        <?php elseif (isset($_GET["edit"])): ?>

            <div class="content-card">
                <p>Product not found.</p>
            </div>

        <?php endif; ?>

        <div class="content-card">

            <h2>Product Inventory</h2>

            <form method="GET" class="search-form">
                <input type="text" name="search"
                    placeholder="Search by product name or category..."
                    value="<?php echo htmlspecialchars($search); ?>">

                <button type="submit">Search</button>
            </form>

            <div class="table-wrapper">

                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Product</th>
                            <th>Category</th>
                            <th>Quantity</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($products) > 0): ?>

                        <?php foreach ($products as $product): ?>

                            <?php
                            if ($product["quantity"] == 0) {
                                $status = "Out of Stock";
                                $status_class = "out-stock";
                            } elseif ($product["quantity"] <= $product["low_stock_level"]) {
                                $status = "Low Stock";
                                $status_class = "low-stock";
                            } else {
                                $status = "In Stock";
                                $status_class = "in-stock";
                            }
                            ?>

                            <tr>
                                <td><?php echo (int)$product["id"]; ?></td>

                                <td><?php echo htmlspecialchars($product["product_name"]); ?></td>

                                <td><?php echo htmlspecialchars($product["category"]); ?></td>

                                <td><?php echo (int)$product["quantity"]; ?></td>

                                <td>₦<?php echo number_format((float)$product["price"], 2); ?></td>

                                <td>
                                    <span class="status <?php echo $status_class; ?>">
                                        <?php echo $status; ?>
                                    </span>
                                </td>

                                <td>
                                    <a class="action-link"
                                       href="manage_products.php?edit=<?php echo (int)$product["id"]; ?>">
                                        Edit
                                    </a>

                                    <form method="POST" style="display:inline;"
                                        onsubmit="return confirm('Are you sure you want to delete this product?');">

                                        <input type="hidden" name="product_id"
                                            value="<?php echo (int)$product["id"]; ?>">

                                        <input type="hidden" name="csrf_token"
                                            value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>">

                                        <button type="submit" name="delete_product"
                                            class="delete-btn">
                                            Delete
                                        </button>

                                    </form>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7">No products found.</td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </div>

    </main>

</div>

</body>
</html>
