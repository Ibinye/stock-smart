
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only administrators and managers can manage suppliers
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["administrator", "manager"], true)
) {
    header("Location: login.php");
    exit;
}

$full_name = $_SESSION["full_name"] ?? "Staff";
$message = "";
$message_type = "";

// Create CSRF token
if (empty($_SESSION["supplier_token"])) {
    $_SESSION["supplier_token"] = bin2hex(random_bytes(32));
}

// Handle supplier actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submitted_token = $_POST["supplier_token"] ?? "";

    if (
        !hash_equals($_SESSION["supplier_token"], $submitted_token)
    ) {
        exit("Invalid request. Please refresh the page and try again.");
    }

    $action = $_POST["action"] ?? "";

    try {

        // Add supplier
        if ($action === "add") {

            $supplier_name = trim($_POST["supplier_name"] ?? "");
            $company_name = trim($_POST["company_name"] ?? "");
            $phone = trim($_POST["phone"] ?? "");
            $email = trim($_POST["email"] ?? "");
            $address = trim($_POST["address"] ?? "");

            if ($supplier_name === "" || $phone === "") {
                throw new Exception("Supplier name and phone number are required.");
            }

            if ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Please enter a valid email address.");
            }

            $stmt = $conn->prepare("
                INSERT INTO suppliers (
                    supplier_name,
                    company_name,
                    phone,
                    email,
                    address
                )
                VALUES (?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $supplier_name,
                $company_name ?: null,
                $phone,
                $email ?: null,
                $address ?: null
            ]);

            $message = "Supplier added successfully!";
            $message_type = "success";
        }

        // Update supplier
        elseif ($action === "update") {

            $id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

            $supplier_name = trim($_POST["supplier_name"] ?? "");
            $company_name = trim($_POST["company_name"] ?? "");
            $phone = trim($_POST["phone"] ?? "");
            $email = trim($_POST["email"] ?? "");
            $address = trim($_POST["address"] ?? "");

            if (!$id || $supplier_name === "" || $phone === "") {
                throw new Exception("Please provide valid supplier details.");
            }

            if ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Please enter a valid email address.");
            }

            $stmt = $conn->prepare("
                UPDATE suppliers
                SET supplier_name = ?,
                    company_name = ?,
                    phone = ?,
                    email = ?,
                    address = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $supplier_name,
                $company_name ?: null,
                $phone,
                $email ?: null,
                $address ?: null,
                $id
            ]);

            $message = "Supplier updated successfully!";
            $message_type = "success";
        }

        // Delete supplier
        elseif ($action === "delete") {

            $id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

            if (!$id) {
                throw new Exception("Invalid supplier selected.");
            }

            $stmt = $conn->prepare("
                DELETE FROM suppliers
                WHERE id = ?
            ");

            $stmt->execute([$id]);

            $message = $stmt->rowCount() > 0
                ? "Supplier deleted successfully!"
                : "Supplier not found.";

            $message_type = "success";
        }

        else {
            throw new Exception("Invalid action.");
        }

    } catch (PDOException $e) {

        error_log("Supplier management error: " . $e->getMessage());

        $message = "Unable to complete the supplier operation.";
        $message_type = "error";

    } catch (Exception $e) {

        $message = $e->getMessage();
        $message_type = "error";
    }
}

// Search suppliers
$search = trim($_GET["search"] ?? "");

