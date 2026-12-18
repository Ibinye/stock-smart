<?php
// Disable public staff registration
header("Location: login.php");
exit;

require_once "config/db.php";

$message = "";
$message_type = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["fullname"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if (
        $full_name === "" ||
        $email === "" ||
        $username === "" ||
        $password === "" ||
        $confirm_password === ""
    ) {
        $message = "Please fill in all fields.";
        $message_type = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $message_type = "error";

    } elseif (strlen($password) < 8) {
        $message = "Password must be at least 8 characters.";
        $message_type = "error";

    } elseif ($password !== $confirm_password) {
        $message = "Your passwords do not match.";
        $message_type = "error";

    } else {

        try {

            // Check whether email or username already exists
            $check = $conn->prepare(
                "SELECT id FROM users
                 WHERE email = ? OR username = ?"
            );

            $check->execute([$email, $username]);

            if ($check->fetch()) {

                $message = "Email or username already exists.";
                $message_type = "error";

            } else {

                // Securely hash the password
                $hashed_password = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Insert the new user into the database
                $sql = "INSERT INTO users
                        (full_name, email, username, password)
                        VALUES (?, ?, ?, ?)";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    $full_name,
                    $email,
                    $username,
                    $hashed_password
                ]);

                // Redirect to login after successful registration
                header("Location: login.php?registered=success");
                exit;
            }

        } catch (PDOException $e) {

            $message = "Registration failed. Please try again.";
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

    <title>Create Account | Stock Smart</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <link rel="stylesheet" href="css/style.css">

</head>

<body>

<main class="login-container">

    <!-- LEFT SIDE -->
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

        <p class="welcome-footer">
            Organise • Monitor • Grow
        </p>

    </section>


    <!-- RIGHT SIDE: REGISTRATION FORM -->
    <section class="form-section">

        <div class="login-card">

            <h1>Create Account</h1>

            <p class="form-subtitle">
                Join Stock Smart and start managing your inventory.
            </p>

            <!-- Display registration messages -->
            <?php if ($message !== ""): ?>

                <div class="form-message <?php echo htmlspecialchars($message_type); ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>

            <?php endif; ?>


            <form action="register.php" method="POST">

                <div class="form-group">

                    <label for="fullname">Full Name</label>

                    <input
                        type="text"
                        id="fullname"
                        name="fullname"
                        placeholder="Enter your full name"
                        value="<?php echo htmlspecialchars($_POST['fullname'] ?? ''); ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="email">Email Address</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="Enter your email address"
                        value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="username">Username</label>

                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Choose a username"
                        value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="password">Password</label>

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Create a password"
                        minlength="8"
                        required
                    >

                </div>


                <div class="form-group">

                    <label for="confirm_password">Confirm Password</label>

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Confirm your password"
                        minlength="8"
                        required
                    >

                </div>


                <button type="submit" class="login-btn">
                    Create Account
                </button>

            </form>


            <p class="signup-text">
                Already have an account?
                <a href="login.php">Login</a>
            </p>

        </div>

    </section>

</main>

</body>
</html>
