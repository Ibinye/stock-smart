
<?php
session_start();

require_once "config/db.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {

        $message = "Please enter your email and password.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";

    } else {

        $stmt = $conn->prepare("
            SELECT id, full_name, email, password, account_status
            FROM customers
            WHERE email = ?
            LIMIT 1
        ");

        $stmt->execute([$email]);

        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            $customer &&
            password_verify($password, $customer["password"])
        ) {

            if ($customer["account_status"] !== "active") {

                $message = "Your account is not active. Please contact support.";

            } else {

                session_regenerate_id(true);

                $_SESSION["customer_id"] = $customer["id"];
                $_SESSION["customer_name"] = $customer["full_name"];
                $_SESSION["customer_email"] = $customer["email"];

                header("Location: customer_dashboard.php");
                exit;
            }

        } else {

            $message = "Incorrect email address or password.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Login | Stock Smart</title>

    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f0f5f1;
            margin: 0;
            padding: 30px 15px;
        }

        .login-container {
            background: white;
            max-width: 420px;
            margin: 60px auto;
            padding: 35px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        h2 {
            text-align: center;
            color: #198754;
        }

        .subtitle {
            text-align: center;
            color: #777;
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin-top: 17px;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 12px;
            margin-top: 7px;
            border: 1px solid #ccc;
            border-radius: 6px;
            box-sizing: border-box;
        }

        button {
            width: 100%;
            padding: 13px;
            margin-top: 25px;
            background: #198754;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 16px;
        }

        button:hover {
            background: #176b3a;
        }

        .message {
            background: #f8d7da;
            color: #842029;
            padding: 12px;
            border-radius: 6px;
            text-align: center;
            margin-bottom: 15px;
        }

        .links {
            text-align: center;
            margin-top: 22px;
        }

        a {
            color: #198754;
            text-decoration: none;
        }
    </style>
</head>

<body>

<div class="login-container">

    <h2>Customer Sign In</h2>

    <p class="subtitle">
        Welcome back to Stock Smart!
    </p>

    <?php if ($message !== ""): ?>
        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <label>Email Address</label>
        <input
            type="email"
            name="email"
            required
        >

        <label>Password</label>
        <input
            type="password"
            name="password"
            required
        >

        <button type="submit">
            Sign In
        </button>

    </form>

    <div class="links">
        Don't have an account?
        <a href="customer_register.php">Create Account</a>
    </div>

    <div class="links">
        <a href="shop.php">Back to Shop</a>
    </div>

</div>

</body>
</html>
