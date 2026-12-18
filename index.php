
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Stock Smart | Inventory Management System</title>

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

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

        body {
            background: #f7faf7;
            color: #26352b;
            line-height: 1.6;
        }

        /* NAVIGATION */

        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 18px 7%;
            background: white;
            box-shadow: 0 2px 12px rgba(0,0,0,0.06);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #176b3a;
        }

        .logo i {
            font-size: 30px;
        }

        .logo h2 {
            font-size: 24px;
        }

        .logo span {
            color: #198754;
        }

        /* HAMBURGER BUTTON */

        .menu-toggle {
            background: #198754;
            color: white;
            border: none;
            width: 45px;
            height: 42px;
            border-radius: 6px;
            font-size: 22px;
            cursor: pointer;
            transition: 0.3s;
        }

        .menu-toggle:hover {
            background: #126b40;
        }

        /* MENU OVERLAY */

        .menu-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.45);
            opacity: 0;
            visibility: hidden;
            transition: 0.3s;
            z-index: 1998;
        }

        .menu-overlay.active {
            opacity: 1;
            visibility: visible;
        }

        /* SLIDING SIDE MENU */

        .side-menu {
            position: fixed;
            top: 0;
            right: -320px;
            width: 300px;
            max-width: 85%;
            height: 100vh;
            background: white;
            z-index: 1999;
            padding: 25px;
            box-shadow: -5px 0 20px rgba(0,0,0,0.12);
            transition: right 0.3s ease;
            overflow-y: auto;
        }

        .side-menu.active {
            right: 0;
        }

        .menu-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            color: #176b3a;
        }

        .menu-header h2 {
            font-size: 22px;
        }

        .close-menu {
            background: none;
            border: none;
            font-size: 28px;
            cursor: pointer;
            color: #333;
        }

        .side-menu a {
            display: block;
            padding: 13px 10px;
            color: #333;
            text-decoration: none;
            font-weight: 600;
            border-bottom: 1px solid #eee;
            transition: 0.3s;
        }

        .side-menu a:hover {
            color: #198754;
            background: #f0f8f2;
        }

        .side-menu a i {
            width: 25px;
            color: #198754;
        }

        /* HERO SECTION */

        .hero {
            min-height: 570px;
            padding: 90px 7%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 40px;
            background: linear-gradient(120deg, #e9f7ed, #f7faf7);
        }

        .hero-content {
            max-width: 600px;
        }

        .hero-label {
            display: inline-block;
            background: #d4efdc;
            color: #176b3a;
            padding: 8px 15px;
            border-radius: 30px;
            font-size: 13px;
            font-weight: bold;
            margin-bottom: 20px;
        }

        .hero-content h1 {
            font-size: 48px;
            line-height: 1.2;
            color: #174d30;
            margin-bottom: 22px;
        }

        .hero-content h1 span {
            color: #198754;
        }

        .hero-content p {
            font-size: 17px;
            color: #647067;
            margin-bottom: 30px;
        }

        .hero-buttons {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }

        .primary-btn,
        .secondary-btn {
            display: inline-block;
            text-decoration: none;
            padding: 14px 25px;
            border-radius: 7px;
            font-weight: bold;
            transition: 0.3s;
        }

        .primary-btn {
            background: #198754;
            color: white;
        }

        .primary-btn:hover {
            background: #126b40;
        }

        .secondary-btn {
            border: 2px solid #198754;
            color: #198754;
        }

        .secondary-btn:hover {
            background: #e1f3e7;
        }

        .hero-image {
            flex: 1;
            max-width: 500px;
        }

        .hero-image img {
            width: 100%;
            border-radius: 18px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.12);
        }

        /* FEATURES */

        .features {
            padding: 80px 7%;
            text-align: center;
        }

        .section-heading {
            max-width: 650px;
            margin: 0 auto 45px;
        }

        .section-heading h2 {
            font-size: 34px;
            color: #174d30;
            margin-bottom: 12px;
        }

        .section-heading p {
            color: #718078;
        }

        .feature-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 25px;
        }

        .feature-card {
            background: white;
            padding: 30px 22px;
            border-radius: 12px;
            box-shadow: 0 4px 18px rgba(0,0,0,0.05);
            transition: 0.3s;
        }

        .feature-card:hover {
            transform: translateY(-7px);
        }

        .feature-card i {
            font-size: 35px;
            color: #198754;
            margin-bottom: 18px;
        }

        .feature-card h3 {
            color: #174d30;
            margin-bottom: 12px;
        }

        .feature-card p {
            color: #718078;
            font-size: 14px;
        }

        /* HOW IT WORKS */

        .how-it-works {
            padding: 80px 7%;
            background: #eaf5ed;
            text-align: center;
        }

        .roles-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 25px;
            margin-top: 40px;
        }

        .role-card {
            background: white;
            padding: 30px;
            border-radius: 12px;
            text-align: left;
            box-shadow: 0 4px 15px rgba(0,0,0,0.04);
        }

        .role-card i {
            color: #198754;
            font-size: 30px;
            margin-bottom: 15px;
        }

        .role-card h3 {
            color: #174d30;
            margin-bottom: 12px;
        }

        .role-card p {
            color: #718078;
            font-size: 14px;
        }

        /* CALL TO ACTION */

        .cta {
            padding: 75px 7%;
            text-align: center;
            background: #176b3a;
            color: white;
        }

        .cta h2 {
            font-size: 32px;
            margin-bottom: 15px;
        }

        .cta p {
            margin-bottom: 25px;
            color: #e2f1e6;
        }

        .cta a {
            display: inline-block;
            background: white;
            color: #176b3a;
            padding: 13px 25px;
            border-radius: 7px;
            text-decoration: none;
            font-weight: bold;
        }

        /* FOOTER */

        footer {
            background: #123c27;
            color: white;
            padding: 30px 7%;
            text-align: center;
        }

        footer p {
            font-size: 14px;
            color: #d4e4d9;
        }

        /* RESPONSIVE DESIGN */

        @media (max-width: 850px) {
            .hero {
                flex-direction: column;
                text-align: center;
                padding-top: 65px;
            }

            .hero-content h1 {
                font-size: 38px;
            }

            .hero-buttons {
                justify-content: center;
            }

            .hero-image {
                max-width: 550px;
            }
        }

        @media (max-width: 550px) {
            .hero-content h1 {
                font-size: 32px;
            }

            .section-heading h2 {
                font-size: 27px;
            }
        }
    </style>
