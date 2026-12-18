
<?php
session_start();
require_once "config/db.php";

$message = "";
$reset_link = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";

    } else {

        $stmt = $conn->prepare("
            SELECT id, full_name
            FROM users
            WHERE email = ?
            AND account_status = 'active'
            LIMIT 1
        ");

        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {

            // Generate a secure random reset token
            $token = bin2hex(random_bytes(32));

            // Store only the hashed token in the database
            $hashed_token = hash("sha256", $token);

            // Token expires after 15 minutes
            $expires_at = date(
                "Y-m-d H:i:s",
                strtotime("+15 minutes")
            );

            // Remove previous reset requests for this user
            $delete = $conn->prepare("
                DELETE FROM password_resets
                WHERE user_id = ?
            ");

            $delete->execute([$user["id"]]);

            // Save the new reset request
            $insert = $conn->prepare("
                INSERT INTO password_resets
                (user_id, reset_token, expires_at)
                VALUES (?, ?, ?)
            ");

            $insert->execute([
                $user["id"],
                $hashed_token,
                $expires_at
            ]);

            // Generate the demo reset link
            $reset_link =
                "http://" .
                $_SERVER["HTTP_HOST"] .
                "/InventoryManagementSystem/reset_password.php?token=" .
                urlencode($token);

            $message = "Your password reset link has been generated.";

        } else {

            $message = "No active account was found with that email address.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Forgot Password | Stock Smart</title>

    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
        }

        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(120deg, #e9f7ed, #f7faf7);
            padding: 20px;
        }

        .forgot-container {
            width: 100%;
            max-width: 450px;
            background: white;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.08);
        }

        .logo {
            text-align: center;
            color: #176b3a;
            margin-bottom: 25px;
        }

        .logo i {
            font-size: 42px;
            margin-bottom: 10px;
        }

        .logo h2 {
            font-size: 27px;
        }

        .logo span {
            color: #198754;
        }

        h3 {
            color: #174d30;
            text-align: center;
            margin-bottom: 12px;
            font-size: 22px;
        }

        .description {
            text-align: center;
            color: #718078;
            font-size: 14px;
            margin-bottom: 25px;
            line-height: 1.6;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
            color: #344b3b;
        }

        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #d5dfd8;
            border-radius: 6px;
            outline: none;
            margin-bottom: 20px;
            font-size: 15px;
        }

        input:focus {
            border-color: #198754;
        }

        button {
            width: 100%;
            padding: 14px;
            background: #198754;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #126b40;
        }

        .message {
            background: #e9f7ed;
            color: #176b3a;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
            line-height: 1.5;
        }

        .reset-link {
            background: #f2f8f3;
            padding: 15px;
            border-radius: 6px;
            margin-top: 18px;
            overflow-wrap: anywhere;
        }

        .reset-link p {
            font-size: 13px;
            color: #526357;
            margin-bottom: 10px;
        }

        .reset-link a {
            color: #176b3a;
            font-weight: bold;
            font-size: 14px;
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 25px;
            color: #198754;
            text-decoration: none;
            font-weight: bold;
        }

        .back-link:hover {
            text-decoration: underline;
        }
    </style>
</head>

<body>

<div class="forgot-container">

    <div class="logo">
        <i class="fa-solid fa-cube"></i>
        <h2>Stock <span>Smart</span></h2>
    </div>

    <h3>Forgot Your Password?</h3>

    <p class="description">
        Enter your registered email address to generate
        a password reset link.
    </p>

    <?php if ($message !== ""): ?>

        <div class="message">
            <?php echo htmlspecialchars($message); ?>
        </div>

    <?php endif; ?>

    <form method="POST" action="forgot_password.php">

        <label for="email">Email Address</label>

        <input
            type="email"
            id="email"
            name="email"
            placeholder="Enter your registered email"
            required
        >

        <button type="submit">
            <i class="fa-solid fa-key"></i>
            Generate Reset Link
        </button>

    </form>

    <?php if ($reset_link !== ""): ?>

        <div class="reset-link">

            <p>Your demo password reset link is ready:</p>

            <a href="<?php echo htmlspecialchars($reset_link); ?>">
                Click Here to Reset Your Password
            </a>

        </div>

    <?php endif; ?>

    <a href="login.php" class="back-link">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Login
    </a>

</div>

</body>
</html>
