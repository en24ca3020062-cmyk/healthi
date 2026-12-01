<?php
require_once "../includes/auth.php";
requireRole("medical_shop");
require_once "../config/db.php";

$shop_id = $_SESSION["user_id"];

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

// UPDATE ORDER STATUS
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_status"])) {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {

        $error = "Invalid request. Please try again.";

    } else {

        $order_id = (int)($_POST["order_id"] ?? 0);
        $new_status = $_POST["status"] ?? "";

        $allowed_statuses = [
            "pending",
            "processing",
            "completed",
            "cancelled"
        ];

        if (
            $order_id <= 0 ||
            !in_array($new_status, $allowed_statuses, true)
        ) {

            $error = "Invalid order details.";

        } else {

            // Update only orders belonging to this shop
            $update = $conn->prepare("
                UPDATE orders
                SET status = ?
                WHERE id = ?
                AND shop_user_id = ?
            ");

            $update->bind_param(
                "sii",
                $new_status,
                $order_id,
                $shop_id
            );

            if ($update->execute() && $update->affected_rows >= 0) {

                $message = "Order status updated successfully!";

            } else {

                $error = "Unable to update order status.";

            }

            $update->close();
        }
    }
}

// SEARCH AND FILTER
$search = trim($_GET["search"] ?? "");
$status_filter = trim($_GET["status"] ?? "");

$sql = "
    SELECT
        o.id,
        o.patient_id,
        o.total_amount,
        o.delivery_address,
        o.status,
        o.created_at,
        u.name AS patient_name,
        u.email AS patient_email,
        u.phone AS patient_phone
    FROM orders o
    INNER JOIN users u ON o.patient_id = u.id
    WHERE o.shop_user_id = ?
";

$params = [$shop_id];
$types = "i";

if ($search !== "") {

    $sql .= "
        AND (
            CAST(o.id AS CHAR) LIKE ?
            OR u.name LIKE ?
            OR u.email LIKE ?
            OR u.phone LIKE ?
        )
    ";

    $keyword = "%" . $search . "%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;

    $types .= "ssss";
}

if ($status_filter !== "") {

    $valid_filters = [
        "pending",
        "processing",
        "completed",
        "cancelled"
    ];

    if (in_array($status_filter, $valid_filters, true)) {

        $sql .= " AND o.status = ?";

        $params[] = $status_filter;
        $types .= "s";

    }
}

$sql .= " ORDER BY o.created_at DESC";

$stmt = $conn->prepare($sql);

$stmt->bind_param($types, ...$params);

$stmt->execute();

$orders = $stmt->get_result();

// ORDER STATISTICS
$statsStmt = $conn->prepare("
    SELECT
        COUNT(*) AS total_orders,
        SUM(status = 'pending') AS pending_orders,
        SUM(status = 'processing') AS processing_orders,
        SUM(status = 'completed') AS completed_orders,
        SUM(status = 'cancelled') AS cancelled_orders
    FROM orders
    WHERE shop_user_id = ?
");

$statsStmt->bind_param("i", $shop_id);

$statsStmt->execute();

$stats = $statsStmt->get_result()->fetch_assoc();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Orders | Health.i</title>

<style>

/* GENERAL */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: Arial, sans-serif;
}

body {
    background: #f4f7fb;
    color: #263445;
}

a {
    text-decoration: none;
}

/* LAYOUT */

.dashboard-container {
    display: flex;
    min-height: 100vh;
}

/* SIDEBAR */

.sidebar {
    width: 250px;
    background: #142d4e;
    color: white;
    padding: 30px 18px;
    position: fixed;
    height: 100vh;
    top: 0;
    left: 0;
}

.sidebar h2 {
    text-align: center;
    font-size: 28px;
    margin-bottom: 40px;
    color: #43d9b0;
}

.sidebar ul {
    list-style: none;
}

.sidebar ul li {
    margin-bottom: 10px;
}

.sidebar ul li a {
    display: block;
    color: #dce6f3;
    padding: 13px 15px;
    border-radius: 8px;
    transition: 0.3s;
    font-size: 15px;
}

.sidebar ul li a:hover,
.sidebar ul li a.active {
    background: #24496f;
    color: white;
}

/* MAIN CONTENT */

.main-content {
    margin-left: 250px;
    width: calc(100% - 250px);
    padding: 35px;
}

.dashboard-header {
    margin-bottom: 30px;
}

.dashboard-header h1 {
    font-size: 30px;
    color: #142d4e;
    margin-bottom: 8px;
}

.dashboard-header p {
    color: #78879a;
    font-size: 14px;
}

/* ALERTS */

