
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";
require_once "includes/activity_logger.php";

// Only administrators and managers can add products
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["administrator", "manager"], true)
) {
    header("Location: login.php");
    exit;
}

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $product_name = trim($_POST["product_name"] ?? "");
    $category = trim($_POST["category"] ?? "");
    $quantity = $_POST["quantity"] ?? "";
    $price = $_POST["price"] ?? "";
    $low_stock_level = $_POST["low_stock_level"] ?? "5";
    $vat_category = $_POST["vat_category"] ?? "standard";

    $image_name = null;
    $saved_image_path = null;

    $allowed_vat_categories = [
        "standard",
        "zero_rated",
        "exempt"
    ];

    // Validate product details
    if (
        $product_name === "" ||
        $category === "" ||
        $quantity === "" ||
        $price === ""
    ) {
        $message = "Please fill in all required fields.";
        $message_type = "error";

    } elseif (
        filter_var($quantity, FILTER_VALIDATE_INT) === false ||
        (int)$quantity < 0 ||
        filter_var($low_stock_level, FILTER_VALIDATE_INT) === false ||
        (int)$low_stock_level < 0 ||
        !is_numeric($price) ||
        (float)$price < 0
    ) {
        $message = "Please enter valid quantity, price and low-stock values.";
        $message_type = "error";

    } elseif (
        !in_array($vat_category, $allowed_vat_categories, true)
    ) {
        $message = "Please select a valid VAT category.";
        $message_type = "error";

    } else {

        // Process product picture if one was selected
        if (
            isset($_FILES["product_image"]) &&
            $_FILES["product_image"]["error"] !== UPLOAD_ERR_NO_FILE
        ) {
            $file = $_FILES["product_image"];

            if ($file["error"] !== UPLOAD_ERR_OK) {
                $message = "There was a problem uploading the picture.";
                $message_type = "error";

            } elseif ($file["size"] > 3 * 1024 * 1024) {
                $message = "The picture must not be larger than 3 MB.";
                $message_type = "error";

            } else {

                $allowed_types = [
                    "image/jpeg" => "jpg",
                    "image/png"  => "png",
                    "image/webp" => "webp"
                ];

                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime_type = finfo_file($finfo, $file["tmp_name"]);
                finfo_close($finfo);

                $image_info = getimagesize($file["tmp_name"]);

                if (
                    !isset($allowed_types[$mime_type]) ||
                    $image_info === false
                ) {
                    $message = "Please upload a valid JPG, PNG or WEBP picture.";
                    $message_type = "error";

                } else {

                    $image_name = bin2hex(random_bytes(16)) .
                        "." . $allowed_types[$mime_type];

                    $upload_dir = __DIR__ . "/images/products/";

                    if (!is_dir($upload_dir)) {
                        $message = "The images/products folder could not be found.";
                        $message_type = "error";

                    } elseif (!is_writable($upload_dir)) {
                        $message = "The images/products folder is not writable.";
                        $message_type = "error";

                    } elseif (
                        move_uploaded_file(
                            $file["tmp_name"],
                            $upload_dir . $image_name
                        )
                    ) {
                        $saved_image_path = $upload_dir . $image_name;

                    } else {
                        $message = "The picture could not be saved.";
                        $message_type = "error";
                    }
                }
            }
        }

        // Save product details if there is no upload error
        if ($message === "") {

            try {

                $stmt = $conn->prepare("
                    INSERT INTO products
                    (
                        product_name,
                        vat_category,
                        image,
                        category,
                        quantity,
                        price,
                        low_stock_level
                    )
                    VALUES
                    (
                        :product_name,
                        :vat_category,
                        :image,
                        :category,
                        :quantity,
                        :price,
                        :low_stock_level
                    )
                ");

                $stmt->execute([
                    ":product_name" => $product_name,
                    ":vat_category" => $vat_category,
                    ":image" => $image_name,
                    ":category" => $category,
                    ":quantity" => (int)$quantity,
                    ":price" => (float)$price,
                    ":low_stock_level" => (int)$low_stock_level
                ]);

                logActivity(
                    $conn,
                    "Product Added",
                    "Added product: " . $product_name .
                    ". Category: " . $category .
                    ". VAT category: " . $vat_category .
                    ". Initial quantity: " . (int)$quantity . "."
                );

                $message = "Product added successfully!";
                $message_type = "success";

            } catch (Throwable $e) {

                // Remove the uploaded picture if saving the product fails
                if (
                    $saved_image_path !== null &&
                    file_exists($saved_image_path)
                ) {
                    unlink($saved_image_path);
                }

                $message = "Unable to add the product. Please try again.";
                $message_type = "error";
            }
        }
    }
}

