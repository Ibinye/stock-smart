
<?php
session_start();

// Protect the dashboard from users who are not logged in
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$full_name = $_SESSION["full_name"];
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard | Stock Smart</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <link rel="stylesheet" href="css/dashboard.css">
</head>

<body>

<div class="dashboard-container">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="sidebar-brand">
            <i class="fa-solid fa-cube"></i>
            <h2>Stock <span>Smart</span></h2>
        </div>

        <p class="menu-heading">MAIN MENU</p>

        <nav>
            <a href="dashboard.php" class="active">
                <i class="fa-solid fa-house"></i>
                Dashboard
            </a>

            <a href="add_product.php">
                <i class="fa-solid fa-plus"></i>
                Add Product
            </a>

            <a href="manage_products.php">
                <i class="fa-solid fa-boxes-stacked"></i>
                Manage Products
            </a>

            <a href="stock_levels.php">
                <i class="fa-solid fa-chart-column"></i>
                Stock Levels
            </a>

            <a href="low_stock.php">
                <i class="fa-solid fa-triangle-exclamation"></i>
                Low Stock Alerts
            </a>
        </nav>

        <div class="sidebar-bottom">
            <a href="logout.php">
                <i class="fa-solid fa-right-from-bracket"></i>
                Logout
            </a>
        </div>

    </aside>


    <!-- MAIN CONTENT -->
    <main class="main-content">

        <header class="topbar">

            <div>
                <h1>Dashboard</h1>
                <p>Welcome to your inventory management system.</p>
            </div>

            <div class="user-profile">
                <i class="fa-solid fa-circle-user"></i>
                <span><?php echo htmlspecialchars($full_name); ?></span>
            </div>

        </header>


        <section class="welcome-banner">

            <div>
                <h2>Welcome back, <?php echo htmlspecialchars($full_name); ?>!</h2>

                <p>
                    Here's an overview of your inventory.
                    Manage your products and monitor your stock easily.
                </p>
            </div>

            <i class="fa-solid fa-boxes-stacked"></i>

        </section>


        <!-- SUMMARY CARDS -->
        <section class="stats-grid">

            <div class="stat-card">
                <div class="stat-icon green">
                    <i class="fa-solid fa-box"></i>
                </div>
                <h3>Total Products</h3>
                <h2>0</h2>
                <p>Products registered</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon blue">
                    <i class="fa-solid fa-layer-group"></i>
                </div>
                <h3>Total Stock</h3>
                <h2>0</h2>
                <p>Units available</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon orange">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                </div>
                <h3>Low Stock</h3>
                <h2>0</h2>
                <p>Products running low</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon red">
                    <i class="fa-solid fa-box-open"></i>
                </div>
                <h3>Out of Stock</h3>
                <h2>0</h2>
                <p>Products unavailable</p>
            </div>

        </section>


        <!-- QUICK ACTIONS -->
        <section class="quick-actions">

            <h2>Quick Actions</h2>

            <div class="action-grid">

                <a href="add_product.php" class="action-card">
                    <i class="fa-solid fa-plus"></i>
                    <h3>Add New Product</h3>
                    <p>Register a new product in your inventory.</p>
                </a>

                <a href="manage_products.php" class="action-card">
                    <i class="fa-solid fa-boxes-stacked"></i>
                    <h3>Manage Products</h3>
                    <p>View, update and delete product details.</p>
                </a>

                <a href="stock_levels.php" class="action-card">
                    <i class="fa-solid fa-chart-line"></i>
                    <h3>View Stock Levels</h3>
                    <p>Monitor available stock in your business.</p>
                </a>

                <a href="low_stock.php" class="action-card">
                    <i class="fa-solid fa-bell"></i>
                    <h3>Low Stock Reports</h3>
                    <p>Identify products that need restocking.</p>
                </a>

            </div>

        </section>

        <footer class="dashboard-footer">
            &copy; <?php echo date("Y"); ?> Stock Smart.
        </footer>

    </main>

</div>

</body>
</html>
