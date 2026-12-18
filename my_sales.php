
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only logged-in sales representatives can access this page
if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "sales_representative"
) {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION["user_id"];

// Get sales grouped by receipt number.
// Older sales without receipt numbers are grouped individually.
$stmt = $conn->prepare("
    SELECT
        receipt_number,
        MIN(sale_date) AS sale_date,
        SUM(quantity_sold) AS total_quantity,
        SUM(total_amount) AS grand_total,
        COUNT(*) AS product_count
    FROM sales
    WHERE user_id = :user_id
    AND receipt_number IS NOT NULL
    AND receipt_number != ''
    GROUP BY receipt_number
    ORDER BY sale_date DESC
");

$stmt->execute([":user_id" => $user_id]);
$my_sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
// Get completed online orders handled by this sales representative
$completed_stmt = $conn->prepare("
    SELECT
        order_number,
        customer_name,
        customer_phone,
        total_amount,
        created_at
    FROM orders
    WHERE assigned_to = :user_id
    AND order_status = 'completed'
    ORDER BY created_at DESC
");

$completed_stmt->execute([
    ":user_id" => $user_id
]);

$completed_orders = $completed_stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate overall sales summary
$total_sales = 0;
$total_transactions = count($my_sales);

foreach ($my_sales as $sale) {
    $total_sales += (float)$sale["grand_total"];
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Sales History | Stock Smart</title>

    <link rel="stylesheet" href="css/dashboard.css">

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        body {
            background: #f4f8f5;
        }

        .sales-history {
            padding: 30px;
        }

        .page-heading {
            color: #176b3a;
            margin-bottom: 25px;
        }

        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .summary-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .summary-card h3 {
            color: #176b3a;
            font-size: 25px;
            margin: 10px 0;
        }

        .summary-card p {
            color: #666;
        }

        .table-container {
            background: white;
            padding: 25px;
            border-radius: 12px;
            overflow-x: auto;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        th, td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        th {
            background: #eaf5ee;
            color: #176b3a;
        }

        .receipt-btn {
            background: #198754;
            color: white;
            padding: 8px 13px;
            border-radius: 6px;
            text-decoration: none;
            display: inline-block;
            white-space: nowrap;
        }

        .receipt-btn:hover {
            background: #146c43;
        }

        .back-btn {
            display: inline-block;
            margin-top: 25px;
            background: #176b3a;
            color: white;
            padding: 11px 18px;
            border-radius: 7px;
            text-decoration: none;
        }

        .empty-message {
            padding: 25px;
            text-align: center;
            color: #777;
        }

        @media (max-width: 600px) {
            .sales-history {
                padding: 15px;
            }
        }
    </style>
</head>

<body>


<div class="sales-history">

    <div class="sales-history-header">
        <div>
            <h1 class="page-heading">
                <i class="fa-solid fa-clock-rotate-left"></i>
                My Sales History
            </h1>

            <p>
                Welcome,
                <?php echo htmlspecialchars($_SESSION["full_name"]); ?>.
                Here you can view the sales transactions you have recorded.
            </p>
        </div>

        <a href="sales_dashboard.php" class="back-btn">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Dashboard
        </a>
    </div>

</div>


    <div class="summary-cards">

        <div class="summary-card">
            <i class="fa-solid fa-receipt fa-2x"></i>

            <h3>
                <?php echo $total_transactions; ?>
            </h3>

            <p>Total Transactions</p>
        </div>

        <div class="summary-card">
            <i class="fa-solid fa-money-bill-wave fa-2x"></i>

            <h3>
                ₦<?php echo number_format($total_sales, 2); ?>
            </h3>

            <p>Total Sales Value</p>
        </div>

    </div>

    <div class="table-container">

        <h2>My Recorded Sales</h2>

        <?php if (!empty($my_sales)): ?>

            <table>

                <thead>
                    <tr>
                        <th>Receipt Number</th>
                        <th>Products</th>
                        <th>Total Quantity</th>
                        <th>Grand Total</th>
                        <th>Date</th>
                        <th>Action</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($my_sales as $sale): ?>

                    <tr>

                        <td>
                            <?php echo htmlspecialchars(
                                $sale["receipt_number"]
                            ); ?>
                        </td>

                        <td>
                            <?php echo (int)$sale["product_count"]; ?>
                            product(s)
                        </td>

                        <td>
                            <?php echo (int)$sale["total_quantity"]; ?>
                        </td>

                        <td>
                            ₦<?php echo number_format(
                                (float)$sale["grand_total"], 2
                            ); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars(
                                $sale["sale_date"]
                            ); ?>
                        </td>

                        <td>

                            <a class="receipt-btn"
                               href="receipt.php?number=<?php echo urlencode(
                                   $sale["receipt_number"]
                               ); ?>">

                                <i class="fa-solid fa-receipt"></i>
                                View Receipt

                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="empty-message">
                <i class="fa-solid fa-receipt fa-2x"></i>
                <p>You have not recorded any sales yet.</p>
            </div>

        <?php endif; ?>

</body>
</html>
