<?php
require_once "../includes/auth.php";
requireRole("patient");
require_once "../config/db.php";

$search = trim($_GET["search"] ?? "");
$category = trim($_GET["category"] ?? "");

// Fetch medicines
$sql = "
    SELECT
        m.id,
        m.medicine_name,
        m.category,
        m.description,
        m.price,
        m.stock,
        u.name AS shop_name
    FROM medicines m
    INNER JOIN users u ON m.shop_user_id = u.id
    WHERE m.status = 'available'
    AND m.stock > 0
    AND u.status = 'active'
";

$params = [];
$types = "";

if ($search !== "") {
    $sql .= " AND (
        m.medicine_name LIKE ?
        OR m.category LIKE ?
        OR u.name LIKE ?
    )";

    $keyword = "%" . $search . "%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;

    $types .= "sss";
}

if ($category !== "") {
    $sql .= " AND m.category = ?";

    $params[] = $category;
    $types .= "s";
}

$sql .= " ORDER BY m.medicine_name ASC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$medicines = $stmt->get_result();

// Fetch categories
$categoryResult = $conn->query("
    SELECT DISTINCT category
    FROM medicines
    WHERE status = 'available'
    AND stock > 0
    AND category IS NOT NULL
    AND category != ''
    ORDER BY category ASC
");

// Statistics
$totalResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM medicines m
    INNER JOIN users u ON m.shop_user_id = u.id
    WHERE m.status = 'available'
    AND m.stock > 0
    AND u.status = 'active'
");

$totalMedicines = $totalResult->fetch_assoc()["total"];

$shopResult = $conn->query("
    SELECT COUNT(DISTINCT m.shop_user_id) AS total
    FROM medicines m
    INNER JOIN users u ON m.shop_user_id = u.id
    WHERE m.status = 'available'
    AND m.stock > 0
    AND u.status = 'active'
");

$totalShops = $shopResult->fetch_assoc()["total"];
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Medicines | Health.i</title>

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

/* STATISTICS */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 23px;
    border-radius: 13px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.stat-card .icon {
    font-size: 27px;
    margin-bottom: 12px;
}

.stat-card h3 {
    color: #718096;
    font-size: 14px;
    margin-bottom: 10px;
}

.stat-card h2 {
    color: #142d4e;
    font-size: 28px;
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
    color: #142d4e;
    font-size: 21px;
    margin-bottom: 22px;
}

/* SEARCH FORM */

.search-form {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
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
    padding: 13px 25px;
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
    font-size: 14px;
}

/* MEDICINE GRID */

.medicine-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 22px;
}

/* MEDICINE CARD */

.medicine-card {
    background: white;
    border: 1px solid #e5ebf2;
    border-radius: 13px;
    padding: 23px;
    transition: 0.3s;
}

.medicine-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(20,45,78,0.08);
    border-color: #20b99a;
}

.medicine-icon {
    width: 58px;
    height: 58px;
    border-radius: 12px;
    background: #e5f8f3;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 28px;
    margin-bottom: 17px;
}

.medicine-card h3 {
    color: #142d4e;
    font-size: 19px;
    margin-bottom: 12px;
}

.category-badge {
    display: inline-block;
    background: #edf2ff;
    color: #4163a8;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 12px;
    margin-bottom: 15px;
}

.medicine-card p {
    font-size: 14px;
    color: #718096;
    line-height: 1.6;
    margin-bottom: 11px;
}

.medicine-card strong {
    color: #34465c;
}

.medicine-price {
    color: #15977d !important;
    font-size: 21px !important;
    font-weight: bold;
    margin-top: 15px;
}

.stock-info {
    display: inline-block;
    background: #e5f8f3;
    color: #15977d;
    padding: 7px 11px;
    border-radius: 6px;
    font-size: 12px;
    font-weight: bold;
    margin-top: 5px;
}

/* SHOP INFO */

.shop-info {
    border-top: 1px solid #edf0f4;
    padding-top: 15px;
    margin-top: 15px;
    color: #718096;
    font-size: 13px;
}