.alert {
    padding: 14px 18px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 14px;
}

.success {
    background: #dff8ed;
    color: #13734e;
}

.danger {
    background: #ffe5e5;
    color: #b42323;
}

/* STATISTICS */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 13px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.stat-card .icon {
    font-size: 25px;
    margin-bottom: 12px;
}

.stat-card h3 {
    color: #718096;
    font-size: 12px;
    margin-bottom: 10px;
}

.stat-card h2 {
    color: #142d4e;
    font-size: 26px;
}

/* CONTENT CARD */

.content-card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    margin-bottom: 25px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.content-card h2 {
    font-size: 21px;
    color: #142d4e;
    margin-bottom: 22px;
}

/* SEARCH FORM */

.search-form {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 22px;
}

.search-form input,
.search-form select {
    flex: 1;
    min-width: 180px;
    padding: 13px 15px;
    border: 1px solid #dce3ec;
    border-radius: 8px;
    outline: none;
    font-size: 14px;
    background: white;
}

.search-form input:focus,
.search-form select:focus {
    border-color: #20b99a;
    box-shadow: 0 0 0 3px rgba(32,185,154,0.1);
}

.search-btn {
    background: #20b99a;
    color: white;
    border: none;
    padding: 13px 23px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: bold;
}

.search-btn:hover {
    background: #15977d;
}

.reset-btn {
    background: #edf2f7;
    color: #40536a;
    padding: 13px 20px;
    border-radius: 8px;
}

/* ORDER CARD */

.order-card {
    border: 1px solid #e5ebf2;
    border-radius: 12px;
    margin-bottom: 22px;
    overflow: hidden;
    transition: 0.3s;
}

.order-card:hover {
    box-shadow: 0 8px 20px rgba(20,45,78,0.07);
}

/* ORDER HEADER */

.order-header {
    background: #f8fafc;
    padding: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    border-bottom: 1px solid #edf0f4;
}

.order-header h3 {
    color: #142d4e;
    font-size: 18px;
    margin-bottom: 7px;
}

.order-header p {
    color: #8290a2;
    font-size: 13px;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 7px 13px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
    text-transform: capitalize;
}

.pending {
    background: #fff3cd;
    color: #946c00;
}

.processing {
    background: #e0eaff;
    color: #2856a3;
}

.completed {
    background: #dff8ed;
    color: #13734e;
}

.cancelled {
    background: #ffe5e5;
    color: #b42323;
}

/* ORDER BODY */

.order-body {
    padding: 22px;
}

.order-details {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
    margin-bottom: 22px;
}

.detail-box {
    background: #f8fafc;
    padding: 15px;
    border-radius: 8px;
}

.detail-box label {
    display: block;
    color: #8290a2;
    font-size: 12px;
    margin-bottom: 7px;
}

.detail-box p {
    color: #34465c;
    font-size: 14px;
    font-weight: bold;
    word-break: break-word;
}

/* MEDICINE TABLE */

.table-container {
    width: 100%;
    overflow-x: auto;
}

.order-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 500px;
    margin-top: 12px;
}

.order-table th {
    background: #f1f5f9;
    color: #34465c;
    padding: 13px;
    text-align: left;
    font-size: 12px;
}

.order-table td {
    padding: 13px;
    border-bottom: 1px solid #edf0f4;
    font-size: 13px;
    color: #64748b;
}

/* TOTAL */

.order-total {
    text-align: right;
    padding: 18px 0;
    border-top: 1px solid #edf0f4;
    margin-top: 15px;
}

.order-total h3 {
    color: #15977d;
    font-size: 20px;
}

/* UPDATE STATUS */

.status-form {
    display: flex;
    gap: 10px;
    align-items: center;
    flex-wrap: wrap;
    border-top: 1px solid #edf0f4;
    padding-top: 18px;
    margin-top: 10px;
}

.status-form label {
    font-size: 13px;
    color: #34465c;
    font-weight: bold;
}

.status-form select {
    padding: 10px 13px;
    border: 1px solid #dce3ec;
    border-radius: 7px;
    outline: none;
}

.update-btn {
    background: #20b99a;
    color: white;
    border: none;
    padding: 11px 17px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
    font-size: 12px;
}

.update-btn:hover {
    background: #15977d;
}

/* EMPTY STATE */

.empty-state {
    text-align: center;
    padding: 45px 20px;
    background: #f8fafc;
    border-radius: 10px;
    color: #718096;
}

.empty-state h3 {
    color: #34465c;
    margin-bottom: 10px;
}

/* RESPONSIVE */

