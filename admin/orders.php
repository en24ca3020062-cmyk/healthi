<?php
require_once "../includes/auth.php";
requireRole("admin");
require_once "../config/db.php";

// CSRF Token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

// Update Order Status
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_status"])) {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $error = "Invalid request. Please try again.";
    } else {

        $order_id = (int)$_POST["order_id"];
        $status = $_POST["status"];

        $allowed_statuses = [
            "pending",
            "processing",
            "completed",
            "cancelled"
        ];

        if ($order_id <= 0 || !in_array($status, $allowed_statuses, true)) {
            $error = "Invalid order details.";
        } else {

            $stmt = $conn->prepare(
                "UPDATE orders SET status = ? WHERE id = ?"
            );

            $stmt->bind_param("si", $status, $order_id);

            if ($stmt->execute()) {
                $message = "Order status updated successfully!";
            } else {
                $error = "Unable to update order status.";
            }

            $stmt->close();
        }
    }
}

// Search and Filter
$search = trim($_GET["search"] ?? "");
$status_filter = $_GET["status"] ?? "";

$allowed_filters = [
    "",
    "pending",
    "processing",
    "completed",
    "cancelled"
];

if (!in_array($status_filter, $allowed_filters, true)) {
    $status_filter = "";
}

// Dashboard Counts
$counts = [];

$count_query = "
    SELECT
        COUNT(*) AS total,
        SUM(status = 'pending') AS pending,
        SUM(status = 'processing') AS processing,
        SUM(status = 'completed') AS completed,
        SUM(status = 'cancelled') AS cancelled
    FROM orders
";

$count_result = $conn->query($count_query);
$counts = $count_result->fetch_assoc();

// Fetch Orders
$sql = "
    SELECT
        o.id,
        o.patient_id,
        o.shop_user_id,
        o.total_amount,
        o.delivery_address,
        o.status,
        o.created_at,
        p.name AS patient_name,
        p.email AS patient_email,
        s.name AS shop_name,
        s.email AS shop_email
    FROM orders o
    INNER JOIN users p ON o.patient_id = p.id
    INNER JOIN users s ON o.shop_user_id = s.id
    WHERE 1=1
";

$params = [];
$types = "";

if ($search !== "") {
    $sql .= "
        AND (
            CAST(o.id AS CHAR) LIKE ?
            OR p.name LIKE ?
            OR p.email LIKE ?
            OR s.name LIKE ?
            OR s.email LIKE ?
        )
    ";

    $search_value = "%" . $search . "%";

    $params = array_merge($params, [
        $search_value,
        $search_value,
        $search_value,
        $search_value,
        $search_value
    ]);

    $types .= "sssss";
}

