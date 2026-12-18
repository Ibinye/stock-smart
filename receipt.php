
<?php
session_start();
require_once "config/db.php";

// Only logged-in sales representatives can view receipts
if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "sales_representative"
) {
    header("Location: login.php");
    exit;
}

// Get receipt number from the URL
$receipt_number = trim($_GET["number"] ?? "");

if ($receipt_number === "" || strlen($receipt_number) > 50) {
    exit("Invalid receipt number.");
}

// Get all products belonging to this receipt
$stmt = $conn->prepare("
    SELECT
        sales.id,
        sales.receipt_number,
        sales.quantity_sold,
        sales.unit_price,
        sales.total_amount,
        sales.sale_date,
        products.product_name,
        products.category,
        users.full_name
    FROM sales
    INNER JOIN products
        ON sales.product_id = products.id
    INNER JOIN users
        ON sales.user_id = users.id
    WHERE sales.receipt_number = :receipt_number
    AND sales.user_id = :user_id
    ORDER BY sales.id ASC
");

$stmt->execute([
    ":receipt_number" => $receipt_number,
    ":user_id" => $_SESSION["user_id"]
]);

$sales = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (count($sales) === 0) {
    http_response_code(404);
    exit("Receipt not found or you are not allowed to view it.");
}

// Calculate grand total
$grand_total = 0;

foreach ($sales as $sale) {
    $grand_total += (float)$sale["total_amount"];
}

$first_sale = $sales[0];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sales Receipt | Stock Smart</title>

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        body {
            background: #f0f5f1;
            font-family: Arial, sans-serif;
            padding: 30px 15px;
            color: #333;
        }

        .receipt {
            background: white;
            max-width: 700px;
            margin: auto;
            padding: 35px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .receipt-header {
            text-align: center;
            border-bottom: 2px dashed #ccc;
            padding-bottom: 20px;
        }

        .receipt-header h1 {
            color: #198754;
            margin-bottom: 5px;
        }

        .receipt-header p {
            color: #777;
            margin: 5px;
        }

        .receipt-number {
            text-align: center;
            margin: 20px 0;
            font-weight: bold;
            color: #176b3a;
        }

        .details {
            margin: 20px 0;
            line-height: 1.8;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        th, td {
            padding: 13px 8px;
            border-bottom: 1px solid #eee;
            text-align: left;
        }

        th {
            background: #eaf5ee;
            color: #176b3a;
        }

        .grand-total {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            border-top: 2px dashed #ccc;
            margin-top: 20px;
            padding-top: 20px;
            font-size: 21px;
            font-weight: bold;
            color: #176b3a;
        }

        .thank-you {
            text-align: center;
            margin-top: 30px;
            color: #198754;
            font-weight: bold;
        }

        .buttons {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-top: 25px;
            flex-wrap: wrap;
        }

        .buttons a,
        .buttons button {
            border: none;
            padding: 12px 18px;
            border-radius: 7px;
            background: #198754;
            color: white;
            text-decoration: none;
            cursor: pointer;
            font-size: 14px;
        }

        .buttons .back {
            background: #555;
        }

        @media print {
            body {
                background: white;
                padding: 0;
            }

            .receipt {
                box-shadow: none;
                border-radius: 0;
            }

            .buttons {
                display: none;
            }
        }

        @media(max-width: 500px) {
            .receipt {
                padding: 18px;
            }

            th, td {
                font-size: 12px;
                padding: 9px 4px;
            }
        }
    </style>
</head>

<body>

<div class="receipt">

    <div class="receipt-header">
        <h1>
            <i class="fa-solid fa-cube"></i>
            Stock Smart
        </h1>

        <p>Inventory Management System</p>
        <p>Sales Transaction Receipt</p>
    </div>

    <div class="receipt-number">
        Receipt Number:
        <?php echo htmlspecialchars($receipt_number); ?>
    </div>

    <div class="details">

        <p>
            <strong>Date:</strong>
            <?php echo htmlspecialchars($first_sale["sale_date"]); ?>
        </p>

        <p>
            <strong>Sales Representative:</strong>
            <?php echo htmlspecialchars($first_sale["full_name"]); ?>
        </p>

    </div>

    <h3>Purchased Products</h3>

    <table>
        <thead>
            <tr>
                <th>Product</th>
                <th>Category</th>
                <th>Qty</th>
                <th>Unit Price</th>
                <th>Subtotal</th>
            </tr>
        </thead>

        <tbody>

        <?php foreach ($sales as $sale): ?>

            <tr>
                <td>
                    <?php echo htmlspecialchars($sale["product_name"]); ?>
                </td>

                <td>
                    <?php echo htmlspecialchars($sale["category"]); ?>
                </td>

                <td>
                    <?php echo (int)$sale["quantity_sold"]; ?>
                </td>

                <td>
                    ₦<?php echo number_format(
                        (float)$sale["unit_price"], 2
                    ); ?>
                </td>

                <td>
                    ₦<?php echo number_format(
                        (float)$sale["total_amount"], 2
                    ); ?>
                </td>
            </tr>

        <?php endforeach; ?>

        </tbody>
    </table>

    <div class="grand-total">
        <span>Grand Total:</span>

        <span>
            ₦<?php echo number_format($grand_total, 2); ?>
        </span>
    </div>

    <p class="thank-you">
        Thank you for choosing Stock Smart!
    </p>

    <div class="buttons">

        <button onclick="window.print()">
            <i class="fa-solid fa-print"></i>
            Print Receipt
        </button>

        <a href="my_sales.php" class="back">
            <i class="fa-solid fa-arrow-left"></i>
            My Sales History
        </a>

    </div>

</div>

</body>
</html>
