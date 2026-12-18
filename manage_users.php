
<?php
session_start();

require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only administrators can manage users
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "administrator"
) {
    header("Location: login.php");
    exit;
}

$admin_id = (int) $_SESSION["user_id"];
$message = "";
$message_type = "";

// Create CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Process submitted forms
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals($_SESSION["csrf_token"], $token)) {

        $message = "Invalid request. Please refresh the page and try again.";
        $message_type = "error";

    } else {

        $action = $_POST["action"] ?? "";

        try {

            // CREATE USER
            if ($action === "create") {

                $full_name = trim($_POST["full_name"] ?? "");
                $email = trim($_POST["email"] ?? "");
                $username = trim($_POST["username"] ?? "");
                $password = $_POST["password"] ?? "";
                $role = $_POST["role"] ?? "";

                $allowed_roles = [
    "administrator",
    "manager",
    "sales_representative",
    "cashier",
    "accounts_officer"
     ];

                if (
                    $full_name === "" ||
                    $email === "" ||
                    $username === "" ||
                    $password === "" ||
                    $role === ""
                ) {
                    throw new Exception("Please complete all fields.");

                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

                    throw new Exception("Please enter a valid email address.");

                } elseif (strlen($password) < 8) {

                    throw new Exception("Password must contain at least 8 characters.");

                } elseif (!in_array($role, $allowed_roles, true)) {

                    throw new Exception("Please select a valid user role.");
                }

                // Check duplicate username or email
                $check = $conn->prepare(
                    "SELECT id FROM users WHERE username = ? OR email = ?"
                );

                $check->execute([$username, $email]);

                if ($check->fetch()) {
                    throw new Exception("That username or email is already registered.");
                }

                // Hash password
                $hashed_password = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // Create user (active by default)
                $insert = $conn->prepare("
                    INSERT INTO users
                    (full_name, email, username, password, role, account_status)
                    VALUES (?, ?, ?, ?, ?, 'active')
                ");

                $insert->execute([
                    $full_name,
                    $email,
                    $username,
                    $hashed_password,
                    $role
                ]);

                $message = "User account created successfully!";
                $message_type = "success";
            }

            // UPDATE USER ROLE
            elseif ($action === "update_role") {

                $user_id = (int)($_POST["user_id"] ?? 0);
                $new_role = $_POST["role"] ?? "";

                $allowed_roles = [
    "administrator",
    "manager",
    "sales_representative",
    "cashier",
    "accounts_officer"
     ];

                if (
                    $user_id <= 0 ||
                    !in_array($new_role, $allowed_roles, true)
                ) {
                    throw new Exception("Invalid user or role selected.");

                } elseif ($user_id === $admin_id) {

                    throw new Exception("You cannot change your own administrator role.");
                }

                $update = $conn->prepare(
                    "UPDATE users SET role = ? WHERE id = ?"
                );

                $update->execute([$new_role, $user_id]);

                $message = $update->rowCount() > 0
                    ? "User role updated successfully!"
                    : "No changes were made to this user's role.";

                $message_type = "success";
            }

            // ACTIVATE OR DEACTIVATE USER
            elseif ($action === "change_status") {

                $user_id = (int)($_POST["user_id"] ?? 0);
                $new_status = $_POST["account_status"] ?? "";

                if ($user_id <= 0) {
                    throw new Exception("Invalid user selected.");
                }

                if (!in_array($new_status, ["active", "inactive"], true)) {
                    throw new Exception("Invalid account status.");
                }

                if ($user_id === $admin_id) {
                    throw new Exception("You cannot deactivate your own administrator account.");
                }

                // Update account status
                $update = $conn->prepare("
                    UPDATE users
                    SET account_status = ?
                    WHERE id = ?
                ");

                $update->execute([$new_status, $user_id]);

                if ($update->rowCount() > 0) {

                    $message = $new_status === "active"
                        ? "User account activated successfully!"
                        : "User account deactivated successfully!";

                } else {

                    $check_user = $conn->prepare("
                        SELECT id, account_status
                        FROM users
                        WHERE id = ?
                    ");

                    $check_user->execute([$user_id]);
                    $existing_user = $check_user->fetch(PDO::FETCH_ASSOC);

                    if (!$existing_user) {
                        throw new Exception("User account was not found.");
                    }

                    $message = "The account is already " . $new_status . ".";
                }

                $message_type = "success";
            }

            // DELETE USER
            elseif ($action === "delete") {

                $user_id = (int)($_POST["user_id"] ?? 0);

                if ($user_id <= 0) {
                    throw new Exception("Invalid user selected.");

                } elseif ($user_id === $admin_id) {

                    throw new Exception("You cannot delete your own administrator account.");
                }

                $delete = $conn->prepare(
                    "DELETE FROM users WHERE id = ?"
                );

                $delete->execute([$user_id]);

                if ($delete->rowCount() > 0) {
                    $message = "User account deleted successfully!";
                    $message_type = "success";
                } else {
                    $message = "User account was not found.";
                    $message_type = "error";
                }
            }

            else {
                throw new Exception("Invalid action.");
            }

        } catch (PDOException $e) {

            $message = "Database operation failed. Please try again.";
            $message_type = "error";

        } catch (Exception $e) {

            $message = $e->getMessage();
            $message_type = "error";
        }
    }
}


// Retrieve all users
$stmt = $conn->query("
    SELECT
        id,
        full_name,
        email,
        username,
        role,
        account_status,
        created_at
    FROM users
    ORDER BY id DESC
");

$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Users | Stock Smart</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <link rel="stylesheet" href="css/dashboard.css">
    <link rel="stylesheet" href="css/manage_users.css">

    <style>

        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .status-active {
            background: #d1e7dd;
            color: #176b3a;
        }

        .status-inactive {
            background: #f8d7da;
            color: #842029;
        }

        .status-button {
            border: none;
            padding: 9px 12px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            margin: 3px 0;
        }

        .deactivate-button {
            background: #fff0f0;
            color: #dc3545;
        }

        .activate-button {
            background: #e4f5e9;
            color: #198754;
        }

        .status-button:hover {
            opacity: 0.8;
        }

        .user-actions {
            min-width: 190px;
        }

        .status-form {
            margin: 5px 0;
        }

    </style>

</head>

<body>

<div class="dashboard-container">

    <!-- SIDEBAR -->
    <aside class="sidebar">

        <div class="sidebar-brand">
            <i class="fa-solid fa-cube"></i>
            <h2>Stock <span>Smart</span></h2>
        </div>

        <p class="menu-heading">ADMINISTRATOR MENU</p>

        <nav>

            <a href="admin_dashboard.php">
                <i class="fa-solid fa-house"></i>
                Dashboard
            </a>

            <a href="manage_users.php" class="active">
                <i class="fa-solid fa-users"></i>
                Manage Users
            </a>

            <a href="add_product.php">
                <i class="fa-solid fa-plus"></i>
                Add Product
            </a>

            <a href="manage_products.php">
                <i class="fa-solid fa-boxes-stacked"></i>
                Manage Products
            </a>

            <a href="stock_levels.php">
                <i class="fa-solid fa-chart-column"></i>
                Stock Levels
            </a>

            <a href="low_stock.php">
                <i class="fa-solid fa-triangle-exclamation"></i>
                Low Stock Alerts
            </a>

        </nav>

        <div class="sidebar-bottom">

            <a href="logout.php">
                <i class="fa-solid fa-right-from-bracket"></i>
                Logout
            </a>

        </div>

    </aside>


    <!-- MAIN CONTENT -->
    <main class="main-content">

        <header class="topbar">

            <div>
                <h1>Manage Users</h1>
                <p>Create accounts and manage system user roles and access.</p>
            </div>

            <div class="user-profile">
                <i class="fa-solid fa-circle-user"></i>
                <span><?php echo e($_SESSION["full_name"]); ?></span>
            </div>

        </header>


        <section class="users-intro">

            <div>
                <h2>User Management</h2>

                <p>
                    Manage the people who have access to Stock Smart.
                    Assign roles and control account access.
                </p>
            </div>

            <i class="fa-solid fa-users-gear"></i>

        </section>


        <?php if ($message !== ""): ?>

            <div class="user-message <?php echo e($message_type); ?>">
                <?php echo e($message); ?>
            </div>

        <?php endif; ?>


        <!-- CREATE USER FORM -->
        <section class="user-form-section">

            <div class="section-heading">

                <h2>
                    <i class="fa-solid fa-user-plus"></i>
                    Create New User
                </h2>

                <p>Enter the details of the new staff member.</p>

            </div>


            <form method="POST" action="manage_users.php" class="user-form">

                <input type="hidden" name="csrf_token"
                       value="<?php echo e($_SESSION["csrf_token"]); ?>">

                <input type="hidden" name="action" value="create">


                <div class="user-form-grid">

                    <div class="form-field">

                        <label for="full_name">Full Name</label>

                        <input type="text" id="full_name" name="full_name"
                               placeholder="Enter full name" required>

                    </div>


                    <div class="form-field">

                        <label for="email">Email Address</label>

                        <input type="email" id="email" name="email"
                               placeholder="Enter email address" required>

                    </div>


                    <div class="form-field">

                        <label for="username">Username</label>

                        <input type="text" id="username" name="username"
                               placeholder="Choose a username" required>

                    </div>


                    <div class="form-field">

                        <label for="password">Temporary Password</label>

                        <input type="password" id="password" name="password"
                               placeholder="At least 8 characters"
                               minlength="8" required>

                    </div>


                    <div class="form-field">

                        <label for="role">Assign Role</label>

                        <select id="role" name="role" required>

                            <option value="">Select a role</option>

                            <option value="administrator">Administrator</option>

                            <option value="manager">Manager</option>

                            <option value="sales_representative">
                                Sales Representative
                            </option>

                            <option value="cashier">Cashier</option>

                       <option value="accounts_officer">
                      Accounts Officer
                       </option>

                        </select>

                    </div>

                </div>


                <button type="submit" class="create-user-button">

                    <i class="fa-solid fa-user-plus"></i>
                    Create User Account

                </button>

            </form>

        </section>


        <!-- REGISTERED USERS TABLE -->
        <section class="registered-users">

            <div class="section-heading">

                <h2>Registered Users</h2>

                <p>
                    Total registered users:
                    <strong><?php echo count($users); ?></strong>
                </p>

            </div>


            <div class="table-container">

                <table class="users-table">

                    <thead>

                        <tr>

                            <th>Full Name</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Account Status</th>
                            <th>Date Registered</th>
                            <th>Actions</th>

                        </tr>

                    </thead>


                    <tbody>

                    <?php if (count($users) > 0): ?>

                        <?php foreach ($users as $user): ?>

                            <tr>

                                <td><?php echo e($user["full_name"]); ?></td>

                                <td><?php echo e($user["username"]); ?></td>

                                <td><?php echo e($user["email"]); ?></td>


                                <td>

                                    <span class="role-badge">

                                        <?php
                                        echo e(ucwords(
                                            str_replace("_", " ", $user["role"])
                                        ));
                                        ?>

                                    </span>

                                </td>


                                <!-- ACCOUNT STATUS -->
                                <td>

                                    <?php if ($user["account_status"] === "active"): ?>

                                        <span class="status-badge status-active">
                                            Active
                                        </span>

                                    <?php else: ?>

                                        <span class="status-badge status-inactive">
                                            Inactive
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <td>

                                    <?php echo e(date(
                                        "d M Y",
                                        strtotime($user["created_at"])
                                    )); ?>

                                </td>


                                <!-- USER ACTIONS -->
                                <td class="user-actions">

                                    <?php if ((int)$user["id"] !== $admin_id): ?>


                                        <!-- UPDATE ROLE -->
                                        <form method="POST"
                                              action="manage_users.php"
                                              class="role-form">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?php echo e($_SESSION["csrf_token"]); ?>">

                                            <input type="hidden" name="action"
                                                   value="update_role">

                                            <input type="hidden" name="user_id"
                                                   value="<?php echo (int)$user["id"]; ?>">


                                            <select name="role"
                                                    aria-label="Change user role">

                                                <option value="administrator"
                                                    <?php echo $user["role"] === "administrator" ? "selected" : ""; ?>>
                                                    Administrator
                                                </option>

                                                <option value="manager"
                                                    <?php echo $user["role"] === "manager" ? "selected" : ""; ?>>
                                                    Manager
                                                </option>

                                                <option value="sales_representative"
                                                    <?php echo $user["role"] === "sales_representative" ? "selected" : ""; ?>>
                                                    Sales Representative
                                                </option>

                                                <option value="cashier"
                                        <?php echo $user["role"] === "cashier" ? "selected" : ""; ?>>
                                        Cashier
                                        </option>

                            <option value="accounts_officer"
                           <?php echo $user["role"] === "accounts_officer" ? "selected" : ""; ?>>
                                    Accounts Officer
                                               </option>

                                            </select>


                                            <button type="submit" class="update-button">
                                                Update Role
                                            </button>

                                        </form>


                                        <!-- ACTIVATE / DEACTIVATE -->
                                        <form method="POST"
                                              action="manage_users.php"
                                              class="status-form"
                                              onsubmit="return confirm('Are you sure you want to change this account status?');">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?php echo e($_SESSION["csrf_token"]); ?>">

                                            <input type="hidden" name="action"
                                                   value="change_status">

                                            <input type="hidden" name="user_id"
                                                   value="<?php echo (int)$user["id"]; ?>">


                                            <?php if ($user["account_status"] === "active"): ?>

                                                <input type="hidden"
                                                       name="account_status"
                                                       value="inactive">

                                                <button type="submit"
                                                        class="status-button deactivate-button">

                                                    <i class="fa-solid fa-user-slash"></i>
                                                    Deactivate

                                                </button>

                                            <?php else: ?>

                                                <input type="hidden"
                                                       name="account_status"
                                                       value="active">

                                                <button type="submit"
                                                        class="status-button activate-button">

                                                    <i class="fa-solid fa-user-check"></i>
                                                    Activate

                                                </button>

                                            <?php endif; ?>

                                        </form>


                                        <!-- DELETE USER -->
                                        <form method="POST"
                                              action="manage_users.php"
                                              onsubmit="return confirm('Are you sure you want to permanently delete this user?');">

                                            <input type="hidden" name="csrf_token"
                                                   value="<?php echo e($_SESSION["csrf_token"]); ?>">

                                            <input type="hidden" name="action"
                                                   value="delete">

                                            <input type="hidden" name="user_id"
                                                   value="<?php echo (int)$user["id"]; ?>">


                                            <button type="submit" class="delete-button">

                                                <i class="fa-solid fa-trash"></i>
                                                Delete

                                            </button>

                                        </form>


                                    <?php else: ?>

                                        <span class="current-user">
                                            Your Account
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="7">
                                No users have registered yet.
                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>


        <footer class="dashboard-footer">

            &copy; <?php echo date("Y"); ?> Stock Smart.

        </footer>

    </main>

</div>

</body>
</html>
