
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

// Allow managers and administrators
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["manager", "administrator"], true)
) {
    header("Location: login.php");
    exit;
}

$manager_id = (int) $_SESSION["user_id"];
$full_name = $_SESSION["full_name"] ?? "Manager";

// Get the 10 most recent customer orders
$order_stmt = $conn->query("
    SELECT
        order_number,
        customer_name,
        total_amount,
        order_status,
        created_at
    FROM orders
    ORDER BY created_at DESC
    LIMIT 10
");

$recent_orders = $order_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get the 10 most recent customer feedback submissions
$feedback_stmt = $conn->query("
    SELECT
        customer_name,
        subject,
        rating,
        status,
        created_at
    FROM feedback
    ORDER BY created_at DESC
    LIMIT 10
");

$recent_feedback = $feedback_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get the 10 most recent stock movements
$movement_stmt = $conn->query("
    SELECT
        products.product_name,
        stock_movements.movement_type,
        stock_movements.quantity,
        stock_movements.previous_stock,
        stock_movements.new_stock,
        stock_movements.notes,
        stock_movements.created_at
    FROM stock_movements
    INNER JOIN products
        ON stock_movements.product_id = products.id
    ORDER BY stock_movements.created_at DESC
    LIMIT 10
");

$recent_movements = $movement_stmt->fetchAll(PDO::FETCH_ASSOC);

// Record that this manager has viewed customer orders
$order_read_stmt = $conn->prepare("
    INSERT INTO order_notification_reads (manager_id, last_viewed_at)
    VALUES (?, NOW())
    ON DUPLICATE KEY UPDATE last_viewed_at = NOW()
");

$order_read_stmt->execute([$manager_id]);

// Record that this manager has viewed stock movements
$movement_read_stmt = $conn->prepare("
    INSERT INTO stock_movement_reads (manager_id, last_viewed_at)
    VALUES (?, NOW())
    ON DUPLICATE KEY UPDATE last_viewed_at = NOW()
");

$movement_read_stmt->execute([$manager_id]);

// Count new feedback submissions
$new_feedback_count = (int) $conn->query("
    SELECT COUNT(*)
    FROM feedback
    WHERE status = 'new'
")->fetchColumn();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Notifications | Stock Smart</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f7f5;
            color: #333;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .topbar {
            background: white;
            padding: 22px 25px;
            border-radius: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }

        .topbar h1 {
            color: #176b3a;
            margin-bottom: 6px;
        }

        .topbar p {
            color: #777;
        }

        .back-link {
            text-decoration: none;
            background: #198754;
            color: white;
            padding: 11px 17px;
            border-radius: 7px;
        }

        .notification-section {
            background: white;
            padding: 24px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }

        .section-heading {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            color: #176b3a;
        }

        .section-heading i {
            font-size: 21px;
        }

        .section-heading h2 {
            font-size: 20px;
        }

        .count {
            background: #e8f5ed;
            color: #176b3a;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
        }

        .notification-item {
            padding: 17px;
            border: 1px solid #eee;
            border-left: 4px solid #198754;
            border-radius: 8px;
            margin-bottom: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .notification-item:last-child {
            margin-bottom: 0;
        }

        .notification-item h3 {
            font-size: 15px;
            margin-bottom: 7px;
            color: #333;
        }

        .notification-item p {
            color: #777;
            font-size: 13px;
            line-height: 1.6;
        }

        .notification-item small {
            color: #888;
            font-size: 12px;
            white-space: nowrap;
        }

        .empty-message {
            color: #888;
            padding: 15px 0;
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 11px;
            text-transform: capitalize;
        }

        .pending {
            background: #fff3cd;
            color: #856404;
        }

        .processing {
            background: #cfe2ff;
            color: #084298;
        }

        .completed {
            background: #d1e7dd;
            color: #0f5132;
        }

        .new {
            background: #f8d7da;
            color: #842029;
        }

        .reviewed {
            background: #d1e7dd;
            color: #0f5132;
        }

        .movement-type {
            color: #176b3a;
            font-weight: bold;
            text-transform: capitalize;
        }

        footer {
            text-align: center;
            color: #888;
            padding: 25px 0;
        }

        @media (max-width: 600px) {
            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .notification-item {
                align-items: flex-start;
                flex-direction: column;
            }

            .notification-item small {
                white-space: normal;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <header class="topbar">
        <div>
            <h1>
                <i class="fa-solid fa-bell"></i>
                Notification Centre
            </h1>

            <p>
                Welcome, <?php echo htmlspecialchars($full_name); ?>.
                Here are your latest business activities.
            </p>
        </div>

        <a href="manager_dashboard.php" class="back-link">
            <i class="fa-solid fa-arrow-left"></i>
            Dashboard
        </a>
    </header>

    <!-- CUSTOMER ORDERS -->
    <section class="notification-section">

        <div class="section-heading">
            <i class="fa-solid fa-cart-shopping"></i>
            <h2>Recent Customer Orders</h2>

            <span class="count">
                <?php echo count($recent_orders); ?>
            </span>
        </div>

        <?php if (count($recent_orders) > 0): ?>

            <?php foreach ($recent_orders as $order): ?>

                <div class="notification-item">
                    <div>
                        <h3>
                            New Order:
                            <?php echo htmlspecialchars($order["order_number"]); ?>
                        </h3>

                        <p>
                            Customer:
                            <?php echo htmlspecialchars($order["customer_name"]); ?>
                        </p>

                        <p>
                            Amount:
                            ₦<?php echo number_format((float)$order["total_amount"], 2); ?>
                        </p>

                        <span class="status <?php echo htmlspecialchars($order["order_status"]); ?>">
                            <?php echo htmlspecialchars($order["order_status"]); ?>
                        </span>
                    </div>

                    <small>
                        <i class="fa-regular fa-clock"></i>
                        <?php echo date("d M Y, h:i A", strtotime($order["created_at"])); ?>
                    </small>
                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <p class="empty-message">No customer orders have been recorded yet.</p>

        <?php endif; ?>

        <p style="margin-top: 18px;">
            <a href="manage_orders.php">Manage Customer Orders</a>
        </p>

    </section>

    <!-- CUSTOMER FEEDBACK -->
    <section class="notification-section">

        <div class="section-heading">
            <i class="fa-solid fa-comments"></i>
            <h2>Customer Feedback</h2>

            <span class="count">
                <?php echo $new_feedback_count; ?> new
            </span>
        </div>

        <?php if (count($recent_feedback) > 0): ?>

            <?php foreach ($recent_feedback as $feedback): ?>

                <div class="notification-item">
                    <div>
                        <h3>
                            <?php echo htmlspecialchars($feedback["subject"]); ?>
                        </h3>

                        <p>
                            Customer:
                            <?php echo htmlspecialchars($feedback["customer_name"]); ?>
                        </p>

                        <p>
                            Rating:
                            <?php echo (int)$feedback["rating"]; ?>/5
                        </p>

                        <span class="status <?php echo htmlspecialchars($feedback["status"]); ?>">
                            <?php echo htmlspecialchars($feedback["status"]); ?>
                        </span>
                    </div>

                    <small>
                        <i class="fa-regular fa-clock"></i>
                        <?php echo date("d M Y, h:i A", strtotime($feedback["created_at"])); ?>
                    </small>
                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <p class="empty-message">No customer feedback has been submitted yet.</p>

        <?php endif; ?>

        <p style="margin-top: 18px;">
            <a href="manager_feedback.php">Review Customer Feedback</a>
        </p>

    </section>

    <!-- STOCK MOVEMENT HISTORY -->
    <section class="notification-section">

        <div class="section-heading">
            <i class="fa-solid fa-boxes-stacked"></i>
            <h2>Recent Stock Activities</h2>

            <span class="count">
                <?php echo count($recent_movements); ?>
            </span>
        </div>

        <?php if (count($recent_movements) > 0): ?>

            <?php foreach ($recent_movements as $movement): ?>

                <div class="notification-item">
                    <div>
                        <h3>
                            <?php echo htmlspecialchars($movement["product_name"]); ?>
                        </h3>

                        <p>
                            Activity:
                            <span class="movement-type">
                                <?php
                                echo htmlspecialchars(
                                    str_replace("_", " ", $movement["movement_type"])
                                );
                                ?>
                            </span>
                        </p>

                        <p>
                            Quantity changed:
                            <?php echo (int)$movement["quantity"]; ?>
                        </p>

                        <p>
                            Previous stock:
                            <?php echo (int)$movement["previous_stock"]; ?>
                            |
                            New stock:
                            <?php echo (int)$movement["new_stock"]; ?>
                        </p>

                        <?php if (!empty($movement["notes"])): ?>
                            <p>
                                Notes:
                                <?php echo htmlspecialchars($movement["notes"]); ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <small>
                        <i class="fa-regular fa-clock"></i>
                        <?php echo date("d M Y, h:i A", strtotime($movement["created_at"])); ?>
                    </small>
                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <p class="empty-message">No stock activities have been recorded yet.</p>

        <?php endif; ?>

        <p style="margin-top: 18px;">
            <a href="stock_movements.php">View Full Stock Movement History</a>
        </p>

    </section>

    <footer>
        &copy; <?php echo date("Y"); ?> Stock Smart. All Rights Reserved.
    </footer>

</div>

</body>
</html>
