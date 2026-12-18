
<?php
require_once "config/db.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if (
        $full_name === "" ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        $username === "" ||
        strlen($password) < 12
    ) {
        $message = "Enter valid details. Your password must be at least 12 characters.";
    } else {

        $check = $conn->query("
            SELECT COUNT(*) FROM users
            WHERE role = 'administrator'
        ");

        if ((int)$check->fetchColumn() > 0) {
            $message = "An administrator account already exists.";
        } else {

            try {
                $hashed_password = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $conn->prepare("
                    INSERT INTO users
                    (full_name, email, username, password, role,
                     account_status, must_change_password)
                    VALUES (?, ?, ?, ?, 'administrator', 'active', 1)
                ");

                $stmt->execute([
                    $full_name,
                    $email,
                    $username,
                    $hashed_password
                ]);

                $message = "Administrator account created successfully!";
            } catch (PDOException $e) {
                $message = "Account creation failed. Check whether the email or username already exists.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Create Stock Smart Administrator</title>
</head>
<body>
    <h2>Create Administrator Account</h2>

    <p><?php echo htmlspecialchars($message); ?></p>

    <form method="POST">
        <label>Full Name</label><br>
        <input type="text" name="full_name" required><br><br>

        <label>Email</label><br>
        <input type="email" name="email" required><br><br>

        <label>Username</label><br>
        <input type="text" name="username" required><br><br>

        <label>Password (minimum 12 characters)</label><br>
        <input type="password" name="password" required minlength="12"><br><br>

        <button type="submit">Create Administrator</button>
    </form>
</body>
</html>
