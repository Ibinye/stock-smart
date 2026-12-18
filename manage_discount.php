
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only administrators can manage discounts
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "administrator"
) {
    header("Location: login.php");
    exit;
}

$message = "";
$message_type = "";

// Generate CSRF token
if (empty($_SESSION["discount_token"])) {
    $_SESSION["discount_token"] = bin2hex(random_bytes(32));
}

// Save discount settings
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submitted_token = $_POST["discount_token"] ?? "";

    if (
        !is_string($submitted_token) ||
        !hash_equals($_SESSION["discount_token"], $submitted_token)
    ) {
        $message = "Invalid request. Please refresh the page.";
        $message_type = "error";

    } else {

        $discount_enabled = isset($_POST["discount_enabled"]) ? 1 : 0;
        $discount_percent = filter_var(
            $_POST["discount_percent"] ?? "",
            FILTER_VALIDATE_FLOAT
        );

        if (
            $discount_percent === false ||
            $discount_percent < 0 ||
            $discount_percent > 100
        ) {
            $message = "Enter a discount percentage between 0 and 100.";
            $message_type = "error";

        } else {

            if (!$discount_enabled) {
                $discount_percent = 0;
            }

            $stmt = $conn->prepare("
                UPDATE store_settings
                SET discount_enabled = ?,
                    discount_percent = ?,
                    updated_by = ?
                WHERE id = 1
            ");

            $stmt->execute([
                $discount_enabled,
                $discount_percent,
                (int)$_SESSION["user_id"]
            ]);

            $message = "Discount settings saved successfully.";
            $message_type = "success";
        }
    }
}

// Get current settings
$stmt = $conn->query("
    SELECT discount_enabled, discount_percent
    FROM store_settings
    WHERE id = 1
");

$settings = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$settings) {
    exit("Discount settings could not be found.");
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Discount Settings | Stock Smart</title>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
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
            max-width: 750px;
            margin: 45px auto;
        }

        .box {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
        }

        h1 {
            color: #176b3a;
            margin-bottom: 12px;
        }

        .description {
            color: #66736a;
            line-height: 1.6;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 22px;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 9px;
        }

        input[type="number"] {
            width: 100%;
            padding: 13px;
            border: 1px solid #ccd5ce;
            border-radius: 6px;
            font-size: 16px;
        }

        .toggle {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 15px;
            background: #f3f8f4;
            border-radius: 7px;
        }

        .toggle input {
            width: 19px;
            height: 19px;
        }

        .toggle label {
            margin: 0;
        }

        .note {
            background: #eaf5ed;
            border-left: 4px solid #198754;
            padding: 14px;
            border-radius: 5px;
            line-height: 1.6;
            font-size: 14px;
            margin-bottom: 22px;
        }

        .message {
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .success {
            background: #e4f6e9;
            color: #176b3a;
        }

        .error {
            background: #fdeaea;
            color: #a12626;
        }

        button {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 6px;
            background: #198754;
            color: white;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #126b40;
        }
    </style>
</head>

<body>

<header>
    <h2>Stock Smart</h2>
    <a href="admin_dashboard.php">Back to Dashboard</a>
</header>

<div class="container">

    <div class="box">

        <h1>Customer Discount Settings</h1>

        <p class="description">
            Control the discount percentage customers receive
            when purchasing products through the Stock Smart shop.
        </p>

        <?php if ($message !== ""): ?>
            <div class="message <?php echo htmlspecialchars($message_type); ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form method="POST">

            <input
                type="hidden"
                name="discount_token"
                value="<?php echo htmlspecialchars($_SESSION["discount_token"]); ?>"
            >

            <div class="form-group toggle">
                <input
                    type="checkbox"
                    id="discount_enabled"
                    name="discount_enabled"
                    value="1"
                    <?php echo (int)$settings["discount_enabled"] === 1 ? "checked" : ""; ?>
                >

                <label for="discount_enabled">
                    Enable customer discount
                </label>
            </div>

            <div class="form-group">
                <label for="discount_percent">
                    Discount Percentage (%)
                </label>

                <input
                    type="number"
                    id="discount_percent"
                    name="discount_percent"
                    min="0"
                    max="100"
                    step="0.01"
                    value="<?php echo htmlspecialchars($settings["discount_percent"]); ?>"
                    required
                >
            </div>

            <div class="note">
                <strong>Important:</strong>
                When discounts are disabled, customers will pay
                the normal product prices plus applicable VAT.
                When enabled, the selected discount will be applied
                before VAT is calculated.
            </div>

            <button type="submit">
                Save Discount Settings
            </button>

        </form>

    </div>

</div>

</body>
</html>