</head>

<body>

<!-- NAVIGATION BAR -->

<header class="navbar">

    <div class="logo">
        <i class="fa-solid fa-cube"></i>
        <h2>Stock <span>Smart</span></h2>
    </div>

    <button class="menu-toggle" id="menuToggle"
            aria-label="Open navigation menu"
            aria-expanded="false">
        <i class="fa-solid fa-bars"></i>
    </button>

</header>

<!-- MENU OVERLAY -->

<div class="menu-overlay" id="menuOverlay"></div>

<!-- SLIDING SIDE MENU -->

<nav class="side-menu" id="sideMenu">

    <div class="menu-header">
        <h2>Stock Smart</h2>

        <button class="close-menu" id="closeMenu"
                aria-label="Close navigation menu">
            &times;
        </button>
    </div>

    <a href="index.php">
        <i class="fa-solid fa-house"></i> Home
    </a>

    <a href="index.php#features">
        <i class="fa-solid fa-star"></i> Features
    </a>

    <a href="index.php#about">
        <i class="fa-solid fa-circle-info"></i> About
    </a>

    <a href="index.php#roles">
        <i class="fa-solid fa-users"></i> Our Team Roles
    </a>

    <a href="shop.php">
        <i class="fa-solid fa-cart-shopping"></i> Shop Products
    </a>

    <a href="cart.php">
        <i class="fa-solid fa-basket-shopping"></i> My Cart
    </a>

    <a href="customer_register.php">
        <i class="fa-solid fa-user-plus"></i> Create Customer Account
    </a>

    <a href="customer_login.php">
        <i class="fa-solid fa-user"></i> Customer Sign In
    </a>

    <a href="track_order.php">
        <i class="fa-solid fa-location-dot"></i> Track My Order
    </a>

    <a href="feedback.php">
        <i class="fa-solid fa-comments"></i> Feedback
    </a>

    <a href="login.php">
        <i class="fa-solid fa-lock"></i> Staff Login
    </a>

</nav>

<!-- HERO SECTION -->

<section class="hero">

    <div class="hero-content">

        <span class="hero-label">
            SMART INVENTORY MANAGEMENT
        </span>

        <h1>
            Smarter Inventory Management,
            <span>Greater Business Growth.</span>
        </h1>

        <p>
            Take control of your inventory with Stock Smart.
            Manage products, monitor stock levels, track sales
            and make better business decisions from one platform.
        </p>

        <div class="hero-buttons">

            <a href="login.php" class="primary-btn">
                Get Started
                <i class="fa-solid fa-arrow-right"></i>
            </a>

            <a href="#features" class="secondary-btn">
                Explore Features
            </a>

            <a href="track_order.php" class="secondary-btn">
                <i class="fa-solid fa-location-dot"></i>
                Track Your Order
            </a>

        </div>

    </div>

    <div class="hero-image">

        <img
            src="images/shopping front.jpeg"
            alt="Business inventory and sales management"
        >

    </div>

</section>

<!-- FEATURES SECTION -->

