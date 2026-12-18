
<?php
session_start();

require_once "config/db.php";
require_once "includes/activity_logger.php";

// Record logout activity before destroying the session
if (isset($_SESSION["user_id"])) {

    logActivity(
        $conn,
        "Logout",
        "User logged out successfully."
    );

}

// Clear all session variables
$_SESSION = [];

// Destroy the current session
session_destroy();

// Prevent the browser from displaying protected pages
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");

// Redirect to login page
header("Location: login.php");
exit;
