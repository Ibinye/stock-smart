
<?php

/**
 * Record an important action performed in Stock Smart.
 *
 * @param PDO $conn Database connection.
 * @param string $activity_type Type of activity.
 * @param string $description Explanation of the action.
 */
function logActivity(
    PDO $conn,
    string $activity_type,
    string $description
): void {

    try {
        // Get the currently logged-in user's ID
        $user_id = $_SESSION["user_id"] ?? null;

        // Get the visitor's IP address
        $ip_address = $_SERVER["REMOTE_ADDR"] ?? null;

        // Insert activity into the database
        $stmt = $conn->prepare("
            INSERT INTO activity_logs (
                user_id,
                activity_type,
                description,
                ip_address
            )
            VALUES (?, ?, ?, ?)
        ");

        $stmt->execute([
            $user_id,
            $activity_type,
            $description,
            $ip_address
        ]);

    } catch (PDOException $e) {

        // Log the technical error without exposing it to users
        error_log("Activity logging failed: " . $e->getMessage());

    }
}
