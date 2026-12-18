
<?php
session_start();
require_once "config/db.php";

$message = "";
$success = false;
$reset_request = null;

$token = trim($_GET["token"] ?? $_POST["token"] ?? "");

if ($token === "" || !preg_match('/^[a-f0-9]{64}$/', $token)) {

    $message = "Invalid password reset link.";

} else {

    $hashed_token = hash("sha256", $token);

    $stmt = $conn->prepare("
        SELECT id, user_id
        FROM password_resets
        WHERE reset_token = ?
        AND expires_at > NOW()
        LIMIT 1
    ");

    $stmt->execute([$hashed_token]);
    $reset_request = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$reset_request) {

        $message = "This password reset link is invalid or has expired. Please request a new one.";

    } elseif ($_SERVER["REQUEST_METHOD"] === "POST") {

        $password = $_POST["password"] ?? "";
        $confirm_password = $_POST["confirm_password"] ?? "";

        if (strlen($password) < 8) {

            $message = "Your password must contain at least 8 characters.";

        } elseif ($password !== $confirm_password) {

            $message = "The passwords do not match.";

        } else {

            try {

                $conn->beginTransaction();

                $check = $conn->prepare("
                    SELECT user_id
                    FROM password_resets
                    WHERE id = ?
                    AND reset_token = ?
                    AND expires_at > NOW()
                    FOR UPDATE
                ");

                $check->execute([
                    $reset_request["id"],
                    $hashed_token
                ]);

                $valid_request = $check->fetch(PDO::FETCH_ASSOC);

                if (!$valid_request) {

                    $conn->rollBack();

                    $message = "This reset link has expired or has already been used.";

                    $reset_request = null;

                } else {

                    $new_password_hash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $update = $conn->prepare("
                        UPDATE users
                        SET password = ?,
                            must_change_password = 0
                        WHERE id = ?
                    ");

                    $update->execute([
                        $new_password_hash,
                        $valid_request["user_id"]
                    ]);

                    $delete = $conn->prepare("
                        DELETE FROM password_resets
                        WHERE id = ?
                    ");

                    $delete->execute([
                        $reset_request["id"]
                    ]);

                    $conn->commit();

                    $success = true;

                    $message = "Your password has been reset successfully.";

                    $reset_request = null;
                }

            } catch (PDOException $e) {

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }

                $message = "Unable to reset your password. Please try again.";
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

    <title>Reset Password | Stock Smart</title>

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

        .reset-container {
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
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
            line-height: 1.6;
        }

        .error {
            background: #fdecec;
            color: #a12626;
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

<div class="reset-container">

    <div class="logo">

        <i class="fa-solid fa-cube"></i>

        <h2>Stock <span>Smart</span></h2>

    </div>

    <h3>Reset Your Password</h3>

    <p class="description">
        Create a new password for your Stock Smart account.
    </p>

    <?php if ($message !== ""): ?>

        <div class="message <?php echo !$success ? 'error' : ''; ?>">

            <?php echo htmlspecialchars($message); ?>

        </div>

    <?php endif; ?>

    <?php if ($reset_request && !$success): ?>

        <form method="POST" action="reset_password.php">

            <input
                type="hidden"
                name="token"
                value="<?php echo htmlspecialchars($token); ?>"
            >

            <label for="password">New Password</label>

            <input
                type="password"
                id="password"
                name="password"
                placeholder="Enter new password"
                minlength="8"
                autocomplete="new-password"
                required
            >

            <label for="confirm_password">Confirm New Password</label>

            <input
                type="password"
                id="confirm_password"
                name="confirm_password"
                placeholder="Confirm new password"
                minlength="8"
                autocomplete="new-password"
                required
            >

            <button type="submit">

                <i class="fa-solid fa-lock"></i>
                Reset Password

            </button>

        </form>

    <?php endif; ?>

    <?php if ($success): ?>

        <p style="text-align:center; color:#176b3a; margin-top:15px;">

            Redirecting you to the login page in 3 seconds...

        </p>

        <script>

            setTimeout(function() {

                window.location.href = "login.php?reset=success";

            }, 3000);

        </script>

        <a href="login.php" class="back-link">
            Go to Login Now
        </a>

    <?php else: ?>

        <a href="forgot_password.php" class="back-link">

            Request Another Reset Link

        </a>

    <?php endif; ?>

</div>

</body>
</html>