if ($status_filter !== "") {
    $sql .= " AND o.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

$sql .= " ORDER BY o.created_at DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$orders_result = $stmt->get_result();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Orders | Health.i Admin</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .admin-container {
            padding: 25px;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            margin-bottom: 5px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        }

        .stat-card h3 {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
        }

        .stat-card p {
            font-size: 25px;
            font-weight: bold;
        }

        .filter-box {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .filter-form {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .filter-form input,
        .filter-form select {
            padding: 11px;
            border: 1px solid #ddd;
            border-radius: 6px;
            flex: 1;
            min-width: 180px;
        }

        .filter-form button {
            padding: 11px 20px;
            border: none;
            border-radius: 6px;
            background: #087f8c;
            color: white;
            cursor: pointer;
        }

        .table-container {
            background: white;
            padding: 20px;
            border-radius: 10px;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 950px;
        }

        th, td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee;
            vertical-align: top;
        }

        th {
            background: #f5f7f8;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .pending {
            background: #fff3cd;
            color: #856404;
        }

        .processing {
            background: #cce5ff;
            color: #004085;
        }

        .completed {
            background: #d4edda;
            color: #155724;
        }

        .cancelled {
            background: #f8d7da;
            color: #721c24;
        }

        .update-form {
            display: flex;
            gap: 6px;
        }

        .update-form select {
            padding: 7px;
            border: 1px solid #ddd;
            border-radius: 5px;
        }

        .update-form button {
            padding: 7px 10px;
            background: #087f8c;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        .alert {
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 6px;
        }

        .success {
            background: #d4edda;
            color: #155724;
        }

        .danger {
            background: #f8d7da;
            color: #721c24;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 15px;
            text-decoration: none;
        }
    </style>
</head>

<body>

<div class="admin-container">

    <a href="dashboard.php" class="back-link">
        ← Back to Dashboard
    </a>

    <div class="page-heading">
        <h1>Manage Orders</h1>
        <p>View and manage all medicine orders.</p>
    </div>

    <?php if ($message): ?>
        <div class="alert success">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert danger">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <!-- Statistics -->

    <div class="stats-grid">

        <div class="stat-card">
            <h3>Total Orders</h3>
            <p><?= (int)$counts["total"] ?></p>
        </div>

        <div class="stat-card">
            <h3>Pending</h3>
            <p><?= (int)$counts["pending"] ?></p>
        </div>

        <div class="stat-card">
            <h3>Processing</h3>
            <p><?= (int)$counts["processing"] ?></p>
        </div>

        <div class="stat-card">
            <h3>Completed</h3>
            <p><?= (int)$counts["completed"] ?></p>
        </div>

        <div class="stat-card">
            <h3>Cancelled</h3>
            <p><?= (int)$counts["cancelled"] ?></p>
        </div>

    </div>

    <!-- Search and Filter -->

    <div class="filter-box">

        <form method="GET" class="filter-form">

            <input
                type="text"
                name="search"
                placeholder="Search order, patient or shop..."
                value="<?= htmlspecialchars($search) ?>"
            >

            <select name="status">

                <option value="">All Statuses</option>

                <option value="pending"
                    <?= $status_filter === "pending" ? "selected" : "" ?>>
                    Pending
                </option>

                <option value="processing"
                    <?= $status_filter === "processing" ? "selected" : "" ?>>
                    Processing
                </option>

                <option value="completed"
                    <?= $status_filter === "completed" ? "selected" : "" ?>>
                    Completed
                </option>

                <option value="cancelled"
                    <?= $status_filter === "cancelled" ? "selected" : "" ?>>
                    Cancelled
                </option>

            </select>

            <button type="submit">Search</button>

            <a href="orders.php">Reset</a>

        </form>

    </div>

    <!-- Orders Table -->

    <div class="table-container">

        <h2>All Orders</h2>

        <br>

        <table>

            <thead>
                <tr>
                    <th>Order ID</th>
                    <th>Patient</th>
                    <th>Medical Shop</th>
                    <th>Amount</th>
                    <th>Delivery Address</th>
                    <th>Status</th>
                    <th>Order Date</th>
                    <th>Update Status</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($orders_result->num_rows > 0): ?>

                <?php while ($order = $orders_result->fetch_assoc()): ?>

                    <tr>

                        <td>
                            #<?= (int)$order["id"] ?>
                        </td>

                        <td>
                            <strong>
                                <?= htmlspecialchars($order["patient_name"]) ?>
                            </strong>
                            <br>
                            <small>
                                <?= htmlspecialchars($order["patient_email"]) ?>
                            </small>
                        </td>

                        <td>
                            <strong>
                                <?= htmlspecialchars($order["shop_name"]) ?>
                            </strong>
                            <br>
                            <small>
                                <?= htmlspecialchars($order["shop_email"]) ?>
                            </small>
                        </td>

                        <td>
                            ₹<?= number_format((float)$order["total_amount"], 2) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($order["delivery_address"]) ?>
                        </td>

                        <td>
                            <span class="status <?= htmlspecialchars($order["status"]) ?>">
                                <?= htmlspecialchars($order["status"]) ?>
                            </span>
                        </td>

                        <td>
                            <?= htmlspecialchars($order["created_at"]) ?>
                        </td>

                        <td>

                            <form method="POST" class="update-form">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="order_id"
                                    value="<?= (int)$order["id"] ?>"
                                >

                                <select name="status">

                                    <option value="pending"
                                        <?= $order["status"] === "pending" ? "selected" : "" ?>>
                                        Pending
                                    </option>

                                    <option value="processing"
                                        <?= $order["status"] === "processing" ? "selected" : "" ?>>
                                        Processing
                                    </option>

                                    <option value="completed"
                                        <?= $order["status"] === "completed" ? "selected" : "" ?>>
                                        Completed
                                    </option>

                                    <option value="cancelled"
                                        <?= $order["status"] === "cancelled" ? "selected" : "" ?>>
                                        Cancelled
                                    </option>

                                </select>

                                <button type="submit" name="update_status">
                                    Save
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="8" style="text-align:center;">
                        No orders found.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>