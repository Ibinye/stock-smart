
<?php
session_start();
require_once "config/db.php";

$message = "";
$message_type = "";

if (empty($_SESSION["feedback_csrf_token"])) {
    $_SESSION["feedback_csrf_token"] = bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["feedback_csrf_token"] ?? "";

    if (
        empty($token) ||
        !hash_equals($_SESSION["feedback_csrf_token"], $token)
    ) {
        $message = "Invalid request. Please refresh the page.";
        $message_type = "error";

    } else {

        $customer_name = trim($_POST["customer_name"] ?? "");
        $customer_email = trim($_POST["customer_email"] ?? "");
        $rating = (int)($_POST["rating"] ?? 0);
        $subject = trim($_POST["subject"] ?? "");
        $feedback_message = trim($_POST["message"] ?? "");

        if (
            $customer_name === "" ||
            $rating < 1 ||
            $rating > 5 ||
            $subject === "" ||
            $feedback_message === ""
        ) {
            $message = "Please complete all required fields.";
            $message_type = "error";

        } elseif (
            strlen($customer_name) > 100 ||
            strlen($subject) > 150 ||
            strlen($feedback_message) > 5000
        ) {
            $message = "Some entries are too long.";
            $message_type = "error";

        } elseif (
            $customer_email !== "" &&
            (!filter_var($customer_email, FILTER_VALIDATE_EMAIL) ||
             strlen($customer_email) > 100)
        ) {
            $message = "Please enter a valid email address.";
            $message_type = "error";

        } else {

            try {
                $stmt = $conn->prepare("
                    INSERT INTO feedback
                    (customer_name, customer_email, rating, subject, message)
                    VALUES
                    (:customer_name, :customer_email, :rating, :subject, :message)
                ");

                $stmt->execute([
                    ":customer_name" => $customer_name,
                    ":customer_email" => $customer_email ?: null,
                    ":rating" => $rating,
                    ":subject" => $subject,
                    ":message" => $feedback_message
                ]);

                $message = "Thank you! Your feedback has been submitted successfully.";
                $message_type = "success";

                $_SESSION["feedback_csrf_token"] = bin2hex(random_bytes(32));

            } catch (PDOException $e) {
                $message = "Unable to submit feedback. Please try again.";
                $message_type = "error";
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
            background: #f4f8f4;
            color: #333;
            padding: 30px 15px;
        }

        .feedback-container {
            max-width: 650px;
            margin: 30px auto;
            background: white;
            padding: 35px;
            border-radius: 12px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.08);
        }

        .heading {
            text-align: center;
            margin-bottom: 25px;
        }

        .heading i {
            font-size: 38px;
            color: #198754;
            margin-bottom: 12px;
        }

        .heading h1 {
            color: #166534;
            margin-bottom: 10px;
        }

        .heading p {
            color: #666;
            line-height: 1.6;
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
        }

        input, select, textarea {
            width: 100%;
            padding: 13px;
            border: 1px solid #ccc;
            border-radius: 6px;
            font-size: 15px;
        }

        textarea {
            resize: vertical;
            min-height: 130px;
        }

        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: #198754;
        }

        .submit-btn {
            width: 100%;
            padding: 14px;
            background: #198754;
            color: white;
            border: none;
            border-radius: 6px;
            font-size: 16px;
            cursor: pointer;
        }

        .submit-btn:hover {
            background: #146c43;
        }

        .message {
            padding: 13px;
            border-radius: 6px;
            margin-bottom: 20px;
            line-height: 1.5;
        }

        .success {
            background: #d1e7dd;
            color: #0f5132;
        }

        .error {
            background: #f8d7da;
            color: #842029;
        }

        .back-link {
            display: block;
            text-align: center;
            margin-top: 22px;
            color: #198754;
            text-decoration: none;
        }

        @media(max-width: 500px) {
            .feedback-container {
                padding: 22px;
            }
        }
    </style>
</head>

<body>

<div class="feedback-container">

    <div class="heading">
        <i class="fa-solid fa-comments"></i>

        <h1>Share Your Feedback</h1>

        <p>
            Your opinion matters to us.
            Help us improve your shopping experience at Stock Smart.
        </p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?= htmlspecialchars($message_type) ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="feedback.php">

        <input type="hidden"
               name="feedback_csrf_token"
               value="<?= htmlspecialchars($_SESSION["feedback_csrf_token"]) ?>">

        <div class="form-group">
            <label>Your Name *</label>
            <input type="text"
                   name="customer_name"
                   maxlength="100"
                   required>
        </div>

        <div class="form-group">
            <label>Email Address (Optional)</label>
            <input type="email"
                   name="customer_email"
                   maxlength="100">
        </div>

        <div class="form-group">
            <label>Rate Your Experience *</label>

            <select name="rating" required>
                <option value="">Select a rating</option>
                <option value="5">5 - Excellent</option>
                <option value="4">4 - Very Good</option>
                <option value="3">3 - Good</option>
                <option value="2">2 - Fair</option>
                <option value="1">1 - Poor</option>
            </select>
        </div>

        <div class="form-group">
            <label>Feedback Subject *</label>
            <input type="text"
                   name="subject"
                   maxlength="150"
                   placeholder="e.g. Delivery Experience"
                   required>
        </div>

        <div class="form-group">
            <label>Your Feedback *</label>
            <textarea name="message"
                      maxlength="5000"
                      placeholder="Tell us about your experience..."
                      required></textarea>
        </div>

        <button type="submit" class="submit-btn">
            <i class="fa-solid fa-paper-plane"></i>
            Submit Feedback
        </button>

    </form>

    <a href="index.php" class="back-link">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Homepage
    </a>

</div>

</body>
</html>
