
<?php
session_start();

require_once "config/db.php";
require_once "includes/activity_logger.php";

$message = "";
$message_type = "";

// Check whether the user has submitted the login form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($username === "" || $password === "") {

        $message = "Please enter your username and password.";
        $message_type = "error";

    } else {

        try {

            // Find user by username or email
            $stmt = $conn->prepare("
                SELECT * FROM users
                WHERE username = :username
                OR email = :username
            ");

            $stmt->execute([
                ":username" => $username
            ]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Verify the password
            if (
                $user &&
                $user["account_status"] === "active" &&
                password_verify($password, $user["password"])
            ) {

                // Create a new session ID
                session_regenerate_id(true);

                // Store user information in the session
                $_SESSION["user_id"] = $user["id"];
                $_SESSION["full_name"] = $user["full_name"];
                $_SESSION["username"] = $user["username"];
                $_SESSION["role"] = $user["role"];

                // Check that the user has a valid role
                if (
                    in_array(
                        $user["role"],
                        ["administrator", "manager", "sales_representative", "cashier", "accounts_officer"],
                        true
                    )
                ) {

                    // Record successful login activity
                    logActivity(
                        $conn,
                        "Login",
                        "User logged in successfully."
                    );

                    // Redirect users according to their roles
                    switch ($user["role"]) {

                        case "administrator":
                            header("Location: admin_dashboard.php");
                            exit;

                        case "manager":
                            header("Location: manager_dashboard.php");
                            exit;

                        case "sales_representative":
                            header("Location: sales_dashboard.php");
                            exit;

                             case "cashier":
                            header("Location: cashier_dashboard.php");
                             exit;

                           case "accounts_officer":
                           header("Location: accounts_dashboard.php");
                              exit;
                    }

                } else {

                    session_unset();
                    session_destroy();

                    $message = "Your account has an invalid role. Contact the administrator.";
                    $message_type = "error";
                }

            } else {

                $message = "Incorrect username/email or password.";
                $message_type = "error";
            }

        } catch (PDOException $e) {

            $message = "Login failed. Please try again.";
            $message_type = "error";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login | Stock Smart</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <link rel="stylesheet" href="css/style.css">

</head>

<body>

<main class="login-container">

    <!-- LEFT SIDE: BRANDING -->
    <section class="welcome-section">

        <div class="brand">

            <div class="brand-icon">
                <i class="fa-solid fa-cube"></i>
            </div>

            <div>
                <h1>Stock <span>Smart</span></h1>
                <p>Inventory Management System</p>
            </div>

        </div>

        <div class="welcome-content">

            <h2>
                Smarter Inventory Management,
                <span>Greater Business Growth</span>
            </h2>

            <p class="welcome-description">
                Easily manage your products, monitor stock
                levels and generate reports with ease.
            </p>

            <div class="features">

                <div class="feature">
                    <span class="feature-icon">
                        <i class="fa-solid fa-box"></i>
                    </span>
                    <p>Add &amp; Manage Products</p>
                </div>

                <div class="feature">
                    <span class="feature-icon">
                        <i class="fa-solid fa-chart-line"></i>
                    </span>
                    <p>Track Stock Levels</p>
                </div>

                <div class="feature">
                    <span class="feature-icon">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </span>
                    <p>Get Low Stock Alerts</p>
                </div>

                <div class="feature">
                    <span class="feature-icon">
                        <i class="fa-solid fa-file-lines"></i>
                    </span>
                    <p>Generate Reports</p>
                </div>

            </div>

        </div>

        <div class="bottom-slogan">
            Organise <span>•</span> Monitor <span>•</span> Grow
        </div>

    </section>

    <!-- RIGHT SIDE: LOGIN FORM -->
    <section class="form-section">

        <div class="login-card">

            <div class="form-logo">

                <div class="form-logo-icon">
                    <i class="fa-solid fa-cube"></i>
                </div>

                <h2>Stock <span>Smart</span></h2>
                <p>Inventory Management System</p>

            </div>

            <div class="form-divider"></div>

            <div class="welcome-heading">

                <h2>
                    <i class="fa-solid fa-user"></i>
                    Welcome
                </h2>

                <p>Login to access your inventory dashboard</p>

            </div>

            <!-- Registration success message -->
            <?php if (isset($_GET["registered"]) && $_GET["registered"] === "success"): ?>

                <div class="form-message success">
                    Account created successfully! Please log in.
                </div>

            <?php endif; ?>

            <!-- Login message -->
            <?php if ($message !== ""): ?>

                <div class="form-message error">
                    <?php echo htmlspecialchars($message); ?>
                </div>

            <?php endif; ?>

            <form action="login.php" method="POST">

                <div class="input-group">

                    <label for="username">
                        <i class="fa-solid fa-user"></i>
                        Username or Email Address
                    </label>

                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Enter your username or email"
                        required
                    >

                </div>

                <div class="input-group">

                    <label for="password">
                        <i class="fa-solid fa-lock"></i>
                        Password
                    </label>

                    <div class="password-box">

                        <input
                            type="password"
                            id="password"
                            name="password"
                            placeholder="Enter your password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            id="togglePassword"
                            aria-label="Show password"
                        >
                            <i class="fa-solid fa-eye-slash"></i>
                        </button>

                    </div>

                </div>

                <button type="submit" class="login-button">
                    <i class="fa-solid fa-right-to-bracket"></i>
                    Login
                </button>

            </form>

            <div class="or-divider">
                <span></span>
                <p>OR</p>
                <span></span>
            </div>

            <p>
                Are you a customer?
                <a href="shop.php">Shop Products</a>
            </p>

            <a href="forgot_password.php" class="forgot-link">
                <i class="fa-solid fa-key"></i>
                Forgot Password?
            </a>

            <footer>
                &copy; Stock Smart.
            </footer>

        </div>

    </section>

</main>

<script src="js/script.js"></script>

</body>
</html>