if ($search !== "") {

    $stmt = $conn->prepare("
        SELECT *
        FROM suppliers
        WHERE supplier_name LIKE ?
        OR company_name LIKE ?
        OR phone LIKE ?
        OR email LIKE ?
        ORDER BY id DESC
    ");

    $term = "%" . $search . "%";

    $stmt->execute([$term, $term, $term, $term]);

} else {

    $stmt = $conn->query("
        SELECT *
        FROM suppliers
        ORDER BY id DESC
    ");
}

$suppliers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Total suppliers
$total_suppliers = (int) $conn->query("
    SELECT COUNT(*) FROM suppliers
")->fetchColumn();

// Supplier selected for editing
$edit_supplier = null;

if (isset($_GET["edit"])) {

    $edit_id = filter_input(INPUT_GET, "edit", FILTER_VALIDATE_INT);

    if ($edit_id) {
        $edit_stmt = $conn->prepare("
            SELECT * FROM suppliers WHERE id = ?
        ");

        $edit_stmt->execute([$edit_id]);
        $edit_supplier = $edit_stmt->fetch(PDO::FETCH_ASSOC);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Suppliers | Stock Smart</title>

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
            background: #f3f7f4;
            color: #26352b;
            padding: 30px;
        }

        .container {
            max-width: 1200px;
            margin: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .header h1 {
            color: #176b3a;
            margin-bottom: 6px;
        }

        .header p {
            color: #718078;
        }

        .back-btn {
            background: #176b3a;
            color: white;
            padding: 11px 17px;
            border-radius: 7px;
            text-decoration: none;
        }

        .stats {
            background: white;
            padding: 22px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
        }

        .stats i {
            color: #176b3a;
            font-size: 25px;
            margin-bottom: 10px;
        }

        .stats h2 {
            font-size: 28px;
            color: #176b3a;
        }

        .panel {
            background: white;
            padding: 25px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 3px 12px rgba(0,0,0,.04);
        }

        .panel h2 {
            color: #176b3a;
            margin-bottom: 20px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 17px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group.full {
            grid-column: 1 / -1;
        }

        label {
            font-weight: bold;
            font-size: 14px;
        }

        input, textarea {
            padding: 12px;
            border: 1px solid #d9e3dc;
            border-radius: 7px;
            width: 100%;
            font-size: 14px;
        }

        textarea {
            resize: vertical;
            min-height: 85px;
        }

        input:focus, textarea:focus {
            outline: none;
            border-color: #176b3a;
        }

        button {
            border: none;
            cursor: pointer;
            border-radius: 7px;
            padding: 11px 17px;
            font-weight: bold;
        }

        .save-btn {
            background: #176b3a;
            color: white;
            margin-top: 20px;
        }

        .cancel-btn {
            background: #e8eee9;
            color: #34463a;
            text-decoration: none;
            padding: 11px 17px;
            border-radius: 7px;
            display: inline-block;
            margin-top: 20px;
        }

        .message {
            padding: 13px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .success {
            background: #dff4e5;
            color: #176b3a;
        }

        .error {
            background: #fde4e4;
            color: #a32626;
        }

        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .search-form input {
            max-width: 350px;
        }

        .search-btn {
            background: #176b3a;
            color: white;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        th, td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #edf1ee;
            font-size: 14px;
        }

        th {
            background: #edf6ef;
            color: #176b3a;
        }

        .edit-btn {
            background: #e1f0e5;
            color: #176b3a;
            text-decoration: none;
            padding: 8px 11px;
            border-radius: 5px;
            display: inline-block;
            margin-bottom: 5px;
        }

        .delete-btn {
            background: #fde6e6;
            color: #b42323;
        }

        .empty {
            text-align: center;
            padding: 30px;
            color: #7a8980;
        }

        @media (max-width: 650px) {
            body {
                padding: 15px;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .form-group.full {
                grid-column: auto;
            }

            .search-form {
                flex-wrap: wrap;
            }
        }
    </style>
</head>

<body>

<div class="container">

    <div class="header">
        <div>
            <h1><i class="fa-solid fa-truck-field"></i> Supplier Management</h1>
            <p>Manage your Stock Smart suppliers.</p>
        </div>

        <a href="<?php echo htmlspecialchars(
            $_SESSION["role"] === "administrator"
                ? "admin_dashboard.php"
                : "manager_dashboard.php"
        ); ?>" class="back-btn">
            <i class="fa-solid fa-arrow-left"></i> Dashboard
        </a>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?php echo $message_type; ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="stats">
        <i class="fa-solid fa-truck"></i>
        <p>Total Registered Suppliers</p>
        <h2><?php echo $total_suppliers; ?></h2>
    </div>

    <div class="panel">

        <h2>
            <?php echo $edit_supplier ? "Edit Supplier" : "Add New Supplier"; ?>
        </h2>

        <form method="POST">

            <input type="hidden"
                   name="supplier_token"
                   value="<?php echo htmlspecialchars($_SESSION["supplier_token"]); ?>">

            <input type="hidden"
                   name="action"
                   value="<?php echo $edit_supplier ? "update" : "add"; ?>">

            <?php if ($edit_supplier): ?>
                <input type="hidden"
                       name="id"
                       value="<?php echo (int) $edit_supplier["id"]; ?>">
            <?php endif; ?>

            <div class="form-grid">

                <div class="form-group">
                    <label>Supplier Name *</label>
                    <input type="text"
                           name="supplier_name"
                           required
                           value="<?php echo htmlspecialchars($edit_supplier["supplier_name"] ?? ""); ?>">
                </div>

                <div class="form-group">
                    <label>Company Name</label>
                    <input type="text"
                           name="company_name"
                           value="<?php echo htmlspecialchars($edit_supplier["company_name"] ?? ""); ?>">
                </div>

                <div class="form-group">
                    <label>Phone Number *</label>
                    <input type="text"
                           name="phone"
                           required
                           value="<?php echo htmlspecialchars($edit_supplier["phone"] ?? ""); ?>">
                </div>

                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email"
                           name="email"
                           value="<?php echo htmlspecialchars($edit_supplier["email"] ?? ""); ?>">
                </div>

                <div class="form-group full">
                    <label>Address</label>
                    <textarea name="address"><?php echo htmlspecialchars($edit_supplier["address"] ?? ""); ?></textarea>
                </div>

            </div>

            <button type="submit" class="save-btn">
                <i class="fa-solid fa-save"></i>
                <?php echo $edit_supplier ? "Update Supplier" : "Save Supplier"; ?>
            </button>

            <?php if ($edit_supplier): ?>
                <a href="manage_suppliers.php" class="cancel-btn">
                    Cancel
                </a>
            <?php endif; ?>

        </form>

    </div>

    <div class="panel">

        <h2>Registered Suppliers</h2>

        <form method="GET" class="search-form">
            <input type="text"
                   name="search"
                   placeholder="Search supplier..."
                   value="<?php echo htmlspecialchars($search); ?>">

            <button type="submit" class="search-btn">
                <i class="fa-solid fa-search"></i> Search
            </button>

            <a href="manage_suppliers.php" class="cancel-btn" style="margin-top:0;">
                Reset
            </a>
        </form>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Supplier</th>
                        <th>Company</th>
                        <th>Phone</th>
                        <th>Email</th>
                        <th>Address</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($suppliers)): ?>

                    <tr>
                        <td colspan="7" class="empty">
                            No suppliers found.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($suppliers as $supplier): ?>

                        <tr>
                            <td><?php echo (int) $supplier["id"]; ?></td>

                            <td><?php echo htmlspecialchars($supplier["supplier_name"]); ?></td>

                            <td><?php echo htmlspecialchars($supplier["company_name"] ?? "—"); ?></td>

                            <td><?php echo htmlspecialchars($supplier["phone"]); ?></td>

                            <td><?php echo htmlspecialchars($supplier["email"] ?? "—"); ?></td>

                            <td><?php echo htmlspecialchars($supplier["address"] ?? "—"); ?></td>

                            <td>

                                <a class="edit-btn"
                                   href="manage_suppliers.php?edit=<?php echo (int) $supplier["id"]; ?>">
                                    <i class="fa-solid fa-pen"></i> Edit
                                </a>

                                <form method="POST"
                                      onsubmit="return confirm('Are you sure you want to delete this supplier?');">

                                    <input type="hidden"
                                           name="supplier_token"
                                           value="<?php echo htmlspecialchars($_SESSION["supplier_token"]); ?>">

                                    <input type="hidden" name="action" value="delete">

                                    <input type="hidden"
                                           name="id"
                                           value="<?php echo (int) $supplier["id"]; ?>">

                                    <button type="submit" class="delete-btn">
                                        <i class="fa-solid fa-trash"></i> Delete
                                    </button>

                                </form>

                            </td>
                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>
</html>
