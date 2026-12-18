
<?php
session_start();
require_once "config/db.php";

// Only sales representatives can access this page
if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "sales_representative"
) {
    header("Location: login.php");
    exit;
}

// Get all stock update notifications
$stmt = $conn->query("
    SELECT
        stock_notifications.id,
        stock_notifications.previous_quantity,
        stock_notifications.new_quantity,
        stock_notifications.message,
        stock_notifications.created_at,
        products.product_name,
        users.full_name AS updated_by_name
    FROM stock_notifications
    INNER JOIN products
        ON stock_notifications.product_id = products.id
    INNER JOIN users
        ON stock_notifications.updated_by = users.id
    ORDER BY stock_notifications.created_at DESC
");

$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Stock Notifications | Stock Smart</title>

    <link rel="stylesheet" href="css/dashboard.css">

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        body {
            background: #f4f8f5;
            font-family: Arial, sans-serif;
        }

        .notification-container {
            max-width: 900px;
            margin: 40px auto;
            padding: 25px;
        }

        .notification-container h1 {
            color: #176b3a;
            margin-bottom: 10px;
        }

        .notification-card {
            background: white;
            padding: 22px;
            margin-top: 18px;
            border-radius: 10px;
            border-left: 5px solid #198754;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .notification-card h3 {
            color: #176b3a;
            margin-bottom: 10px;
        }

        .notification-card p {
            margin: 8px 0;
            color: #555;
        }

        .stock-change {
            display: flex;
            gap: 25px;
            flex-wrap: wrap;
            margin-top: 15px;
        }

        .stock-change span {
            background: #eaf5ee;
            padding: 10px 14px;
            border-radius: 6px;
            color: #176b3a;
            font-weight: bold;
        }

        .back-btn {
            display: inline-block;
            margin-top: 25px;
            padding: 12px 18px;
            background: #176b3a;
            color: white;
            text-decoration: none;
            border-radius: 7px;
        }

        .empty-message {
            background: white;
            padding: 35px;
            text-align: center;
            border-radius: 10px;
            margin-top: 20px;
            color: #777;
        }
    </style>
</head>

<body>

<div class="notification-container">

    <h1>
        <i class="fa-solid fa-bell"></i>
        Stock Notifications
    </h1>

    <p>
        Stay informed whenever the manager or administrator restocks a product.
    </p>

    <?php if (count($notifications) > 0): ?>

        <?php foreach ($notifications as $notification): ?>

            <div class="notification-card">

                <h3>
                    <i class="fa-solid fa-box-open"></i>
                    <?php echo htmlspecialchars($notification["product_name"]); ?>
                    Restocked!
                </h3>

                <p>
                    <?php echo htmlspecialchars($notification["message"]); ?>
                </p>

                <div class="stock-change">

                    <span>
                        Previous Stock:
                        <?php echo (int)$notification["previous_quantity"]; ?>
                    </span>

                    <span>
                        New Stock:
                        <?php echo (int)$notification["new_quantity"]; ?>
                    </span>

                </div>

                <p>
                    <i class="fa-solid fa-user"></i>
                    Updated by:
                    <?php echo htmlspecialchars($notification["updated_by_name"]); ?>
                </p>

                <p>
                    <i class="fa-solid fa-calendar"></i>
                    <?php echo htmlspecialchars($notification["created_at"]); ?>
                </p>

            </div>

        <?php endforeach; ?>

    <?php else: ?>

        <div class="empty-message">
            <i class="fa-solid fa-bell-slash fa-2x"></i>
            <h3>No stock notifications yet</h3>
            <p>
                Notifications will appear here when a manager or administrator
                increases product stock.
            </p>
        </div>

    <?php endif; ?>

    <a href="sales_dashboard.php" class="back-btn">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Dashboard
    </a>

</div>

</body>
</html>
