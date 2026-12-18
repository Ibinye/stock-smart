
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";
require_once "includes/activity_logger.php";

// Only Accounts Officers and Administrators can record supplier payments
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["accounts_officer", "administrator"], true)
) {
    header("Location: login.php");
    exit;
}

$message = "";
$message_type = "";

// Convert a decimal amount to integer kobo
function amountToKobo($amount) {
    $parts = explode(".", number_format((float)$amount, 2, ".", ""));
    return ((int)$parts[0] * 100) + (int)$parts[1];
}

// Create CSRF token
if (empty($_SESSION["supplier_payment_token"])) {
    $_SESSION["supplier_payment_token"] = bin2hex(random_bytes(32));
}

// Process supplier payment
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";
    $purchase_id = filter_input(INPUT_POST, "purchase_id", FILTER_VALIDATE_INT);
    $amount = trim($_POST["amount_paid"] ?? "");
    $payment_method = $_POST["payment_method"] ?? "";
    $transaction_reference = trim($_POST["transaction_reference"] ?? "");
    $payment_date = $_POST["payment_date"] ?? "";
    $notes = trim($_POST["notes"] ?? "");

    if (
        !$token ||
        !hash_equals($_SESSION["supplier_payment_token"], $token)
    ) {
        $message = "Invalid request. Please refresh the page.";
        $message_type = "error";

    } elseif (!$purchase_id || $purchase_id < 1) {
        $message = "Please select a valid purchase.";
        $message_type = "error";

    } elseif (!preg_match('/^\d+(\.\d{1,2})?$/', $amount) || (float)$amount <= 0) {
        $message = "Enter a valid payment amount.";
        $message_type = "error";

    } elseif (!in_array($payment_method, ["bank_transfer", "cash", "cheque"], true)) {
        $message = "Please select a valid payment method.";
        $message_type = "error";

    } elseif (
        $transaction_reference !== "" &&
        strlen($transaction_reference) > 100
    ) {
        $message = "Transaction reference is too long.";
        $message_type = "error";

    } elseif (
        $payment_date === "" ||
        !strtotime($payment_date)
    ) {
        $message = "Please enter a valid payment date.";
        $message_type = "error";

    } else {

        try {
            $conn->beginTransaction();

            // Lock the purchase to prevent simultaneous overpayment
            $stmt = $conn->prepare("
                SELECT
                    id,
                    purchase_number,
                    supplier_id,
                    total_amount,
                    amount_paid,
                    balance,
                    payment_status
                FROM purchases
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->execute([$purchase_id]);
            $purchase = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$purchase) {
                throw new Exception("Purchase not found.");
            }

            $payment_kobo = amountToKobo($amount);
            $old_paid_kobo = amountToKobo($purchase["amount_paid"]);
            $balance_kobo = amountToKobo($purchase["balance"]);

            if ($balance_kobo <= 0) {
                throw new Exception("This purchase has already been fully paid.");
            }

            if ($payment_kobo > $balance_kobo) {
                throw new Exception(
                    "Payment exceeds the outstanding supplier balance."
                );
            }

            $new_paid_kobo = $old_paid_kobo + $payment_kobo;
            $new_balance_kobo = $balance_kobo - $payment_kobo;

            $new_payment_status = $new_balance_kobo === 0
                ? "paid"
                : "partial";

            $payment_reference = "SP-" .
                date("Ymd") . "-" .
                strtoupper(bin2hex(random_bytes(4)));

            $formatted_amount = number_format($payment_kobo / 100, 2, ".", "");
            $formatted_paid = number_format($new_paid_kobo / 100, 2, ".", "");
            $formatted_balance = number_format($new_balance_kobo / 100, 2, ".", "");

            // Save payment record
            $stmt = $conn->prepare("
                INSERT INTO supplier_payments (
                    payment_reference,
                    purchase_id,
                    supplier_id,
                    amount_paid,
                    payment_method,
                    transaction_reference,
                    payment_date,
                    recorded_by,
                    notes
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $payment_reference,
                $purchase_id,
                $purchase["supplier_id"],
                $formatted_amount,
                $payment_method,
                $transaction_reference !== "" ? $transaction_reference : null,
                date("Y-m-d H:i:s", strtotime($payment_date)),
                $_SESSION["user_id"],
                $notes !== "" ? $notes : null
            ]);

            // Update the purchase balance
            $stmt = $conn->prepare("
                UPDATE purchases
                SET amount_paid = ?,
                    balance = ?,
                    payment_status = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $formatted_paid,
                $formatted_balance,
                $new_payment_status,
                $purchase_id
            ]);

            $conn->commit();

            // Log successful payment
            if (function_exists("logActivity")) {
                logActivity(
                    $conn,
                    (int)$_SESSION["user_id"],
                    "Recorded supplier payment " . $payment_reference .
                    " for purchase " . $purchase["purchase_number"]
                );
            }

            $_SESSION["supplier_payment_token"] = bin2hex(random_bytes(32));

            header("Location: supplier_payments.php?success=1");
            exit;

        } catch (Throwable $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            error_log("Supplier payment error: " . $e->getMessage());

            $message = $e instanceof PDOException
                ? "Unable to record payment. Please check the database and try again."
                : $e->getMessage();

            $message_type = "error";
        }
    }
}