<section class="features" id="features">

    <div class="section-heading">

        <h2>Powerful Features for Better Business Management</h2>

        <p>
            Everything you need to manage your products,
            inventory and sales more efficiently.
        </p>

    </div>

    <div class="feature-grid">

        <div class="feature-card">
            <i class="fa-solid fa-boxes-stacked"></i>
            <h3>Product Management</h3>
            <p>
                Add, update, delete and organize products
                in your business inventory.
            </p>
        </div>

        <div class="feature-card">
            <i class="fa-solid fa-chart-column"></i>
            <h3>Stock Monitoring</h3>
            <p>
                Monitor available quantities and keep track
                of products in your inventory.
            </p>
        </div>

        <div class="feature-card">
            <i class="fa-solid fa-bell"></i>
            <h3>Low Stock Alerts</h3>
            <p>
                Identify products that are running low
                and need to be restocked.
            </p>
        </div>

        <div class="feature-card">
            <i class="fa-solid fa-receipt"></i>
            <h3>Sales Tracking</h3>
            <p>
                Record customer purchases, calculate totals
                and generate sales receipts.
            </p>
        </div>

        <div class="feature-card">
            <i class="fa-solid fa-chart-line"></i>
            <h3>Business Analytics</h3>
            <p>
                View sales reports, revenue performance
                and product sales trends.
            </p>
        </div>

        <div class="feature-card">
            <i class="fa-solid fa-users"></i>
            <h3>User Management</h3>
            <p>
                Manage administrators, managers and
                sales representatives with different roles.
            </p>
        </div>

    </div>

</section>

<!-- ABOUT SECTION -->

<section class="how-it-works" id="about">

    <div class="section-heading">

        <h2>About Stock Smart</h2>

        <p>
            Stock Smart is an inventory management system
            designed to help businesses organize their products,
            monitor stock movements and manage sales activities
            efficiently.
        </p>

    </div>

</section>

<!-- USER ROLES SECTION -->

<section class="features" id="roles">

    <div class="section-heading">

        <h2>Designed for Every Team Member</h2>

        <p>
            Stock Smart provides different levels of access
            to support business operations.
        </p>

    </div>

    <div class="roles-grid">

        <div class="role-card">
            <i class="fa-solid fa-user-shield"></i>
            <h3>Administrator</h3>
            <p>
                Manages user accounts, oversees the system
                and monitors overall business activities.
            </p>
        </div>

        <div class="role-card">
            <i class="fa-solid fa-user-tie"></i>
            <h3>Manager</h3>
            <p>
                Manages products, monitors inventory,
                checks stock alerts and reviews sales performance.
            </p>
        </div>

        <div class="role-card">
            <i class="fa-solid fa-cash-register"></i>
            <h3>Sales Representative</h3>
            <p>
                Views available products, records customer
                purchases and generates receipts.
            </p>
        </div>

        <div class="role-card">
            <i class="fa-solid fa-money-check-dollar"></i>
            <h3>Cashier</h3>
            <p>
                Confirms customer payments and authorizes
                the release of purchased products.
            </p>
        </div>

        <div class="role-card">
            <i class="fa-solid fa-calculator"></i>
            <h3>Accounts Officer</h3>
            <p>
                Manages income, expenses, supplier payments,
                staff payments and financial reports.
            </p>
        </div>

    </div>

</section>

<!-- CALL TO ACTION -->

<section class="cta">

    <h2>Take Control of Your Inventory Today</h2>

    <p>
        Make inventory management easier, smarter
        and more organized with Stock Smart.
    </p>

    <a href="login.php">
        Access Stock Smart
        <i class="fa-solid fa-arrow-right"></i>
    </a>

</section>

<!-- FOOTER -->

<footer>

    <p>
        &copy; <?php echo date("Y"); ?> Stock Smart.
        All Rights Reserved.
    </p>

    <p>
        Smarter Inventory Management, Greater Business Growth.
    </p>

</footer>

<!-- MENU JAVASCRIPT -->

<script>

    const menuToggle = document.getElementById("menuToggle");
    const sideMenu = document.getElementById("sideMenu");
    const menuOverlay = document.getElementById("menuOverlay");
    const closeMenu = document.getElementById("closeMenu");

    function openMenu() {
        sideMenu.classList.add("active");
        menuOverlay.classList.add("active");
        menuToggle.setAttribute("aria-expanded", "true");
    }

    function closeSideMenu() {
        sideMenu.classList.remove("active");
        menuOverlay.classList.remove("active");
        menuToggle.setAttribute("aria-expanded", "false");
    }

    menuToggle.addEventListener("click", openMenu);

    closeMenu.addEventListener("click", closeSideMenu);

    menuOverlay.addEventListener("click", closeSideMenu);

    document.querySelectorAll(".side-menu a").forEach(link => {
        link.addEventListener("click", closeSideMenu);
    });

    document.addEventListener("keydown", function(event) {
        if (event.key === "Escape") {
            closeSideMenu();
        }
    });

</script>

</body>
</html>
