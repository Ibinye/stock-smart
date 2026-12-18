
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only Accounts Officers can manage refunds
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "accounts_officer"
) {
    header("Location: login.php");
    exit;
}

$accounts_officer_id = (int) $_SESSION["user_id"];

$message = "";
$message_type = "";

if (empty($_SESSION["refund_token"])) {
    $_SESSION["refund_token"] = bin2hex(random_bytes(32));
}

// Process a refund
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["refund_token"] ?? "";
    $order_id = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);
    $refund_method = $_POST["refund_method"] ?? "";
    $transaction_reference = trim(
        $_POST["transaction_reference"] ?? ""
    );
    $refund_notes = trim($_POST["refund_notes"] ?? "");

    $allowed_methods = [
        "bank_transfer",
        "cash",
        "pos_reversal"
    ];

    if (
        !hash_equals($_SESSION["refund_token"], $token) ||
        !$order_id ||
        !in_array($refund_method, $allowed_methods, true)
    ) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";

    } elseif (
        in_array($refund_method, ["bank_transfer", "pos_reversal"], true) &&
        $transaction_reference === ""
    ) {
        $message = "Enter the transaction reference for this refund.";
        $message_type = "error";

    } elseif (strlen($transaction_reference) > 100) {
        $message = "Transaction reference is too long.";
        $message_type = "error";

    } else {

        try {
            $conn->beginTransaction();

            // Lock the order to prevent duplicate refund processing
            $order_stmt = $conn->prepare("
                SELECT id, order_number, total_amount,
                       payment_status, order_status,
                       cancellation_status
                FROM orders
                WHERE id = ?
                FOR UPDATE
            ");

            $order_stmt->execute([$order_id]);
            $order = $order_stmt->fetch(PDO::FETCH_ASSOC);

            if (
                !$order ||
                $order["payment_status"] !== "refund_pending" ||
                $order["order_status"] !== "cancelled" ||
                $order["cancellation_status"] !== "approved"
            ) {
                throw new Exception(
                    "This order is not eligible for a refund."
                );
            }

            $refund_amount = (float) $order["total_amount"];

            if ($refund_amount <= 0) {
                throw new Exception("Invalid refund amount.");
            }

            // Save the refund record
            $insert_stmt = $conn->prepare("
                INSERT INTO refunds (
                    order_id,
                    order_number,
                    refund_amount,
                    refund_method,
                    transaction_reference,
                    processed_by,
                    refund_notes
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $insert_stmt->execute([
                $order["id"],
                $order["order_number"],
                $refund_amount,
                $refund_method,
                $transaction_reference !== ""
                    ? $transaction_reference
                    : null,
                $accounts_officer_id,
                $refund_notes !== "" ? $refund_notes : null
            ]);

            // Mark the order as refunded
            $update_stmt = $conn->prepare("
                UPDATE orders
                SET payment_status = 'refunded'
                WHERE id = ?
                  AND payment_status = 'refund_pending'
            ");

            $update_stmt->execute([$order_id]);

            if ($update_stmt->rowCount() !== 1) {
                throw new Exception(
                    "The refund status could not be updated."
                );
            }

            $conn->commit();

            // Generate a new token after successful processing
            $_SESSION["refund_token"] = bin2hex(random_bytes(32));

            $message = "Refund successfully recorded for order "
                     . htmlspecialchars($order["order_number"]) . ".";

            $message_type = "success";

        } catch (PDOException $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            if ($e->getCode() === "23000") {
                $message = "A refund has already been recorded for this order.";
            } else {
                $message = "A database error occurred. Please try again.";
            }

            $message_type = "error";

        } catch (Exception $e) {

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }

            $message = $e->getMessage();
            $message_type = "error";
        }
    }
}

// Get orders awaiting refunds
$pending_stmt = $conn->query("
    SELECT
        id,
        order_number,
        customer_name,
        customer_phone,
        total_amount,
        payment_method,
        created_at
    FROM orders
    WHERE payment_status = 'refund_pending'
      AND order_status = 'cancelled'
      AND cancellation_status = 'approved'
    ORDER BY created_at DESC
");

$pending_refunds = $pending_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recently processed refunds
$history_stmt = $conn->query("
    SELECT
        r.order_number,
        r.refund_amount,
        r.refund_method,
        r.transaction_reference,
        r.processed_at,
        u.full_name AS officer_name
    FROM refunds r
    LEFT JOIN users u ON r.processed_by = u.id
    ORDER BY r.processed_at DESC
    LIMIT 10
");

$refund_history = $history_stmt->fetchAll(PDO::FETCH_ASSOC);

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function refundMethodLabel($method) {
    $labels = [
        "bank_transfer" => "Bank Transfer",
        "cash" => "Cash",
        "pos_reversal" => "POS Reversal"
    ];

    return $labels[$method] ?? $method;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Refunds | Stock Smart</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f7f5;
            color: #26352c;
        }

        .sidebar {
            position: fixed;
            width: 240px;
            height: 100vh;
            background: #14532d;
            padding: 25px 18px;
            color: white;
        }

        .sidebar h2 {
            margin-bottom: 35px;
        }

        .sidebar a {
            display: block;
            color: white;
            text-decoration: none;
            padding: 13px;
            margin-bottom: 8px;
            border-radius: 6px;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #238044;
        }

        .main {
            margin-left: 240px;
            padding: 30px;
        }

        h1 {
            margin-top: 0;
        }

        .card {
            background: white;
            padding: 22px;
            border-radius: 10px;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th, td {
            padding: 13px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            vertical-align: top;
        }

        th {
            background: #f0f5f1;
        }

        input, select, textarea {
            width: 100%;
            padding: 10px;
            margin: 7px 0 13px;
            border: 1px solid #cbd5ce;
            border-radius: 5px;
        }

        textarea {
            resize: vertical;
        }

        button {
            background: #16803d;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 5px;
            cursor: pointer;
        }

        button:hover {
            background: #11632f;
        }

        .message {
            padding: 14px;
            border-radius: 6px;
            margin-bottom: 20px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .refund-form {
            min-width: 230px;
            max-width: 320px;
        }

        .empty {
            color: #64748b;
            padding: 15px 0;
        }

        @media (max-width: 800px) {
            .sidebar {
                position: relative;
                width: 100%;
                height: auto;
            }

            .main {
                margin-left: 0;
                padding: 18px;
            }
        }
    </style>
</head>

<body>

<aside class="sidebar">
    <h2>Stock Smart</h2>

    <a href="accounts_dashboard.php">Dashboard</a>
    <a href="manage_refunds.php" class="active">Manage Refunds</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <h1>Refund Management</h1>
    <p>Review approved customer cancellations and record their refunds.</p>

    <?php if ($message !== ""): ?>
        <div class="message <?= e($message_type) ?>">
            <?= $message ?>
        </div>
    <?php endif; ?>

    <section class="card">
        <h2>Pending Refunds</h2>

        <?php if (count($pending_refunds) > 0): ?>

            <table>
                <thead>
                    <tr>
                        <th>Order Number</th>
                        <th>Customer</th>
                        <th>Phone</th>
                        <th>Amount</th>
                        <th>Original Payment</th>
                        <th>Process Refund</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($pending_refunds as $refund): ?>

                        <tr>
                            <td><?= e($refund["order_number"]) ?></td>

                            <td><?= e($refund["customer_name"]) ?></td>

                            <td><?= e($refund["customer_phone"]) ?></td>

                            <td>
                                ₦<?= number_format(
                                    (float) $refund["total_amount"], 2
                                ) ?>
                            </td>

                            <td><?= e(refundMethodLabel(
                                $refund["payment_method"]
                            )) ?></td>

                            <td>
                                <form
                                    method="POST"
                                    class="refund-form"
                                    onsubmit="return confirm(
                                        'Confirm that this refund has actually been processed?'
                                    );"
                                >

                                    <input
                                        type="hidden"
                                        name="refund_token"
                                        value="<?= e($_SESSION["refund_token"]) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="order_id"
                                        value="<?= (int) $refund["id"] ?>"
                                    >

                                    <label>Refund Method</label>

                                    <select
                                        name="refund_method"
                                        required
                                        onchange="toggleReference(this)"
                                    >
                                        <option value="">Choose method</option>
                                        <option value="bank_transfer">
                                            Bank Transfer
                                        </option>
                                        <option value="cash">Cash</option>
                                        <option value="pos_reversal">
                                            POS Reversal
                                        </option>
                                    </select>

                                    <label>Transaction Reference</label>

                                    <input
                                        type="text"
                                        name="transaction_reference"
                                        maxlength="100"
                                        placeholder="Required for bank/POS"
                                    >

                                    <label>Refund Notes</label>

                                    <textarea
                                        name="refund_notes"
                                        rows="2"
                                        placeholder="Optional notes"
                                    ></textarea>

                                    <button type="submit">
                                        Record Refund
                                    </button>

                                </form>
                            </td>
                        </tr>

                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php else: ?>

            <p class="empty">No pending refunds at the moment.</p>

        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Recent Refund History</h2>

        <?php if (count($refund_history) > 0): ?>

            <table>
                <thead>
                    <tr>
                        <th>Order Number</th>
                        <th>Refund Amount</th>
                        <th>Refund Method</th>
                        <th>Reference</th>
                        <th>Processed By</th>
                        <th>Date Processed</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($refund_history as $record): ?>

                        <tr>
                            <td><?= e($record["order_number"]) ?></td>

                            <td>
                                ₦<?= number_format(
                                    (float) $record["refund_amount"], 2
                                ) ?>
                            </td>

                            <td><?= e(refundMethodLabel(
                                $record["refund_method"]
                            )) ?></td>

                            <td>
                                <?= e(
                                    $record["transaction_reference"] ?: "N/A"
                                ) ?>
                            </td>

                            <td>
                                <?= e($record["officer_name"] ?? "Unknown") ?>
                            </td>

                            <td><?= e($record["processed_at"]) ?></td>
                        </tr>

                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php else: ?>

            <p class="empty">No refund records yet.</p>

        <?php endif; ?>
    </section>

</main>

<script>
function toggleReference(select) {
    const form = select.closest("form");
    const reference = form.querySelector(
        '[name="transaction_reference"]'
    );

    const needsReference = [
        "bank_transfer",
        "pos_reversal"
    ].includes(select.value);

    reference.required = needsReference;
}
</script>

</body>
</html>
