
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only Accounts Officers can access this dashboard
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "accounts_officer"
) {
    header("Location: login.php");
    exit;
}

$full_name = $_SESSION["full_name"] ?? "Accounts Officer";

// Count pending refunds
$pending_stmt = $conn->query("
    SELECT COUNT(*)
    FROM orders
    WHERE payment_status = 'refund_pending'
");
$pending_refunds = (int) $pending_stmt->fetchColumn();

// Total outstanding supplier balances
$supplier_balance_stmt = $conn->query("
    SELECT COALESCE(SUM(balance), 0)
    FROM purchases
");
$outstanding_supplier_balance = (float) $supplier_balance_stmt->fetchColumn();

// Total supplier payments recorded
$supplier_paid_stmt = $conn->query("
    SELECT COALESCE(SUM(amount_paid), 0)
    FROM supplier_payments
");
$total_supplier_payments = (float) $supplier_paid_stmt->fetchColumn();

// Count completed refunds
$completed_stmt = $conn->query("
    SELECT COUNT(*)
    FROM orders
    WHERE payment_status = 'refunded'
");
$completed_refunds = (int) $completed_stmt->fetchColumn();

// Calculate pending refund amount
$pending_amount_stmt = $conn->query("
    SELECT COALESCE(SUM(total_amount), 0)
    FROM orders
    WHERE payment_status = 'refund_pending'
");
$pending_amount = (float) $pending_amount_stmt->fetchColumn();

// Calculate completed refund amount
$completed_amount_stmt = $conn->query("
    SELECT COALESCE(SUM(total_amount), 0)
    FROM orders
    WHERE payment_status = 'refunded'
");
$completed_amount = (float) $completed_amount_stmt->fetchColumn();

// Get recent pending refunds
$refund_stmt = $conn->query("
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
    ORDER BY created_at DESC
    LIMIT 10
");

$pending_refund_orders = $refund_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Accounts Dashboard | Stock Smart</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        html {
    scroll-behavior: smooth;
       }

     #pending-refunds {
    scroll-margin-top: 25px;
      }

        body {
            background: #f4f7f5;
            color: #26352b;
        }

        .sidebar {
            position: fixed;
            width: 240px;
            height: 100vh;
            background: #123d2a;
            color: white;
            padding: 25px 18px;
        }

        .logo {
            font-size: 23px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        .subtitle {
            font-size: 12px;
            color: #c5dfce;
            margin-bottom: 35px;
        }

        .sidebar a {
            display: block;
            color: white;
            text-decoration: none;
            padding: 13px 12px;
            border-radius: 6px;
            margin-bottom: 8px;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #267348;
        }

        .main {
            margin-left: 240px;
            padding: 30px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 30px;
        }

        .topbar h1 {
            font-size: 25px;
        }

        .welcome {
            color: #68766c;
            margin-top: 7px;
        }

        .logout {
            background: #b83232;
            color: white;
            text-decoration: none;
            padding: 11px 17px;
            border-radius: 6px;
        }

        .cards {
            display: grid;
            grid-template-columns: repeat(4, minmax(180px, 1fr));
            gap: 18px;
            margin-bottom: 30px;
        }

        .card {
            background: white;
            padding: 23px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,.05);
        }

        .card p {
            color: #718076;
            font-size: 14px;
            margin-bottom: 12px;
        }

        .card h2 {
            color: #176b3b;
            font-size: 25px;
        }

        .section {
            background: white;
            padding: 23px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,.05);
            overflow-x: auto;
        }

        .section h2 {
            margin-bottom: 20px;
            font-size: 19px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th, td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #e7eee9;
            font-size: 14px;
        }

        th {
            background: #edf5ef;
            color: #245b39;
        }

        .status {
            background: #fff0d5;
            color: #936000;
            padding: 6px 9px;
            border-radius: 5px;
            font-size: 12px;
        }

        .empty {
            padding: 25px;
            text-align: center;
            color: #718076;
        }

        @media (max-width: 1000px) {
            .cards {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 650px) {
            .sidebar {
                position: static;
                width: 100%;
                height: auto;
            }

            .main {
                margin-left: 0;
                padding: 18px;
            }

            .cards {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<aside class="sidebar">
    <div class="logo">Stock Smart</div>
    <div class="subtitle">Accounts Management</div>

    <a href="accounts_dashboard.php" class="active">
        Dashboard
    </a>

    <a href="javascript:void(0);" onclick="goToPendingRefunds();">
    Pending Refunds
</a>

    <a href="manage_refunds.php">
        Refund Management
    </a>

    <a href="supplier_payments.php">
    Supplier Payments
    </a>

    <a href="customer_logout.php">
        Logout
    </a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Accounts Dashboard</h1>
            <p class="welcome">
                Welcome, <?php echo htmlspecialchars($full_name); ?>.
                Manage refunds and financial records.
            </p>
        </div>

        <a href="logout.php" class="logout">Staff Logout</a>
    </div>

    <div class="cards">

        <div class="card">
            <p>Pending Refunds</p>
            <h2><?php echo $pending_refunds; ?></h2>
        </div>

        <div class="card">
            <p>Completed Refunds</p>
            <h2><?php echo $completed_refunds; ?></h2>
        </div>

        <div class="card">
            <p>Pending Refund Amount</p>
            <h2>₦<?php echo number_format($pending_amount, 2); ?></h2>
        </div>

        <div class="card">
            <p>Completed Refund Amount</p>
            <h2>₦<?php echo number_format($completed_amount, 2); ?></h2>
        </div>

        <div class="card">
    <p>Outstanding Supplier Balances</p>
    <h2>
        ₦<?php echo number_format($outstanding_supplier_balance, 2); ?>
    </h2>
</div>

<div class="card">
    <p>Total Supplier Payments</p>
    <h2>
        ₦<?php echo number_format($total_supplier_payments, 2); ?>
    </h2>
</div>

    </div>

    <section class="section" id="pending-refunds">

        <h2>Recent Pending Refunds</h2>

        <?php if (count($pending_refund_orders) > 0): ?>

            <table>
                <thead>
                    <tr>
                        <th>Order Number</th>
                        <th>Customer</th>
                        <th>Phone</th>
                        <th>Amount</th>
                        <th>Payment Method</th>
                        <th>Order Date</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($pending_refund_orders as $order): ?>

                    <tr>
                        <td>
                            <?php echo htmlspecialchars($order["order_number"]); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($order["customer_name"]); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($order["customer_phone"]); ?>
                        </td>

                        <td>
                            ₦<?php echo number_format((float)$order["total_amount"], 2); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($order["payment_method"]); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($order["created_at"]); ?>
                        </td>

                        <td>
                            <span class="status">Refund Pending</span>
                        </td>
                    </tr>

                <?php endforeach; ?>

                </tbody>
            </table>

        <?php else: ?>

            <div class="empty">
                There are currently no pending refunds.
            </div>

        <?php endif; ?>

    </section>

</main>

<script>
function goToPendingRefunds() {
    const section = document.getElementById("pending-refunds");

    if (section) {
        section.scrollIntoView({
            behavior: "smooth",
            block: "start"
        });

        section.style.outline = "2px solid #267348";

        setTimeout(function () {
            section.style.outline = "none";
        }, 1500);
    }
}
</script>

</body>
</html>
