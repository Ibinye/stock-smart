
<?php
session_start();
require_once "config/db.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $current_password = $_POST["current_password"] ?? "";
    $new_password = $_POST["new_password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if (
        $current_password === "" ||
        $new_password === "" ||
        $confirm_password === ""
    ) {
        $message = "Please fill in all fields.";
        $message_type = "error";

    } elseif (strlen($new_password) < 8) {
        $message = "Your new password must be at least 8 characters.";
        $message_type = "error";

    } elseif ($new_password !== $confirm_password) {
        $message = "The new passwords do not match.";
        $message_type = "error";

    } elseif ($current_password === $new_password) {
        $message = "Your new password must be different from your current password.";
        $message_type = "error";

    } else {
        try {
            $stmt = $conn->prepare(
                "SELECT password FROM users WHERE id = :id"
            );

            $stmt->execute([
                ":id" => $_SESSION["user_id"]
            ]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user || !password_verify($current_password, $user["password"])) {
                $message = "Your current password is incorrect.";
                $message_type = "error";

            } else {
                $hashed_password = password_hash(
                    $new_password,
                    PASSWORD_DEFAULT
                );

                $update = $conn->prepare("
                    UPDATE users
                    SET password = :password,
                        must_change_password = 0
                    WHERE id = :id
                ");

                $update->execute([
                    ":password" => $hashed_password,
                    ":id" => $_SESSION["user_id"]
                ]);

                $message = "Password changed successfully!";
                $message_type = "success";
            }

        } catch (PDOException $e) {
            $message = "Unable to change password. Please try again.";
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

    <title>Change Password | Stock Smart</title>

    <link rel="stylesheet" href="css/dashboard.css">

    <style>
        .password-container {
            max-width: 550px;
            background: white;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.06);
        }

        .password-container h2 {
            color: #176b3a;
            margin-bottom: 10px;
        }

        .password-container p {
            color: #666;
            margin-bottom: 25px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
        }

        .form-group input {
            width: 100%;
            padding: 13px;
            border: 1px solid #ddd;
            border-radius: 7px;
            box-sizing: border-box;
            font-size: 15px;
        }

        .submit-btn {
            background: #198754;
            color: white;
            border: none;
            padding: 12px 22px;
            border-radius: 7px;
            cursor: pointer;
            font-weight: 600;
        }

        .message {
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .success {
            background: #d1e7dd;
            color: #0f5132;
        }

        .error {
            background: #f8d7da;
            color: #842029;
        }
    </style>
</head>

<body>

<div class="dashboard-container">
    <main class="main-content">

        <div class="topbar">
            <h1>Change Password</h1>
            <span>
                Welcome, <?php echo htmlspecialchars($_SESSION["full_name"]); ?>
            </span>
        </div>

        <div class="password-container">

            <h2>Update Your Password</h2>

            <p>
                Enter your current password and choose a new personal password.
            </p>

            <?php if ($message !== ""): ?>
                <div class="message <?php echo $message_type; ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST">

                <div class="form-group">
                    <label>Current Password</label>
                    <input type="password"
                           name="current_password"
                           required>
                </div>

                <div class="form-group">
                    <label>New Password</label>
                    <input type="password"
                           name="new_password"
                           minlength="8"
                           required>
                </div>

                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password"
                           name="confirm_password"
                           minlength="8"
                           required>
                </div>

                <button type="submit" class="submit-btn">
                    Update Password
                </button>

            </form>

        </div>

        <div style="display:flex; justify-content:flex-end; padding:20px 25px;">
            <a href="<?php
                if ($_SESSION["role"] === "administrator") {
                    echo "admin_dashboard.php";
                } elseif ($_SESSION["role"] === "manager") {
                    echo "manager_dashboard.php";
                } else {
                    echo "sales_dashboard.php";
                }
            ?>"
               style="background:#198754;color:white;padding:8px 14px;
                      border-radius:6px;text-decoration:none;font-size:13px;">
                ← Back to Dashboard
            </a>
        </div>

    </main>
</div>

</body>
</html>
