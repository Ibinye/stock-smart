
<?php

// Check whether the user is logged in
if (isset($_SESSION["user_id"])) {

    // Get the user's current account status
    $stmt = $conn->prepare("
        SELECT account_status
        FROM users
        WHERE id = :user_id
    ");

    $stmt->execute([
        ":user_id" => $_SESSION["user_id"]
    ]);

    $account_status = $stmt->fetchColumn();

    // Log out users whose accounts are inactive or no longer exist
    if ($account_status !== "active") {

        $_SESSION = [];

        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                "",
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }

        session_destroy();

        header("Location: login.php?account=inactive");
        exit;
    }
}
?>
