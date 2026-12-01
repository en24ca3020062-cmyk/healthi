<?php
require_once "../includes/auth.php";
requireRole("medical_shop");
require_once "../config/db.php";

$user_id = (int)$_SESSION["user_id"];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// MEDICINE STATISTICS
$medicineStats = [
    "total" => 0,
    "available" => 0,
    "unavailable" => 0,
    "out_of_stock" => 0
];

$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'available' AND stock > 0), 0) AS available,
        COALESCE(SUM(status = 'unavailable'), 0) AS unavailable,
        COALESCE(SUM(stock = 0), 0) AS out_of_stock
    FROM medicines
    WHERE shop_user_id = ?
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$medicineStats = $stmt->get_result()->fetch_assoc();
$stmt->close();


// ORDER STATISTICS
$orderStats = [
    "total" => 0,
    "pending" => 0,
    "processing" => 0,
    "completed" => 0,
    "cancelled" => 0,
    "revenue" => 0
];

$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'pending'), 0) AS pending,
        COALESCE(SUM(status = 'processing'), 0) AS processing,
        COALESCE(SUM(status = 'completed'), 0) AS completed,
        COALESCE(SUM(status = 'cancelled'), 0) AS cancelled,
        COALESCE(SUM(
            CASE
                WHEN status IN ('processing', 'completed')
                THEN total_amount
                ELSE 0
            END
        ), 0) AS revenue
    FROM orders
    WHERE shop_user_id = ?
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$orderStats = $stmt->get_result()->fetch_assoc();
$stmt->close();


// RECENT ORDERS
$stmt = $conn->prepare("
    SELECT
        o.id,
        o.total_amount,
        o.status,
        o.created_at,
        u.name AS patient_name,
        u.phone AS patient_phone
    FROM orders o
    INNER JOIN users u ON o.patient_id = u.id
    WHERE o.shop_user_id = ?
    ORDER BY o.id DESC
    LIMIT 6
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$recentOrders = $stmt->get_result();


// LOW STOCK MEDICINES
$stmt = $conn->prepare("
    SELECT
        id,
        medicine_name,
        category,
        stock,
        price
    FROM medicines
    WHERE shop_user_id = ?
    AND stock <= 5
    AND status = 'available'
    ORDER BY stock ASC
    LIMIT 6
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$lowStock = $stmt->get_result();


// SHOP INFORMATION
$stmt = $conn->prepare("
    SELECT name, email, phone, status, created_at
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$shop = $stmt->get_result()->fetch_assoc();
$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Medical Shop Dashboard | Health.i</title>

<style>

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
    top: 0;
    left: 0;
    height: 100vh;
}

.sidebar h2 {
    text-align: center;
    color: #43d9b0;
    font-size: 28px;
    margin-bottom: 12px;
}

.sidebar .subtitle {
    text-align: center;
    color: #a9bed3;
    font-size: 12px;
    margin-bottom: 35px;
}

.sidebar ul {
    list-style: none;
}

.sidebar ul li {
    margin-bottom: 10px;
}

.sidebar ul li a {
    display: block;
    padding: 13px 15px;
    color: #dce6f3;
    border-radius: 8px;
    font-size: 14px;
    transition: 0.3s;
}

.sidebar ul li a:hover,
.sidebar ul li a.active {
    background: #24496f;
    color: white;
}

/* MAIN */

.main-content {
    margin-left: 250px;
    width: calc(100% - 250px);
    padding: 35px;
}

/* HEADER */

.top-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    flex-wrap: wrap;
    margin-bottom: 30px;
}

.top-header h1 {
    font-size: 28px;
    color: #142d4e;
    margin-bottom: 7px;
}

.top-header p {
    color: #8290a2;
    font-size: 13px;
}

.shop-profile {
    background: white;
    padding: 13px 18px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    gap: 12px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.04);
}

.profile-icon {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #e0f7f0;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 20px;
}

.shop-profile h4 {
    color: #142d4e;
    font-size: 13px;
    margin-bottom: 4px;
}

.shop-profile p {
    color: #8290a2;
    font-size: 11px;
}

/* WELCOME */

.welcome-card {
    background: linear-gradient(120deg, #142d4e, #1c5270);
    color: white;
    padding: 28px;
    border-radius: 14px;
    margin-bottom: 27px;
}

.welcome-card h2 {
    font-size: 23px;
    margin-bottom: 10px;
}

.welcome-card p {
    font-size: 13px;
    color: #d2e5ef;
    line-height: 1.7;
}

/* STATS */

.section-heading {
    color: #142d4e;
    font-size: 19px;
    margin-bottom: 17px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 17px;
    margin-bottom: 30px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
    border-bottom: 3px solid #20b99a;
}

.stat-card .icon {
    font-size: 25px;
    margin-bottom: 13px;
}

.stat-card h3 {
    color: #8290a2;
    font-size: 12px;
    margin-bottom: 9px;
}

.stat-card h2 {
    color: #142d4e;
    font-size: 27px;
}

.stat-card small {
    display: block;
    margin-top: 7px;
    color: #8290a2;
    font-size: 11px;
}

/* TWO COLUMNS */

.two-column {
    display: grid;
    grid-template-columns: 1.5fr 1fr;
    gap: 20px;
    margin-bottom: 25px;
}

/* CARDS */

.content-card {
    background: white;
    padding: 23px;
    border-radius: 13px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
    margin-bottom: 25px;
}

.content-card h2 {
    color: #142d4e;
    font-size: 18px;
    margin-bottom: 20px;
}

.card-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    margin-bottom: 20px;
}

