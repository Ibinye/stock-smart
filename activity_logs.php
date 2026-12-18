
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only administrators can view system activity logs
if (
    !isset($_SESSION["user_id"]) ||
    ($_SESSION["role"] ?? "") !== "administrator"
) {
    header("Location: login.php");
    exit;
}

$search = trim($_GET["search"] ?? "");
$activity_filter = trim($_GET["activity_type"] ?? "");

// Get available activity types for the filter
$type_stmt = $conn->query("
    SELECT DISTINCT activity_type
    FROM activity_logs
    ORDER BY activity_type ASC
");

$activity_types = $type_stmt->fetchAll(PDO::FETCH_COLUMN);

// Build activity log query
$sql = "
    SELECT
        activity_logs.*,
        users.full_name,
        users.username
    FROM activity_logs
    LEFT JOIN users
        ON activity_logs.user_id = users.id
    WHERE 1 = 1
";

$params = [];

if ($search !== "") {
    $sql .= "
        AND (
            users.full_name LIKE ?
            OR users.username LIKE ?
            OR activity_logs.description LIKE ?
            OR activity_logs.ip_address LIKE ?
        )
    ";

    $search_value = "%" . $search . "%";

    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
    $params[] = $search_value;
}

if ($activity_filter !== "") {
    $sql .= " AND activity_logs.activity_type = ?";
    $params[] = $activity_filter;
}

$sql .= " ORDER BY activity_logs.created_at DESC LIMIT 200";

$stmt = $conn->prepare($sql);
$stmt->execute($params);

$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Activity statistics
$total_stmt = $conn->query("
    SELECT COUNT(*) FROM activity_logs
");
$total_activities = (int) $total_stmt->fetchColumn();

$today_stmt = $conn->query("
    SELECT COUNT(*)
    FROM activity_logs
    WHERE DATE(created_at) = CURDATE()
");
$today_activities = (int) $today_stmt->fetchColumn();

$login_stmt = $conn->query("
    SELECT COUNT(*)
    FROM activity_logs
    WHERE activity_type = 'Login'
");
$total_logins = (int) $login_stmt->fetchColumn();

$logout_stmt = $conn->query("
    SELECT COUNT(*)
    FROM activity_logs
    WHERE activity_type = 'Logout'
");
$total_logouts = (int) $logout_stmt->fetchColumn();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>System Activity Logs | Stock Smart</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <link rel="stylesheet" href="css/style.css">

    <style>
        .activity-page {
            padding: 30px;
        }

        .activity-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .activity-header h1 {
            color: #183b2b;
            margin-bottom: 6px;
        }

        .activity-header p {
            color: #718078;
        }

        .back-button {
            background: #e8f5ed;
            color: #198754;
            padding: 11px 18px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
        }

        .activity-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .activity-stat {
            background: #ffffff;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .activity-stat i {
            color: #198754;
            font-size: 22px;
            margin-bottom: 12px;
        }

        .activity-stat h3 {
            color: #183b2b;
            font-size: 25px;
            margin-bottom: 5px;
        }

        .activity-stat p {
            color: #718078;
            font-size: 13px;
        }

        .activity-panel {
            background: #ffffff;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
            margin-bottom: 22px;
        }

        .activity-filters {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .activity-filters input,
        .activity-filters select {
            padding: 12px;
            border: 1px solid #dce5df;
            border-radius: 8px;
            min-width: 200px;
        }

        .filter-button {
            background: #198754;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            cursor: pointer;
        }

        .reset-button {
            background: #edf2ef;
            color: #33483b;
            padding: 12px 18px;
            border-radius: 8px;
            text-decoration: none;
        }

        .activity-table-wrapper {
            overflow-x: auto;
        }

        .activity-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 900px;
        }

        .activity-table th,
        .activity-table td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #edf1ee;
            font-size: 13px;
        }

        .activity-table th {
            background: #f2f8f4;
            color: #365442;
        }

        .activity-table td {
            color: #52635a;
        }

        .activity-badge {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            background: #e8f5ed;
            color: #198754;
            font-size: 12px;
            font-weight: 600;
        }

        .empty-activity {
            text-align: center;
            padding: 35px;
            color: #718078;
        }

        @media (max-width: 900px) {
            .activity-stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 550px) {
            .activity-page {
                padding: 15px;
            }

            .activity-stats {
                grid-template-columns: 1fr;
            }
        }
    </style>

</head>

<body>

<main class="activity-page">

    <div class="activity-header">

        <div>
            <h1>
                <i class="fa-solid fa-clock-rotate-left"></i>
                System Activity Logs
            </h1>

            <p>Monitor important activities performed across Stock Smart.</p>
        </div>

        <a href="admin_dashboard.php" class="back-button">
            <i class="fa-solid fa-arrow-left"></i>
            Back to Dashboard
        </a>

    </div>

    <!-- ACTIVITY STATISTICS -->
    <section class="activity-stats">

        <div class="activity-stat">
            <i class="fa-solid fa-list-check"></i>
            <h3><?php echo number_format($total_activities); ?></h3>
            <p>Total Activities</p>
        </div>

        <div class="activity-stat">
            <i class="fa-solid fa-calendar-day"></i>
            <h3><?php echo number_format($today_activities); ?></h3>
            <p>Activities Today</p>
        </div>

        <div class="activity-stat">
            <i class="fa-solid fa-right-to-bracket"></i>
            <h3><?php echo number_format($total_logins); ?></h3>
            <p>Total Logins</p>
        </div>

        <div class="activity-stat">
            <i class="fa-solid fa-right-from-bracket"></i>
            <h3><?php echo number_format($total_logouts); ?></h3>
            <p>Total Logouts</p>
        </div>

    </section>

    <!-- SEARCH AND FILTER -->
    <section class="activity-panel">

        <h3>Search Activity</h3>

        <br>

        <form method="GET" action="activity_logs.php"
              class="activity-filters">

            <input
                type="text"
                name="search"
                placeholder="Search staff, description or IP..."
                value="<?php echo htmlspecialchars($search); ?>"
            >

            <select name="activity_type">

                <option value="">All Activity Types</option>

                <?php foreach ($activity_types as $type): ?>

                    <option
                        value="<?php echo htmlspecialchars($type); ?>"
                        <?php echo $activity_filter === $type ? "selected" : ""; ?>
                    >
                        <?php echo htmlspecialchars($type); ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <button type="submit" class="filter-button">
                <i class="fa-solid fa-filter"></i>
                Filter
            </button>

            <a href="activity_logs.php" class="reset-button">
                Reset
            </a>

        </form>

    </section>

    <!-- ACTIVITY TABLE -->
    <section class="activity-panel">

        <h3>Recent System Activities</h3>

        <br>

        <div class="activity-table-wrapper">

            <table class="activity-table">

                <thead>

                    <tr>
                        <th>Staff Member</th>
                        <th>Activity Type</th>
                        <th>Description</th>
                        <th>IP Address</th>
                        <th>Date &amp; Time</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (count($logs) > 0): ?>

                        <?php foreach ($logs as $log): ?>

                            <tr>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $log["full_name"] ?? "Deleted User"
                                    );
                                    ?>
                                </td>

                                <td>
                                    <span class="activity-badge">
                                        <?php
                                        echo htmlspecialchars($log["activity_type"]);
                                        ?>
                                    </span>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars($log["description"]);
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $log["ip_address"] ?? "Unavailable"
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars($log["created_at"]);
                                    ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="5" class="empty-activity">
                                No activity records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

        <p style="margin-top: 15px; color: #718078; font-size: 13px;">
            Showing a maximum of 200 recent activity records.
        </p>

    </section>

</main>

</body>
</html>