// Success message
if (isset($_GET["success"])) {
    $message = "Supplier payment recorded successfully.";
    $message_type = "success";
}

// Get purchases with outstanding balances
$stmt = $conn->query("
    SELECT
        p.id,
        p.purchase_number,
        p.total_amount,
        p.amount_paid,
        p.balance,
        p.payment_status,
        p.purchase_status,
        s.supplier_name,
        s.company_name
    FROM purchases p
    INNER JOIN suppliers s ON p.supplier_id = s.id
    WHERE p.balance > 0
    ORDER BY p.created_at DESC
");

$unpaid_purchases = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recent supplier payment records
$stmt = $conn->query("
    SELECT
        sp.payment_reference,
        sp.amount_paid,
        sp.payment_method,
        sp.transaction_reference,
        sp.payment_date,
        p.purchase_number,
        s.supplier_name
    FROM supplier_payments sp
    INNER JOIN purchases p ON sp.purchase_id = p.id
    INNER JOIN suppliers s ON sp.supplier_id = s.id
    ORDER BY sp.payment_date DESC, sp.id DESC
    LIMIT 20
");

$payment_records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Dashboard link according to role
$dashboard_link = ($_SESSION["role"] === "administrator")
    ? "admin_dashboard.php"
    : "accounts_dashboard.php";

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Supplier Payments | Stock Smart</title>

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
            max-width: 1150px;
            margin: auto;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #176b3a;
            text-decoration: none;
        }

        h1, h2 {
            color: #176b3a;
        }

        .page-header {
            margin-bottom: 25px;
        }

        .page-header p {
            color: #68766d;
        }

        .section {
            background: white;
            padding: 22px;
            margin-bottom: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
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
            border: 1px solid #e3ebe5;
            padding: 18px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .purchase-card h3 {
            margin-top: 0;
            color: #176b3a;
        }

        .details {
            line-height: 1.9;
            color: #536158;
        }

        .payment-form {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
            margin-top: 18px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        label {
            font-weight: bold;
            font-size: 14px;
        }

        input, select, textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #ccd8cf;
            border-radius: 5px;
            font-size: 14px;
        }

        textarea {
            min-height: 75px;
            resize: vertical;
        }

        .pay-btn {
            padding: 12px 20px;
            background: #198754;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 15px;
        }

        .pay-btn:hover {
            background: #126b40;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px;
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

        .empty-state {
            padding: 25px;
            text-align: center;
            color: #68766d;
        }

        @media (max-width: 650px) {
            body {
                padding: 15px;
            }

            .payment-form {
                grid-template-columns: 1fr;
            }

            .form-group.full {
                grid-column: auto;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <a href="<?= htmlspecialchars($dashboard_link) ?>" class="back-link">
        <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
    </a>

    <div class="page-header">
        <h1><i class="fa-solid fa-money-bill-transfer"></i> Supplier Payments</h1>
        <p>Record supplier payments and monitor outstanding balances.</p>
    </div>

    <?php if ($message): ?>
        <div class="message <?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <div class="section">
        <h2>Purchases Awaiting Payment</h2>

        <?php if (empty($unpaid_purchases)): ?>

            <div class="empty-state">
                <i class="fa-solid fa-circle-check fa-2x"></i>
                <p>There are no outstanding supplier balances.</p>
            </div>

        <?php else: ?>

            <?php foreach ($unpaid_purchases as $purchase): ?>

                <div class="purchase-card">

                    <h3>
                        <?= htmlspecialchars($purchase["purchase_number"]) ?>
                    </h3>

                    <div class="details">
                        <strong>Supplier:</strong>
                        <?= htmlspecialchars($purchase["supplier_name"]) ?>

                        <?php if (!empty($purchase["company_name"])): ?>
                            (<?= htmlspecialchars($purchase["company_name"]) ?>)
                        <?php endif; ?>

                        <br>

                        <strong>Purchase Total:</strong>
                        ₦<?= number_format((float)$purchase["total_amount"], 2) ?>

                        <br>

                        <strong>Amount Already Paid:</strong>
                        ₦<?= number_format((float)$purchase["amount_paid"], 2) ?>

                        <br>

                        <strong>Outstanding Balance:</strong>
                        ₦<?= number_format((float)$purchase["balance"], 2) ?>

                        <br>

                        <strong>Payment Status:</strong>
                        <?= htmlspecialchars(ucfirst($purchase["payment_status"])) ?>
                    </div>

                    <form method="POST" class="payment-form">

                        <input type="hidden"
                               name="csrf_token"
                               value="<?= htmlspecialchars($_SESSION["supplier_payment_token"]) ?>">

                        <input type="hidden"
                               name="purchase_id"
                               value="<?= (int)$purchase["id"] ?>">

                        <div class="form-group">
                            <label>Amount to Pay (₦)</label>
                            <input
                                type="number"
                                name="amount_paid"
                                min="0.01"
                                max="<?= htmlspecialchars($purchase["balance"]) ?>"
                                step="0.01"
                                placeholder="Enter payment amount"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label>Payment Method</label>
                            <select name="payment_method" required>
                                <option value="">Select payment method</option>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="cash">Cash</option>
                                <option value="cheque">Cheque</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label>Transaction Reference</label>
                            <input
                                type="text"
                                name="transaction_reference"
                                maxlength="100"
                                placeholder="Enter bank or transaction reference"
                            >
                        </div>

                        <div class="form-group">
                            <label>Payment Date and Time</label>
                            <input
                                type="datetime-local"
                                name="payment_date"
                                value="<?= date("Y-m-d\TH:i") ?>"
                                required
                            >
                        </div>

                        <div class="form-group full">
                            <label>Notes</label>
                            <textarea
                                name="notes"
                                placeholder="Optional payment details"
                            ></textarea>
                        </div>

                        <div class="form-group full">
                            <button type="submit" class="pay-btn">
                                <i class="fa-solid fa-check"></i>
                                Record Supplier Payment
                            </button>
                        </div>

                    </form>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>
    </div>

    <div class="section">
        <h2>Recent Supplier Payment Records</h2>

        <?php if (empty($payment_records)): ?>

            <div class="empty-state">
                <p>No supplier payments have been recorded yet.</p>
            </div>

        <?php else: ?>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Payment Reference</th>
                            <th>Supplier</th>
                            <th>Purchase Number</th>
                            <th>Amount Paid</th>
                            <th>Method</th>
                            <th>Transaction Reference</th>
                            <th>Payment Date</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($payment_records as $record): ?>
                            <tr>
                                <td><?= htmlspecialchars($record["payment_reference"]) ?></td>
                                <td><?= htmlspecialchars($record["supplier_name"]) ?></td>
                                <td><?= htmlspecialchars($record["purchase_number"]) ?></td>
                                <td>₦<?= number_format((float)$record["amount_paid"], 2) ?></td>
                                <td><?= htmlspecialchars(ucwords(str_replace("_", " ", $record["payment_method"]))) ?></td>
                                <td><?= htmlspecialchars($record["transaction_reference"] ?? "N/A") ?></td>
                                <td><?= htmlspecialchars($record["payment_date"]) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>
    </div>

</div>

</body>
</html>