$dashboard = ($_SESSION["role"] ?? "") === "administrator"
    ? "admin_dashboard.php"
    : "manager_dashboard.php";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Product | Stock Smart</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 15px;
            font-family: Arial, sans-serif;
            background: #f4f7f4;
            color: #263328;
        }

        .container {
            max-width: 650px;
            margin: 30px auto;
            padding: 30px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.08);
        }

        h2 {
            color: #218838;
            margin-top: 0;
        }

        label {
            display: block;
            margin: 16px 0 7px;
            font-weight: bold;
        }

        input, select {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
        }

        button {
            width: 100%;
            margin-top: 22px;
            padding: 13px;
            border: none;
            border-radius: 6px;
            background: #218838;
            color: white;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover {
            background: #176b2c;
        }

        .message {
            padding: 12px;
            margin-bottom: 18px;
            border-radius: 6px;
        }

        .success {
            background: #d4edda;
            color: #155724;
        }

        .error {
            background: #f8d7da;
            color: #721c24;
        }

        .back-link {
            display: inline-block;
            margin-top: 20px;
            color: #218838;
            text-decoration: none;
        }

        .hint {
            color: #666;
            font-size: 13px;
        }
    </style>
</head>

<body>

<div class="container">

    <h2>Add New Product</h2>
    <p>Enter the product details below.</p>

    <?php if ($message !== ""): ?>
        <div class="message <?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="" enctype="multipart/form-data">

        <label for="product_name">Product Name</label>
        <input
            type="text"
            id="product_name"
            name="product_name"
            required
            value="<?= htmlspecialchars($_POST["product_name"] ?? "") ?>"
        >

        <label for="category">Category</label>
        <input
            type="text"
            id="category"
            name="category"
            required
            value="<?= htmlspecialchars($_POST["category"] ?? "") ?>"
        >

        <label for="vat_category">VAT Category</label>
        <select id="vat_category" name="vat_category" required>

            <option value="standard"
                <?= ($_POST["vat_category"] ?? "standard") === "standard"
                    ? "selected" : "" ?>>
                Standard-rated (7.5%)
            </option>

            <option value="zero_rated"
                <?= ($_POST["vat_category"] ?? "") === "zero_rated"
                    ? "selected" : "" ?>>
                Zero-rated (0%)
            </option>

            <option value="exempt"
                <?= ($_POST["vat_category"] ?? "") === "exempt"
                    ? "selected" : "" ?>>
                Exempt (No VAT)
            </option>

        </select>

        <p class="hint">
            Select the appropriate VAT category for this product.
        </p>

        <label for="quantity">Quantity</label>
        <input
            type="number"
            id="quantity"
            name="quantity"
            min="0"
            required
            value="<?= htmlspecialchars($_POST["quantity"] ?? "") ?>"
        >

        <label for="price">Price</label>
        <input
            type="number"
            id="price"
            name="price"
            min="0"
            step="0.01"
            required
            value="<?= htmlspecialchars($_POST["price"] ?? "") ?>"
        >

        <label for="low_stock_level">Low Stock Level</label>
        <input
            type="number"
            id="low_stock_level"
            name="low_stock_level"
            min="0"
            value="<?= htmlspecialchars($_POST["low_stock_level"] ?? "5") ?>"
        >

        <label for="product_image">Product Picture (Optional)</label>
        <input
            type="file"
            id="product_image"
            name="product_image"
            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
        >

        <p class="hint">
            Accepted formats: JPG, PNG and WEBP. Maximum size: 3 MB.
        </p>

        <button type="submit">Add Product</button>

    </form>

    <a class="back-link" href="<?= htmlspecialchars($dashboard) ?>">
        ← Back to Dashboard
    </a>

</div>

</body>
</html>