/* EMPTY STATE */

.empty-state {
    grid-column: 1 / -1;
    text-align: center;
    padding: 50px 20px;
    background: #f8fafc;
    border-radius: 10px;
    color: #718096;
}

.empty-state h3 {
    color: #34465c;
    margin-bottom: 10px;
}

/* RESPONSIVE */

@media (max-width: 1100px) {
    .medicine-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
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

    .medicine-grid {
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
}

</style>

</head>

<body>

<div class="dashboard-container">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <h2>Health.i</h2>

        <ul>
            <li><a href="dashboard.php">Dashboard</a></li>
            <li><a href="doctors.php">Find Doctors</a></li>
            <li><a href="appointments.php">My Appointments</a></li>
            <li><a href="prescriptions.php">Prescriptions</a></li>
            <li><a href="medicines.php" class="active">Medicines</a></li>
            <li><a href="complaints.php">Complaints</a></li>
            <li><a href="profile.php">My Profile</a></li>
            <li><a href="../logout.php">Logout</a></li>
        </ul>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main-content">

        <div class="dashboard-header">

            <h1>Medicines</h1>

            <p>Browse medicines listed by registered medical shops.</p>

        </div>

        <!-- STATISTICS -->

        <div class="stats-grid">

            <div class="stat-card">

                <div class="icon">💊</div>

                <h3>Available Medicines</h3>

                <h2><?php echo (int)$totalMedicines; ?></h2>

            </div>

            <div class="stat-card">

                <div class="icon">🏪</div>

                <h3>Registered Shops with Stock</h3>

                <h2><?php echo (int)$totalShops; ?></h2>

            </div>

        </div>

        <!-- SEARCH -->

        <div class="content-card">

            <h2>Search Medicines</h2>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search medicine or medical shop..."
                    value="<?php echo htmlspecialchars($search); ?>"
                >

                <select name="category">

                    <option value="">All Categories</option>

                    <?php while ($cat = $categoryResult->fetch_assoc()) { ?>

                        <option
                            value="<?php echo htmlspecialchars($cat["category"]); ?>"
                            <?php echo ($category === $cat["category"]) ? "selected" : ""; ?>
                        >
                            <?php echo htmlspecialchars($cat["category"]); ?>
                        </option>

                    <?php } ?>

                </select>

                <button type="submit" class="search-btn">
                    Search
                </button>

                <a href="medicines.php" class="reset-btn">
                    Reset
                </a>

            </form>

        </div>

        <!-- MEDICINE LIST -->

        <div class="content-card">

            <h2>Available Medicines</h2>

            <div class="medicine-grid">

                <?php if ($medicines->num_rows > 0) { ?>

                    <?php while ($medicine = $medicines->fetch_assoc()) { ?>

                        <div class="medicine-card">

                            <div class="medicine-icon">
                                💊
                            </div>

                            <h3>
                                <?php echo htmlspecialchars($medicine["medicine_name"]); ?>
                            </h3>

                            <span class="category-badge">
                                <?php echo htmlspecialchars($medicine["category"] ?? "General"); ?>
                            </span>

                            <p>
                                <strong>Description:</strong><br>

                                <?php
                                echo htmlspecialchars(
                                    $medicine["description"] ?: "No description available."
                                );
                                ?>
                            </p>

                            <p class="medicine-price">
                                ₹<?php echo number_format((float)$medicine["price"], 2); ?>
                            </p>

                            <span class="stock-info">
                                <?php echo (int)$medicine["stock"]; ?> units available
                            </span>

                            <div class="shop-info">

                                <strong>Medical Shop:</strong>

                                <?php echo htmlspecialchars($medicine["shop_name"]); ?>

                            </div>

                        </div>

                    <?php } ?>

                <?php } else { ?>

                    <div class="empty-state">

                        <h3>No Medicines Found</h3>

                        <p>
                            Try another medicine name or category.
                        </p>

                    </div>

                <?php } ?>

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