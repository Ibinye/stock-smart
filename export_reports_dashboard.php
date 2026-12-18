
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only administrators and managers can access this page
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["administrator", "manager"], true)
) {
    header("Location: login.php");
    exit;
}

$full_name = $_SESSION["full_name"] ?? "User";

$dashboard_link = $_SESSION["role"] === "administrator"
    ? "admin_dashboard.php"
    : "manager_dashboard.php";
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Export Reports | Stock Smart</title>

    <link rel="stylesheet" href="css/dashboard.css">

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            background: #f4f8f5;
            font-family: Arial, sans-serif;
        }

        .main-content {
            padding-bottom: 40px;
        }

        .export-intro {
            padding: 25px;
            margin: 20px 25px;
            background: white;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
        }

        .export-intro h2 {
            color: #176b3a;
            margin-bottom: 10px;
        }

        .export-intro p {
            color: #666;
            line-height: 1.6;
        }

        .export-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 22px;
            padding: 0 25px;
        }

        .export-card {
            background: white;
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.05);
            transition: 0.3s;
        }

        .export-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 7px 20px rgba(0,0,0,0.09);
        }

        .export-icon {
            width: 55px;
            height: 55px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #e8f5ec;
            color: #198754;
            border-radius: 12px;
            font-size: 24px;
            margin-bottom: 18px;
        }

        .export-card h3 {
            color: #176b3a;
            margin-bottom: 10px;
        }

        .export-card p {
            color: #666;
            line-height: 1.6;
            min-height: 50px;
            margin-bottom: 20px;
        }

        .download-button {
            display: inline-block;
            background: #198754;
            color: white;
            padding: 11px 18px;
            border-radius: 7px;
            text-decoration: none;
            font-size: 14px;
            transition: 0.3s;
        }

        .download-button:hover {
            background: #146c43;
        }

        .download-button i {
            margin-right: 7px;
        }

        .back-button {
            display: inline-block;
            background: #176b3a;
            color: white;
            padding: 10px 16px;
            border-radius: 6px;
            text-decoration: none;
        }

        .back-button:hover {
            background: #12552e;
        }

        .format-note {
            margin: 25px;
            padding: 17px;
            background: #e8f5ec;
            color: #176b3a;
            border-radius: 9px;
            line-height: 1.6;
        }

        @media(max-width: 750px) {
            .export-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="dashboard-container">

    <main class="main-content">

        <!-- Page Header -->
        <div class="topbar">
            <h1>Export Reports</h1>

            <span>
                Welcome,
                <?php echo htmlspecialchars($full_name); ?>
            </span>
        </div>

        <!-- Back to Dashboard -->
        <div style="display:flex; justify-content:flex-end; padding:20px 25px;">

            <a href="<?php echo $dashboard_link; ?>" class="back-button">
                <i class="fa-solid fa-arrow-left"></i>
                Back to Dashboard
            </a>

        </div>

        <!-- Introduction -->
        <div class="export-intro">

            <h2>
                <i class="fa-solid fa-file-export"></i>
                Download Business Reports
            </h2>

            <p>
                Welcome to the Stock Smart Export Reports Centre.
                Select the report you want to download.
                Your reports will be generated in CSV format,
                which can be opened using Microsoft Excel.
            </p>

        </div>

        <!-- Export Cards -->
        <div class="export-grid">

            <!-- Product Report -->
            <div class="export-card">

                <div class="export-icon">
                    <i class="fa-solid fa-boxes-stacked"></i>
                </div>

                <h3>Product Report</h3>

                <p>
                    Download product information, categories,
                    prices and available stock quantities.
                </p>

                <a href="export_reports.php?type=products"
                   class="download-button">

                    <i class="fa-solid fa-download"></i>
                    Download Products
                </a>

            </div>

            <!-- Sales Report -->
            <div class="export-card">

                <div class="export-icon">
                    <i class="fa-solid fa-chart-line"></i>
                </div>

                <h3>Sales Report</h3>

                <p>
                    Download sales transactions, receipt numbers,
                    sales representatives and revenue records.
                </p>

                <a href="export_reports.php?type=sales"
                   class="download-button">

                    <i class="fa-solid fa-download"></i>
                    Download Sales
                </a>

            </div>

            <!-- Customer Orders Report -->
            <div class="export-card">

                <div class="export-icon">
                    <i class="fa-solid fa-cart-shopping"></i>
                </div>

                <h3>Customer Orders Report</h3>

                <p>
                    Download customer details, order numbers,
                    payment information and order statuses.
                </p>

                <a href="export_reports.php?type=orders"
                   class="download-button">

                    <i class="fa-solid fa-download"></i>
                    Download Orders
                </a>

            </div>

            <!-- Stock Movement Report -->
            <div class="export-card">

                <div class="export-icon">
                    <i class="fa-solid fa-arrows-rotate"></i>
                </div>

                <h3>Stock Movement Report</h3>

                <p>
                    Download stock addition and removal history,
                    previous quantities and updated stock levels.
                </p>

                <a href="export_reports.php?type=stock_movements"
                   class="download-button">

                    <i class="fa-solid fa-download"></i>
                    Download Stock History
                </a>

            </div>

        </div>

        <!-- Information -->
        <div class="format-note">

            <i class="fa-solid fa-circle-info"></i>

            <strong>Report Format:</strong>

            All reports are downloaded as CSV files.
            You can open them in Microsoft Excel or Google Sheets.
        </div>

    </main>

</div>

</body>
</html>