@media (max-width: 1200px) {

    .stats-grid {
        grid-template-columns: repeat(3, 1fr);
    }

}

@media (max-width: 900px) {

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media (max-width: 768px) {

    .sidebar {
        width: 200px;
    }

    .main-content {
        margin-left: 200px;
        width: calc(100% - 200px);
        padding: 20px;
    }

    .order-details {
        grid-template-columns: 1fr;
    }

}

@media (max-width: 550px) {

    .dashboard-container {
        display: block;
    }

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .sidebar h2 {
        margin-bottom: 20px;
    }

    .main-content {
        margin-left: 0;
        width: 100%;
        padding: 18px;
    }

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .search-form {
        flex-direction: column;
    }

    .search-form input,
    .search-form select,
    .search-btn,
    .reset-btn {
        width: 100%;
    }

    .order-header {
        align-items: flex-start;
        flex-direction: column;
    }

}

</style>

</head>

<body>

<div class="dashboard-container">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <h2>Health.i</h2>

        <ul>

            <li>
                <a href="dashboard.php">Dashboard</a>
            </li>

            <li>
                <a href="medicines.php">Manage Medicines</a>
            </li>

            <li>
                <a href="orders.php" class="active">Manage Orders</a>
            </li>

            <li>
                <a href="../logout.php">Logout</a>
            </li>

        </ul>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main-content">

        <div class="dashboard-header">

            <h1>Manage Orders</h1>

            <p>View patient orders and manage their status.</p>

        </div>

        <!-- ALERTS -->

        <?php if ($message !== "") { ?>

            <div class="alert success">
                <?php echo htmlspecialchars($message); ?>
            </div>

        <?php } ?>

        <?php if ($error !== "") { ?>

            <div class="alert danger">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php } ?>

        <!-- STATISTICS -->

        <div class="stats-grid">

            <div class="stat-card">
                <div class="icon">📦</div>
                <h3>Total Orders</h3>
                <h2><?php echo (int)$stats["total_orders"]; ?></h2>
            </div>

            <div class="stat-card">
                <div class="icon">⏳</div>
                <h3>Pending</h3>
                <h2><?php echo (int)$stats["pending_orders"]; ?></h2>
            </div>

            <div class="stat-card">
                <div class="icon">🔄</div>
                <h3>Processing</h3>
                <h2><?php echo (int)$stats["processing_orders"]; ?></h2>
            </div>

            <div class="stat-card">
                <div class="icon">✅</div>
                <h3>Completed</h3>
                <h2><?php echo (int)$stats["completed_orders"]; ?></h2>
            </div>

            <div class="stat-card">
                <div class="icon">❌</div>
                <h3>Cancelled</h3>
                <h2><?php echo (int)$stats["cancelled_orders"]; ?></h2>
            </div>

        </div>

        <!-- ORDERS -->

        <div class="content-card">

            <h2>Customer Orders</h2>

            <!-- SEARCH -->

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search order ID, patient name, email or phone"
                    value="<?php echo htmlspecialchars($search); ?>"
                >

                <select name="status">

                    <option value="">All Orders</option>

                    <option value="pending"
                        <?php echo $status_filter === "pending" ? "selected" : ""; ?>>
                        Pending
                    </option>

                    <option value="processing"
                        <?php echo $status_filter === "processing" ? "selected" : ""; ?>>
                        Processing
                    </option>

                    <option value="completed"
                        <?php echo $status_filter === "completed" ? "selected" : ""; ?>>
                        Completed
                    </option>

                    <option value="cancelled"
                        <?php echo $status_filter === "cancelled" ? "selected" : ""; ?>>
                        Cancelled
                    </option>

                </select>

                <button type="submit" class="search-btn">
                    Search
                </button>

                <a href="orders.php" class="reset-btn">
                    Reset
                </a>

            </form>

            <!-- ORDER LIST -->

            <?php if ($orders->num_rows > 0) { ?>

                <?php while ($order = $orders->fetch_assoc()) { ?>

                    <div class="order-card">

                        <!-- ORDER HEADER -->

                        <div class="order-header">

                            <div>

                                <h3>
                                    Order #<?php echo (int)$order["id"]; ?>
                                </h3>

                                <p>
                                    Placed on:

                                    <?php
                                    echo date(
                                        "d M Y, h:i A",
                                        strtotime($order["created_at"])
                                    );
                                    ?>

                                </p>

                            </div>

                            <span class="status <?php echo htmlspecialchars($order["status"]); ?>">

                                <?php echo htmlspecialchars($order["status"]); ?>

                            </span>

                        </div>

                        <!-- ORDER BODY -->

                        <div class="order-body">

                            <!-- PATIENT DETAILS -->

                            <div class="order-details">

                                <div class="detail-box">

                                    <label>Patient Name</label>

                                    <p>
                                        <?php echo htmlspecialchars($order["patient_name"]); ?>
                                    </p>

                                </div>

                                <div class="detail-box">

                                    <label>Email Address</label>

                                    <p>
                                        <?php echo htmlspecialchars($order["patient_email"]); ?>
                                    </p>

                                </div>

                                <div class="detail-box">

                                    <label>Phone Number</label>

                                    <p>
                                        <?php echo htmlspecialchars($order["patient_phone"] ?? "Not provided"); ?>
                                    </p>

                                </div>

                                <div class="detail-box">

                                    <label>Delivery Address</label>

                                    <p>
                                        <?php echo nl2br(htmlspecialchars($order["delivery_address"])); ?>
                                    </p>

                                </div>

                            </div>

                            <!-- ORDER ITEMS -->

                            <h3 style="color:#142d4e; margin-bottom:12px;">
                                Ordered Medicines
                            </h3>

                            <?php

                            $itemStmt = $conn->prepare("
                                SELECT
                                    oi.medicine_id,
                                    oi.quantity,
                                    oi.price,
                                    m.medicine_name
                                FROM order_items oi
                                INNER JOIN medicines m ON oi.medicine_id = m.id
                                WHERE oi.order_id = ?
                                AND m.shop_user_id = ?
                            ");

                            $itemStmt->bind_param(
                                "ii",
                                $order["id"],
                                $shop_id
                            );

                            $itemStmt->execute();

                            $items = $itemStmt->get_result();

                            ?>

                            <div class="table-container">

                                <table class="order-table">

                                    <thead>

                                        <tr>
                                            <th>Medicine</th>
                                            <th>Quantity</th>
                                            <th>Price</th>
                                            <th>Subtotal</th>
                                        </tr>

                                    </thead>

                                    <tbody>

                                        <?php if ($items->num_rows > 0) { ?>

                                            <?php while ($item = $items->fetch_assoc()) { ?>

                                                <tr>

                                                    <td>
                                                        <?php echo htmlspecialchars($item["medicine_name"]); ?>
                                                    </td>

                                                    <td>
                                                        <?php echo (int)$item["quantity"]; ?>
                                                    </td>

                                                    <td>
                                                        ₹<?php echo number_format((float)$item["price"], 2); ?>
                                                    </td>

                                                    <td>
                                                        ₹<?php echo number_format(
                                                            (float)$item["price"] * (int)$item["quantity"],
                                                            2
                                                        ); ?>
                                                    </td>

                                                </tr>

                                            <?php } ?>

                                        <?php } else { ?>

                                            <tr>
                                                <td colspan="4">
                                                    No order items found.
                                                </td>
                                            </tr>

                                        <?php } ?>

                                    </tbody>

                                </table>

                            </div>

                            <?php $itemStmt->close(); ?>

                            <!-- TOTAL -->

                            <div class="order-total">

                                <h3>
                                    Total: ₹<?php echo number_format((float)$order["total_amount"], 2); ?>
                                </h3>

                            </div>

                            <!-- UPDATE STATUS -->

                            <form method="POST" class="status-form">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                >

                                <input
                                    type="hidden"
                                    name="order_id"
                                    value="<?php echo (int)$order["id"]; ?>"
                                >

                                <label>Update Order Status:</label>

                                <select name="status" required>

                                    <option value="pending"
                                        <?php echo $order["status"] === "pending" ? "selected" : ""; ?>>
                                        Pending
                                    </option>

                                    <option value="processing"
                                        <?php echo $order["status"] === "processing" ? "selected" : ""; ?>>
                                        Processing
                                    </option>

                                    <option value="completed"
                                        <?php echo $order["status"] === "completed" ? "selected" : ""; ?>>
                                        Completed
                                    </option>

                                    <option value="cancelled"
                                        <?php echo $order["status"] === "cancelled" ? "selected" : ""; ?>>
                                        Cancelled
                                    </option>

                                </select>

                                <button
                                    type="submit"
                                    name="update_status"
                                    class="update-btn"
                                >
                                    Update Status
                                </button>

                            </form>

                        </div>

                    </div>

                <?php } ?>

            <?php } else { ?>

                <div class="empty-state">

                    <h3>No Orders Found</h3>

                    <p>
                        Customer orders will appear here when patients place orders.
                    </p>

                </div>

            <?php } ?>

        </div>

    </main>

</div>

</body>
</html>

<?php
$stmt->close();
$statsStmt->close();
$conn->close();
?>