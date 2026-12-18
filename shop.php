
<?php
session_start();
require_once "config/db.php";

// Get customer's search term
$search = trim($_GET["search"] ?? "");

// Get available products
if ($search !== "") {
    $stmt = $conn->prepare("
        SELECT id, product_name, image, category, quantity, price
        FROM products
        WHERE quantity > 0
        AND (product_name LIKE ? OR category LIKE ?)
        ORDER BY product_name ASC
    ");

    $term = "%" . $search . "%";
    $stmt->execute([$term, $term]);

} else {
    $stmt = $conn->query("
        SELECT id, product_name, image, category, quantity, price
        FROM products
        WHERE quantity > 0
        ORDER BY product_name ASC
    ");
}

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Initialise shopping cart
if (!isset($_SESSION["cart"])) {
    $_SESSION["cart"] = [];
}

$message = "";

// Add product to cart
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $product_id = filter_input(
        INPUT_POST,
        "product_id",
        FILTER_VALIDATE_INT
    );

    if ($product_id) {

        $stmt = $conn->prepare("
            SELECT id, product_name, quantity
            FROM products
            WHERE id = ?
        ");

        $stmt->execute([$product_id]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($product && $product["quantity"] > 0) {

            $current_cart_quantity =
                $_SESSION["cart"][$product_id] ?? 0;

            if ($current_cart_quantity < $product["quantity"]) {

                $_SESSION["cart"][$product_id] =
                    $current_cart_quantity + 1;

                $message = $product["product_name"] .
                    " added to your cart.";

            } else {
                $message = "You cannot add more than the available stock.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Shop Products | Stock Smart</title>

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

        body.menu-open {
            overflow: hidden;
        }

        /* Header */
        header {
            background: #176b3a;
            color: white;
            padding: 18px 7%;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            font-size: 25px;
            font-weight: bold;
        }

        /* Hamburger button */
        .menu-button {
            background: transparent;
            border: none;
            color: white;
            font-size: 30px;
            cursor: pointer;
            width: auto;
            margin: 0;
            padding: 5px 10px;
        }

        .menu-button:hover {
            background: rgba(255,255,255,0.12);
        }

        /* Dark background behind menu */
        .menu-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.45);
            opacity: 0;
            visibility: hidden;
            transition: 0.3s;
            z-index: 1000;
        }

        .menu-overlay.show {
            opacity: 1;
            visibility: visible;
        }

        /* Sliding menu */
        .side-menu {
            position: fixed;
            top: 0;
            right: 0;
            width: 300px;
            max-width: 85%;
            height: 100vh;
            background: white;
            z-index: 1001;
            padding: 25px;
            transform: translateX(100%);
            transition: transform 0.3s ease;
            overflow-y: auto;
        }

        .side-menu.open {
            transform: translateX(0);
        }

        .menu-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 20px;
            border-bottom: 1px solid #e0e8e1;
            margin-bottom: 15px;
        }

        .menu-header h2 {
            color: #176b3a;
        }

        .close-menu {
            background: transparent;
            color: #333;
            border: none;
            font-size: 28px;
            cursor: pointer;
            width: auto;
            margin: 0;
        }

        .menu-links a {
            display: block;
            padding: 15px 10px;
            text-decoration: none;
            color: #26352b;
            font-size: 16px;
            border-bottom: 1px solid #edf1ed;
            transition: 0.2s;
        }

        .menu-links a:hover {
            background: #e8f5eb;
            color: #176b3a;
            padding-left: 16px;
        }

        .menu-section {
            color: #176b3a;
            font-weight: bold;
            font-size: 13px;
            margin: 20px 10px 5px;
            text-transform: uppercase;
        }

        /* Main container */
        .container {
            width: 86%;
            margin: 35px auto;
        }

        .heading {
            margin-bottom: 25px;
        }

        .heading h1 {
            color: #176b3a;
            margin-bottom: 8px;
        }

        /* Search */
        .search-form {
            display: flex;
            gap: 10px;
            margin: 25px 0;
        }

        .search-form input {
            flex: 1;
            padding: 14px;
            border: 1px solid #cbd8cd;
            border-radius: 7px;
            font-size: 15px;
            outline: none;
        }

        .search-form input:focus {
            border-color: #176b3a;
        }

        .search-form button {
            width: auto;
            margin-top: 0;
            padding: 14px 25px;
        }

        .clear-search {
            align-self: center;
            color: #176b3a;
            text-decoration: none;
            font-weight: bold;
        }

        /* Messages */
        .message {
            background: #e0f4e5;
            padding: 12px;
            margin-bottom: 20px;
            border-radius: 6px;
        }

        /* Product cards */
        .products {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
            gap: 22px;
        }

        .product-card {
            background: white;
            padding: 18px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.07);
            overflow: hidden;
        }

        .product-image {
            width: 100%;
            height: 190px;
            object-fit: contain;
            background: #f7f9f7;
            border-radius: 8px;
            margin-bottom: 15px;
        }

        .no-image {
            width: 100%;
            height: 190px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f0f4f0;
            color: #718071;
            border-radius: 8px;
            margin-bottom: 15px;
        }

        .product-card h3 {
            color: #176b3a;
            margin-bottom: 12px;
        }

        .product-card p {
            margin: 9px 0;
        }

        .price {
            font-size: 20px;
            font-weight: bold;
            color: #176b3a;
        }

        button {
            background: #176b3a;
            color: white;
            border: none;
            padding: 11px 16px;
            border-radius: 6px;
            cursor: pointer;
            margin-top: 12px;
            width: 100%;
        }

        button:hover {
            background: #10532c;
        }

        .empty {
            background: white;
            padding: 25px;
            border-radius: 8px;
        }

        @media (max-width: 600px) {
            .container {
                width: 92%;
            }

            .search-form {
                flex-wrap: wrap;
            }

            .search-form input {
                min-width: 100%;
            }

            .search-form button {
                flex: 1;
            }
        }
    </style>
</head>

<body>

<header>

    <div class="logo">Stock Smart</div>

    <button
        type="button"
        class="menu-button"
        id="openMenu"
        aria-label="Open navigation menu"
        aria-expanded="false"
        aria-controls="sideMenu"
    >
        ☰
    </button>

</header>

<!-- Menu background overlay -->
<div class="menu-overlay" id="menuOverlay"></div>

<!-- Sliding navigation menu -->
<aside class="side-menu" id="sideMenu">

    <div class="menu-header">
        <h2>Stock Smart</h2>

        <button
            type="button"
            class="close-menu"
            id="closeMenu"
            aria-label="Close navigation menu"
        >
            &times;
        </button>
    </div>

    <nav class="menu-links">

        <a href="index.php">Home</a>

        <a href="shop.php">Shop Products</a>

        <a href="cart.php">
            My Cart (<?php echo array_sum($_SESSION["cart"]); ?>)
        </a>

        <p class="menu-section">Customer Account</p>

        <a href="customer_register.php">Create Account</a>

        <a href="customer_login.php">Customer Sign In</a>

        <p class="menu-section">Orders</p>

        <a href="track_order.php">Track My Order</a>

        <p class="menu-section">Staff</p>

        <a href="login.php">Staff Login</a>

    </nav>

</aside>

<div class="container">

    <div class="heading">
        <h1>Welcome to Stock Smart</h1>
        <p>Shop quality products at affordable prices.</p>
    </div>

    <!-- Product Search -->
    <form method="GET" action="shop.php" class="search-form">

        <input
            type="text"
            name="search"
            placeholder="Search for rice, noodles, milk, detergent..."
            value="<?php echo htmlspecialchars($search); ?>"
        >

        <button type="submit">Search</button>

        <?php if ($search !== ""): ?>
            <a href="shop.php" class="clear-search">Clear</a>
        <?php endif; ?>

    </form>

    <?php if ($message !== ""): ?>
        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <?php if (count($products) > 0): ?>

        <div class="products">

            <?php foreach ($products as $product): ?>

                <div class="product-card">

                    <?php
                    $image_file = basename($product["image"] ?? "");
                    $image_path = __DIR__ . "/images/products/" . $image_file;
                    $image_url = "images/products/" . rawurlencode($image_file);
                    ?>

                    <?php if (
                        $image_file !== "" &&
                        is_file($image_path)
                    ): ?>

                        <img
                            src="<?php echo htmlspecialchars($image_url); ?>"
                            alt="<?php echo htmlspecialchars($product["product_name"]); ?>"
                            class="product-image"
                        >

                    <?php else: ?>

                        <div class="no-image">
                            No picture available
                        </div>

                    <?php endif; ?>

                    <h3>
                        <?php echo htmlspecialchars($product["product_name"]); ?>
                    </h3>

                    <p>
                        Category:
                        <?php echo htmlspecialchars($product["category"]); ?>
                    </p>

                    <p class="price">
                        ₦<?php echo number_format($product["price"], 2); ?>
                    </p>

                    <p>
                        Available:
                        <?php echo (int)$product["quantity"]; ?>
                    </p>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="product_id"
                            value="<?php echo (int)$product["id"]; ?>"
                        >

                        <button type="submit">Add to Cart</button>

                    </form>

                </div>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="empty">
            <?php if ($search !== ""): ?>
                No products found for "<?php echo htmlspecialchars($search); ?>".
                Try another product name or category.
            <?php else: ?>
                No products are currently available.
            <?php endif; ?>
        </div>

    <?php endif; ?>

</div>

<script>
    const openMenuButton = document.getElementById("openMenu");
    const closeMenuButton = document.getElementById("closeMenu");
    const sideMenu = document.getElementById("sideMenu");
    const menuOverlay = document.getElementById("menuOverlay");

    function openMenu() {
        sideMenu.classList.add("open");
        menuOverlay.classList.add("show");
        document.body.classList.add("menu-open");
        openMenuButton.setAttribute("aria-expanded", "true");
    }

    function closeMenu() {
        sideMenu.classList.remove("open");
        menuOverlay.classList.remove("show");
        document.body.classList.remove("menu-open");
        openMenuButton.setAttribute("aria-expanded", "false");
    }

    openMenuButton.addEventListener("click", openMenu);
    closeMenuButton.addEventListener("click", closeMenu);
    menuOverlay.addEventListener("click", closeMenu);

    document.addEventListener("keydown", function(event) {
        if (event.key === "Escape") {
            closeMenu();
        }
    });
</script>

</body>
</html>
