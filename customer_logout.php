
<?php
session_start();

// Remove customer session information
unset($_SESSION["customer_id"]);
unset($_SESSION["customer_name"]);
unset($_SESSION["customer_email"]);

// Regenerate session ID
session_regenerate_id(true);

// Return customer to login page
header("Location: customer_login.php");
exit;
?>
