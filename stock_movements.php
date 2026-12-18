
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only administrators and managers can view stock history
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["administrator", "manager"], true)
) {
    header("Location: login.php");
    exit;
}

// Record that the current manager has viewed stock movement history
$manager_id = (int) $_SESSION["user_id"];

$read_stmt = $conn->prepare("
    INSERT INTO stock_movement_reads (manager_id, last_viewed_at)
    VALUES (?, NOW())
    ON DUPLICATE KEY UPDATE last_viewed_at = NOW()
");

$read_stmt->execute([$manager_id]);

$search = trim($_GET["search"] ?? "");
$movement_filter = $_GET["movement_type"] ?? "";

$allowed_types = [
    "stock_added",
    "stock_removed",
    "order_completed",
    "stock_adjusted"
];

if (!in_array($movement_filter, $allowed_types, true)) {
    $movement_filter = "";
}

$sql = "
    SELECT
        sm.*,
        p.product_name,
        u.full_name
    FROM stock_movements sm
    LEFT JOIN products p ON sm.product_id = p.id
    LEFT JOIN users u ON sm.user_id = u.id
    WHERE 1 = 1
";

$params = [];

if ($search !== "") {
    $sql .= "
        AND (
            p.product_name LIKE ?
            OR sm.notes LIKE ?
            OR u.full_name LIKE ?
        )
    ";

    $term = "%" . $search . "%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

if ($movement_filter !== "") {
    $sql .= " AND sm.movement_type = ?";
    $params[] = $movement_filter;
}

$sql .= " ORDER BY sm.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->execute($params);
$movements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Summary statistics
$total_stmt = $conn->query("
    SELECT
        COUNT(*) AS total_movements,
        SUM(CASE WHEN movement_type = 'stock_added' THEN 1 ELSE 0 END) AS stock_added,
        SUM(CASE WHEN movement_type = 'stock_removed' THEN 1 ELSE 0 END) AS stock_removed,
        SUM(CASE WHEN movement_type = 'order_completed' THEN 1 ELSE 0 END) AS order_completed
    FROM stock_movements
");

$stats = $total_stmt->fetch(PDO::FETCH_ASSOC);

function movementLabel($type) {
    $labels = [
        "stock_added" => "Stock Added",
        "stock_removed" => "Stock Removed",
        "order_completed" => "Order Completed",
        "stock_adjusted" => "Stock Adjusted"
    ];

    return $labels[$type] ?? "Unknown";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Stock Movement History | Stock Smart</title>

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
            background: #f4f8f4;
            color: #26352b;
        }

        .container {
            max-width: 1250px;
            margin: 35px auto;
            padding: 20px;
        }

        .header {
            margin-bottom: 25px;
        }

        .header h1 {
            color: #176b3a;
            margin-bottom: 8px;
        }

        .header p {
            color: #777;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .stat-card h3 {
            font-size: 14px;
            color: #777;
            margin-bottom: 12px;
        }

        .stat-card p {
            font-size: 27px;
            font-weight: bold;
            color: #176b3a;
        }

        .filter-box {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 25px;
        }

        .filter-box form {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        input, select {
            padding: 12px;
            border: 1px solid #ddd;
            border-radius: 6px;
            flex: 1;
            min-width: 180px;
        }

        button {
            background: #176b3a;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 6px;
            cursor: pointer;
        }

        .table-box {
            background: white;
            padding: 20px;
            border-radius: 10px;
            overflow-x: auto;
        }

        .table-box h2 {
            margin-bottom: 20px;
            color: #176b3a;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 900px;
        }

        th, td {
            padding: 14px;
            border-bottom: 1px solid #eee;
            text-align: left;
            font-size: 14px;
        }

        th {
            background: #eef7f0;
            color: #176b3a;
        }

        .type {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .added {
            background: #dff5e5;
            color: #176b3a;
        }

        .removed {
            background: #ffe5e5;
            color: #b42318;
        }

        .completed {
            background: #e5edff;
            color: #2456a6;
        }

        .adjusted {
            background: #fff1d6;
            color: #946200;
        }

        .empty {
            text-align: center;
            padding: 30px;
            color: #777;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #176b3a;
            text-decoration: none;
            font-weight: bold;
        }

        @media (max-width: 800px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 500px) {
            .stats {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <a href="<?php echo ($_SESSION["role"] === "administrator")
        ? "admin_dashboard.php"
        : "manager_dashboard.php"; ?>"
       class="back-link">
        <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
    </a>

    <div class="header">
        <h1><i class="fa-solid fa-clock-rotate-left"></i>
            Stock Movement History
        </h1>
        <p>Monitor every recorded addition and removal of product stock.</p>
    </div>

    <div class="stats">

        <div class="stat-card">
            <h3>Total Movements</h3>
            <p><?php echo (int)($stats["total_movements"] ?? 0); ?></p>
        </div>

        <div class="stat-card">
            <h3>Stock Additions</h3>
            <p><?php echo (int)($stats["stock_added"] ?? 0); ?></p>
        </div>

        <div class="stat-card">
            <h3>Stock Removals</h3>
            <p><?php echo (int)($stats["stock_removed"] ?? 0); ?></p>
        </div>

        <div class="stat-card">
            <h3>Completed Orders</h3>
            <p><?php echo (int)($stats["order_completed"] ?? 0); ?></p>
        </div>

    </div>

    <div class="filter-box">
        <form method="GET">

            <input
                type="text"
                name="search"
                placeholder="Search product, staff or order number"
                value="<?php echo htmlspecialchars($search, ENT_QUOTES, "UTF-8"); ?>"
            >

            <select name="movement_type">
                <option value="">All Movement Types</option>

                <option value="stock_added"
                    <?php echo $movement_filter === "stock_added" ? "selected" : ""; ?>>
                    Stock Added
                </option>

                <option value="stock_removed"
                    <?php echo $movement_filter === "stock_removed" ? "selected" : ""; ?>>
                    Stock Removed
                </option>

                <option value="order_completed"
                    <?php echo $movement_filter === "order_completed" ? "selected" : ""; ?>>
                    Order Completed
                </option>

                <option value="stock_adjusted"
                    <?php echo $movement_filter === "stock_adjusted" ? "selected" : ""; ?>>
                    Stock Adjusted
                </option>
            </select>

            <button type="submit">
                <i class="fa-solid fa-filter"></i> Filter
            </button>

            <a href="stock_movements.php"
               style="padding:12px; color:#176b3a; text-decoration:none;">
                Clear
            </a>

        </form>
    </div>

    <div class="table-box">

        <h2>Movement Records</h2>

        <table>
            <thead>
                <tr>
                    <th>#</th>
                    <th>Product</th>
                    <th>Movement Type</th>
                    <th>Quantity</th>
                    <th>Previous Stock</th>
                    <th>New Stock</th>
                    <th>Staff</th>
                    <th>Notes</th>
                    <th>Date</th>
                </tr>
            </thead>

            <tbody>

            <?php if (count($movements) > 0): ?>

                <?php foreach ($movements as $movement): ?>

                    <?php
                    $type_class = "adjusted";

                    if ($movement["movement_type"] === "stock_added") {
                        $type_class = "added";
                    } elseif ($movement["movement_type"] === "stock_removed") {
                        $type_class = "removed";
                    } elseif ($movement["movement_type"] === "order_completed") {
                        $type_class = "completed";
                    }
                    ?>

                    <tr>
                        <td><?php echo (int)$movement["id"]; ?></td>

                        <td>
                            <?php echo htmlspecialchars(
                                $movement["product_name"] ?? "Unavailable product",
                                ENT_QUOTES,
                                "UTF-8"
                            ); ?>
                        </td>

                        <td>
                            <span class="type <?php echo $type_class; ?>">
                                <?php echo htmlspecialchars(
                                    movementLabel($movement["movement_type"]),
                                    ENT_QUOTES,
                                    "UTF-8"
                                ); ?>
                            </span>
                        </td>

                        <td><?php echo (int)$movement["quantity"]; ?></td>
                        <td><?php echo (int)$movement["previous_stock"]; ?></td>
                        <td><?php echo (int)$movement["new_stock"]; ?></td>

                        <td>
                            <?php echo htmlspecialchars(
                                $movement["full_name"] ?? "Customer order",
                                ENT_QUOTES,
                                "UTF-8"
                            ); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars(
                                $movement["notes"] ?? "-",
                                ENT_QUOTES,
                                "UTF-8"
                            ); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars(
                                $movement["created_at"],
                                ENT_QUOTES,
                                "UTF-8"
                            ); ?>
                        </td>
                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="9" class="empty">
                        No stock movement records found.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>
        </table>

    </div>

</div>

</body>
</html>
