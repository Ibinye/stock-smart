
<?php
session_start();
require_once "config/db.php";
require_once "includes/check_account_status.php";

// Only administrators and managers can export reports
if (
    !isset($_SESSION["user_id"]) ||
    !in_array($_SESSION["role"] ?? "", ["administrator", "manager"], true)
) {
    header("Location: login.php");
    exit;
}

function csvSafe(mixed $value): string {
    $value = (string)($value ?? "");

    if (preg_match('/^[\s]*[=+\-@]/', $value)) {
        return "'" . $value;
    }

    return $value;
}

// Export selected report
$report_type = $_GET["type"] ?? "";

$allowed_reports = [
    "products",
    "sales",
    "orders",
    "stock_movements"
];

if (!in_array($report_type, $allowed_reports, true)) {
    http_response_code(400);
    exit("Invalid report type.");
}

// Prepare report data
// Prepare report data
$sql = "";
$filename = "";
$headers = [];

switch ($report_type) {

    case "products":
        $sql = "
            SELECT
                id,
                product_name,
                category,
                price,
                quantity
            FROM products
            ORDER BY product_name ASC
        ";
        $filename = "stock_smart_products.csv";
        $headers = [
            "Product ID",
            "Product Name",
            "Category",
            "Price",
            "Available Quantity"
        ];
        break;

    case "sales":
        $sql = "
            SELECT
                sales.id,
                sales.receipt_number,
                products.product_name,
                users.full_name,
                sales.quantity_sold,
                sales.unit_price,
                sales.total_amount,
                sales.sale_date
            FROM sales
            INNER JOIN products ON sales.product_id = products.id
            INNER JOIN users ON sales.user_id = users.id
            ORDER BY sales.sale_date DESC
        ";
        $filename = "stock_smart_sales.csv";
        $headers = [
            "Sale ID",
            "Receipt Number",
            "Product",
            "Sales Representative",
            "Quantity Sold",
            "Unit Price",
            "Total Amount",
            "Sale Date"
        ];
        break;

    
case "orders":
    $sql = "
        SELECT
            id,
            order_number,
            customer_name,
            customer_email,
            customer_phone,
            delivery_method,
            delivery_address,
            total_amount,
            order_status,
            payment_method,
            payment_status,
            created_at
        FROM orders
        ORDER BY created_at DESC
    ";

    $filename = "stock_smart_orders.csv";

    $headers = [
        "Order ID",
        "Order Number",
        "Customer Name",
        "Customer Email",
        "Customer Phone",
        "Delivery Method",
        "Delivery Address",
        "Total Amount",
        "Order Status",
        "Payment Method",
        "Payment Status",
        "Order Date"
    ];
    break;


    case "stock_movements":
        $sql = "
            SELECT
                stock_movements.id,
                products.product_name,
                stock_movements.movement_type,
                stock_movements.quantity,
                stock_movements.previous_stock,
                stock_movements.new_stock,
                COALESCE(users.full_name, 'Customer order') AS staff_name,
                stock_movements.notes,
                stock_movements.created_at
            FROM stock_movements
            INNER JOIN products
                ON stock_movements.product_id = products.id
            LEFT JOIN users
                ON stock_movements.user_id = users.id
            ORDER BY stock_movements.created_at DESC
        ";
        $filename = "stock_smart_stock_movements.csv";
        $headers = [
            "Movement ID",
            "Product",
            "Movement Type",
            "Quantity",
            "Previous Stock",
            "New Stock",
            "Staff",
            "Notes",
            "Date"
        ];
        break;
}

$stmt = $conn->query($sql);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Send CSV download
header("Content-Type: text/csv; charset=UTF-8");
header('Content-Disposition: attachment; filename="' . $filename . '"');
header("Pragma: no-cache");
header("Expires: 0");

$output = fopen("php://output", "w");

// UTF-8 BOM helps Microsoft Excel display characters correctly
fwrite($output, "\xEF\xBB\xBF");

// Write column headings
fputcsv($output, $headers);

// Write report records
foreach ($records as $record) {
    $row = [];

    foreach ($record as $value) {
        $row[] = csvSafe($value);
    }

    fputcsv($output, $row);
}

fclose($output);
exit;