.card-heading h2 {
    margin-bottom: 0;
}

.view-all {
    color: #15977d;
    font-size: 12px;
    font-weight: bold;
}

/* TABLE */

.table-container {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 520px;
}

th {
    background: #f1f5f9;
    color: #34465c;
    padding: 13px;
    text-align: left;
    font-size: 11px;
}

td {
    padding: 14px 13px;
    border-bottom: 1px solid #edf0f4;
    font-size: 12px;
    color: #64748b;
}

td strong {
    color: #34465c;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: bold;
    text-transform: capitalize;
}

.pending {
    background: #fff2d6;
    color: #a66a00;
}

.processing {
    background: #e1edff;
    color: #2460aa;
}

.completed {
    background: #dff8ed;
    color: #13734e;
}

.cancelled {
    background: #ffe5e5;
    color: #b42323;
}

/* LOW STOCK */

.stock-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 14px 0;
    border-bottom: 1px solid #edf0f4;
}

.stock-item:last-child {
    border-bottom: none;
}

.stock-item h4 {
    color: #34465c;
    font-size: 13px;
    margin-bottom: 5px;
}

.stock-item p {
    color: #8290a2;
    font-size: 11px;
}

.stock-count {
    background: #fff0e0;
    color: #b45b13;
    padding: 8px 11px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: bold;
}

/* QUICK LINKS */

.quick-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
}

.quick-card {
    display: block;
    padding: 20px;
    border: 1px solid #e5ebf2;
    border-radius: 10px;
    transition: 0.3s;
}

.quick-card:hover {
    border-color: #20b99a;
    transform: translateY(-3px);
}

.quick-card .icon {
    font-size: 25px;
    margin-bottom: 12px;
}

.quick-card h3 {
    color: #142d4e;
    font-size: 14px;
    margin-bottom: 7px;
}

.quick-card p {
    color: #8290a2;
    font-size: 11px;
    line-height: 1.5;
}

/* EMPTY */

.empty-state {
    text-align: center;
    padding: 30px 15px;
    background: #f8fafc;
    border-radius: 9px;
    color: #8290a2;
    font-size: 13px;
}

.empty-state h3 {
    color: #34465c;
    margin-bottom: 8px;
}

/* RESPONSIVE */

