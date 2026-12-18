
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only managers and administrators can access this page
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"], ["manager", "administrator"])
) {
    header("Location: login.php");
    exit;
}

$message = "";
$message_type = "";

// Create CSRF token
if (empty($_SESSION["feedback_admin_token"])) {
    $_SESSION["feedback_admin_token"] = bin2hex(random_bytes(32));
}

// Handle marking feedback as reviewed
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submitted_token = $_POST["csrf_token"] ?? "";

    if (
        empty($submitted_token) ||
        !hash_equals($_SESSION["feedback_admin_token"], $submitted_token)
    ) {
        $message = "Invalid request. Please refresh the page.";
        $message_type = "error";

    } else {

        $feedback_id = filter_input(INPUT_POST, "feedback_id", FILTER_VALIDATE_INT);

        if ($feedback_id) {
            try {
                $stmt = $conn->prepare("
                    UPDATE feedback
                    SET status = 'reviewed'
                    WHERE id = :id
                ");

                $stmt->execute([":id" => $feedback_id]);

                $message = "Feedback successfully marked as reviewed.";
                $message_type = "success";

            } catch (PDOException $e) {
                $message = "Unable to update feedback. Please try again.";
                $message_type = "error";
            }
        } else {
            $message = "Invalid feedback record.";
            $message_type = "error";
        }
    }
}

// Fetch feedback statistics
$total_feedback = $conn->query("
    SELECT COUNT(*) FROM feedback
")->fetchColumn();

$new_feedback = $conn->query("
    SELECT COUNT(*) FROM feedback WHERE status = 'new'
")->fetchColumn();

$reviewed_feedback = $conn->query("
    SELECT COUNT(*) FROM feedback WHERE status = 'reviewed'
")->fetchColumn();

// Fetch all customer feedback
$stmt = $conn->query("
    SELECT *
    FROM feedback
    ORDER BY created_at DESC
");

$feedback_records = $stmt->fetchAll(PDO::FETCH_ASSOC);

function escapeFeedback($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Customer Feedback | Stock Smart</title>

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
            background: #f4f7f5;
            color: #333;
        }

        .main-content {
            padding: 35px;
            max-width: 1400px;
            margin: auto;
        }

        .page-header {
            margin-bottom: 25px;
        }

        .page-header h1 {
            color: #176b3a;
            margin-bottom: 8px;
        }

        .page-header p {
            color: #777;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 23px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .stat-card h3 {
            color: #777;
            font-size: 14px;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            color: #176b3a;
            font-size: 30px;
        }

        .stat-card i {
            color: #198754;
            margin-right: 7px;
        }

        .feedback-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .feedback-section h2 {
            color: #176b3a;
            margin-bottom: 20px;
        }

        .feedback-card {
            border: 1px solid #e5e5e5;
            border-radius: 9px;
            padding: 22px;
            margin-bottom: 18px;
        }

        .feedback-top {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 12px;
        }

        .feedback-top h3 {
            color: #174d30;
            margin-bottom: 5px;
        }

        .customer-info {
            color: #777;
            font-size: 13px;
        }

        .rating {
            color: #e5a000;
            margin: 10px 0;
        }

        .feedback-subject {
            font-weight: bold;
            margin: 12px 0 7px;
        }

        .feedback-message {
            color: #555;
            line-height: 1.7;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .status {
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            height: fit-content;
        }

        .new {
            background: #fff3cd;
            color: #856404;
        }

        .reviewed {
            background: #d1e7dd;
            color: #0f5132;
        }

        .review-btn {
            margin-top: 17px;
            padding: 10px 16px;
            border: none;
            background: #198754;
            color: white;
            border-radius: 5px;
            cursor: pointer;
        }

        .review-btn:hover {
            background: #146c43;
        }

        .message {
            padding: 13px;
            border-radius: 6px;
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

        .empty {
            text-align: center;
            padding: 40px 15px;
            color: #777;
        }

        .empty i {
            font-size: 40px;
            color: #198754;
            margin-bottom: 12px;
        }

        .back-link {
            display: inline-block;
            margin-top: 25px;
            color: #198754;
            text-decoration: none;
            font-weight: bold;
        }

        @media(max-width: 600px) {
            .main-content {
                padding: 18px;
            }

            .feedback-section {
                padding: 16px;
            }
        }
    </style>
</head>

<body>

<div class="main-content">

    <div class="page-header">
        <h1>
            <i class="fa-solid fa-comments"></i>
            Customer Feedback
        </h1>

        <p>View customer opinions, ratings and suggestions.</p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?= escapeFeedback($message_type) ?>">
            <?= escapeFeedback($message) ?>
        </div>
    <?php endif; ?>

    <div class="stats">

        <div class="stat-card">
            <h3><i class="fa-solid fa-comments"></i> Total Feedback</h3>
            <h2><?= (int)$total_feedback ?></h2>
        </div>

        <div class="stat-card">
            <h3><i class="fa-solid fa-envelope"></i> New Feedback</h3>
            <h2><?= (int)$new_feedback ?></h2>
        </div>

        <div class="stat-card">
            <h3><i class="fa-solid fa-circle-check"></i> Reviewed Feedback</h3>
            <h2><?= (int)$reviewed_feedback ?></h2>
        </div>

    </div>

    <div class="feedback-section">

        <h2>Customer Submissions</h2>

        <?php if (count($feedback_records) > 0): ?>

            <?php foreach ($feedback_records as $feedback): ?>

                <div class="feedback-card">

                    <div class="feedback-top">

                        <div>
                            <h3>
                                <?= escapeFeedback($feedback["customer_name"]) ?>
                            </h3>

                            <div class="customer-info">
                                <?= escapeFeedback($feedback["customer_email"] ?: "No email provided") ?>
                                <br>
                                Submitted:
                                <?= escapeFeedback(date("d M Y, h:i A", strtotime($feedback["created_at"]))) ?>
                            </div>
                        </div>

                        <span class="status <?= escapeFeedback($feedback["status"]) ?>">
                            <?= ucfirst(escapeFeedback($feedback["status"])) ?>
                        </span>

                    </div>

                    <div class="rating">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <i class="fa-solid fa-star"
                               style="opacity: <?= $i <= (int)$feedback["rating"] ? "1" : "0.25" ?>;">
                            </i>
                        <?php endfor; ?>

                        (<?= (int)$feedback["rating"] ?>/5)
                    </div>

                    <div class="feedback-subject">
                        <?= escapeFeedback($feedback["subject"]) ?>
                    </div>

                    <p class="feedback-message">
                        <?= escapeFeedback($feedback["message"]) ?>
                    </p>

                    <?php if ($feedback["status"] === "new"): ?>

                        <form method="POST" action="manager_feedback.php">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= escapeFeedback($_SESSION["feedback_admin_token"]) ?>">

                            <input type="hidden"
                                   name="feedback_id"
                                   value="<?= (int)$feedback["id"] ?>">

                            <button type="submit" class="review-btn">
                                <i class="fa-solid fa-check"></i>
                                Mark as Reviewed
                            </button>

                        </form>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty">
                <i class="fa-solid fa-comments"></i>
                <h3>No Feedback Yet</h3>
                <p>Customer feedback will appear here after submission.</p>
            </div>

        <?php endif; ?>

    </div>

    <a href="manager_dashboard.php" class="back-link">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Manager Dashboard
    </a>

</div>

</body>
</html>