@media(max-width: 1100px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .two-column {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 768px) {
    .sidebar {
        width: 200px;
    }

    .main-content {
        margin-left: 200px;
        width: calc(100% - 200px);
        padding: 20px;
    }

    .quick-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 550px) {
    .dashboard-container {
        display: block;
    }

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .sidebar h2 {
        margin-bottom: 8px;
    }

    .main-content {
        margin-left: 0;
        width: 100%;
        padding: 18px;
    }

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .quick-grid {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>

<div class="dashboard-container">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <h2>Health.i</h2>

        <p class="subtitle">Medical Shop Panel</p>

        <ul>

            <li>
                <a href="dashboard.php" class="active">
                    📊 Dashboard
                </a>
            </li>

            <li>
                <a href="medicines.php">
                    💊 Manage Medicines
                </a>
            </li>

            <li>
                <a href="orders.php">
                    📦 Manage Orders
                </a>
            </li>

            <li>
                <a href="../logout.php">
                    🚪 Logout
                </a>
            </li>

        </ul>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="main-content">

        <!-- HEADER -->

        <div class="top-header">

            <div>

                <h1>Medical Shop Dashboard</h1>

                <p>Manage your medicines, inventory and customer orders.</p>

            </div>

            <div class="shop-profile">

                <div class="profile-icon">🏪</div>

                <div>

                    <h4><?php echo e($shop["name"] ?? "Medical Shop"); ?></h4>

                    <p><?php echo e($shop["email"] ?? ""); ?></p>

                </div>

            </div>

        </div>


        <!-- WELCOME -->

        <div class="welcome-card">

            <h2>
                Welcome, <?php echo e($shop["name"] ?? "Medical Shop"); ?>!
            </h2>

            <p>
                Welcome to your Health.i medical shop panel.
                Monitor your inventory, manage customer orders and keep
                your medicine catalogue updated.
            </p>

        </div>


        <!-- MEDICINE STATISTICS -->

        <h2 class="section-heading">Medicine Overview</h2>

        <div class="stats-grid">

            <div class="stat-card">

                <div class="icon">💊</div>

                <h3>Total Medicines</h3>

                <h2><?php echo (int)$medicineStats["total"]; ?></h2>

                <small>All listed medicines</small>

            </div>

            <div class="stat-card">

                <div class="icon">✅</div>

                <h3>Available Medicines</h3>

                <h2><?php echo (int)$medicineStats["available"]; ?></h2>

                <small>Available and in stock</small>

            </div>

            <div class="stat-card">

                <div class="icon">⛔</div>

                <h3>Unavailable Medicines</h3>

                <h2><?php echo (int)$medicineStats["unavailable"]; ?></h2>

                <small>Currently unavailable</small>

            </div>

            <div class="stat-card">

                <div class="icon">⚠️</div>

                <h3>Out of Stock</h3>

                <h2><?php echo (int)$medicineStats["out_of_stock"]; ?></h2>

                <small>Stock quantity is zero</small>

            </div>

        </div>


        <!-- ORDER STATISTICS -->

        <h2 class="section-heading">Order Overview</h2>

        <div class="stats-grid">

            <div class="stat-card">

                <div class="icon">📦</div>

                <h3>Total Orders</h3>

                <h2><?php echo (int)$orderStats["total"]; ?></h2>

                <small>All customer orders</small>

            </div>

            <div class="stat-card">

                <div class="icon">🕒</div>

                <h3>Pending Orders</h3>

                <h2><?php echo (int)$orderStats["pending"]; ?></h2>

                <small>Awaiting processing</small>

            </div>

            <div class="stat-card">

                <div class="icon">🚚</div>

                <h3>Processing Orders</h3>

                <h2><?php echo (int)$orderStats["processing"]; ?></h2>

                <small>Currently processing</small>

            </div>

            <div class="stat-card">

                <div class="icon">💰</div>

                <h3>Order Revenue</h3>

                <h2>₹<?php echo number_format((float)$orderStats["revenue"], 2); ?></h2>

                <small>Processing + completed orders</small>

            </div>

        </div>


        <!-- RECENT ORDERS AND LOW STOCK -->

        <div class="two-column">

            <!-- RECENT ORDERS -->

            <div class="content-card">

                <div class="card-heading">

                    <h2>Recent Orders</h2>

                    <a href="orders.php" class="view-all">
                        View All
                    </a>

                </div>

                <?php if ($recentOrders->num_rows > 0) { ?>

                    <div class="table-container">

                        <table>

                            <thead>

                                <tr>

                                    <th>Order ID</th>
                                    <th>Patient</th>
                                    <th>Amount</th>
                                    <th>Status</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php while ($order = $recentOrders->fetch_assoc()) { ?>

                                    <tr>

                                        <td>
                                            <strong>#<?php echo (int)$order["id"]; ?></strong>
                                        </td>

                                        <td>
                                            <?php echo e($order["patient_name"]); ?>
                                        </td>

                                        <td>
                                            ₹<?php echo number_format((float)$order["total_amount"], 2); ?>
                                        </td>

                                        <td>

                                            <span class="status <?php echo e($order["status"]); ?>">
                                                <?php echo e($order["status"]); ?>
                                            </span>

                                        </td>

                                    </tr>

                                <?php } ?>

                            </tbody>

                        </table>

                    </div>

                <?php } else { ?>

                    <div class="empty-state">

                        <h3>No Orders Yet</h3>

                        <p>Customer orders will appear here.</p>

                    </div>

                <?php } ?>

            </div>


            <!-- LOW STOCK -->

            <div class="content-card">

                <div class="card-heading">

                    <h2>Low Stock Alert</h2>

                    <a href="medicines.php" class="view-all">
                        Manage
                    </a>

                </div>

                <?php if ($lowStock->num_rows > 0) { ?>

                    <?php while ($medicine = $lowStock->fetch_assoc()) { ?>

                        <div class="stock-item">

                            <div>

                                <h4><?php echo e($medicine["medicine_name"]); ?></h4>

                                <p>
                                    <?php echo e($medicine["category"]); ?>
                                    · ₹<?php echo number_format((float)$medicine["price"], 2); ?>
                                </p>

                            </div>

                            <span class="stock-count">
                                <?php echo (int)$medicine["stock"]; ?> left
                            </span>

                        </div>

                    <?php } ?>

                <?php } else { ?>

                    <div class="empty-state">

                        <h3>Stock Looks Good!</h3>

                        <p>No low-stock medicines found.</p>

                    </div>

                <?php } ?>

            </div>

        </div>


        <!-- QUICK ACTIONS -->

        <div class="content-card">

            <h2>Quick Actions</h2>

            <div class="quick-grid">

                <a href="medicines.php" class="quick-card">

                    <div class="icon">💊</div>

                    <h3>Manage Medicines</h3>

                    <p>Add, update and manage your medicine inventory.</p>

                </a>


                <a href="orders.php" class="quick-card">

                    <div class="icon">📦</div>

                    <h3>Manage Orders</h3>

                    <p>View customer orders and update order status.</p>

                </a>


                <a href="../logout.php" class="quick-card">

                    <div class="icon">🚪</div>

                    <h3>Logout</h3>

                    <p>Securely log out from your medical shop account.</p>

                </a>

            </div>

        </div>

    </main>

</div>

</body>

</html>

<?php
$stmt->close();
$conn->close();
?>