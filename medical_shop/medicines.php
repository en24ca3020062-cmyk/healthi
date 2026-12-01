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

// ADD MEDICINE
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_medicine"])) {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please try again.";
    } else {

        $medicine_name = trim($_POST["medicine_name"] ?? "");
        $category = trim($_POST["category"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $price = (float)($_POST["price"] ?? 0);
        $stock = (int)($_POST["stock"] ?? 0);
        $status = $_POST["status"] ?? "available";

        if (
            $medicine_name === "" ||
            $category === "" ||
            $price <= 0 ||
            $stock < 0 ||
            !in_array($status, ["available", "unavailable"], true)
        ) {
            $error = "Please enter valid medicine details.";
        } else {

            $stmt = $conn->prepare("
                INSERT INTO medicines
                (shop_user_id, medicine_name, category, description, price, stock, status)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "isssdis",
                $shop_id,
                $medicine_name,
                $category,
                $description,
                $price,
                $stock,
                $status
            );

            if ($stmt->execute()) {
                $message = "Medicine added successfully!";
            } else {
                $error = "Unable to add medicine.";
            }

            $stmt->close();
        }
    }
}

// UPDATE MEDICINE
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_medicine"])) {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please try again.";
    } else {

        $medicine_id = (int)($_POST["medicine_id"] ?? 0);
        $medicine_name = trim($_POST["medicine_name"] ?? "");
        $category = trim($_POST["category"] ?? "");
        $description = trim($_POST["description"] ?? "");
        $price = (float)($_POST["price"] ?? 0);
        $stock = (int)($_POST["stock"] ?? 0);
        $status = $_POST["status"] ?? "available";

        if (
            $medicine_id <= 0 ||
            $medicine_name === "" ||
            $category === "" ||
            $price <= 0 ||
            $stock < 0 ||
            !in_array($status, ["available", "unavailable"], true)
        ) {
            $error = "Please enter valid medicine details.";
        } else {

            $stmt = $conn->prepare("
                UPDATE medicines
                SET medicine_name = ?,
                    category = ?,
                    description = ?,
                    price = ?,
                    stock = ?,
                    status = ?
                WHERE id = ?
                AND shop_user_id = ?
            ");

            $stmt->bind_param(
                "sssdisii",
                $medicine_name,
                $category,
                $description,
                $price,
                $stock,
                $status,
                $medicine_id,
                $shop_id
            );

            if ($stmt->execute() && $stmt->affected_rows >= 0) {
                $message = "Medicine updated successfully!";
            } else {
                $error = "Unable to update medicine.";
            }

            $stmt->close();
        }
    }
}

// DELETE MEDICINE
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_medicine"])) {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please try again.";
    } else {

        $medicine_id = (int)($_POST["medicine_id"] ?? 0);

        $stmt = $conn->prepare("
            DELETE FROM medicines
            WHERE id = ?
            AND shop_user_id = ?
        ");

        $stmt->bind_param("ii", $medicine_id, $shop_id);

        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $message = "Medicine deleted successfully!";
        } else {
            $error = "Medicine could not be deleted. It may be linked to an order.";
        }

        $stmt->close();
    }
}

// SEARCH AND FILTER
$search = trim($_GET["search"] ?? "");
$category_filter = trim($_GET["category"] ?? "");

$sql = "
    SELECT *
    FROM medicines
    WHERE shop_user_id = ?
";

$params = [$shop_id];
$types = "i";

if ($search !== "") {

    $sql .= " AND medicine_name LIKE ?";

    $params[] = "%" . $search . "%";
    $types .= "s";
}

if ($category_filter !== "") {

    $sql .= " AND category = ?";

    $params[] = $category_filter;
    $types .= "s";
}

$sql .= " ORDER BY id DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();

$medicines = $stmt->get_result();

// CATEGORIES
$categories = $conn->prepare("
    SELECT DISTINCT category
    FROM medicines
    WHERE shop_user_id = ?
    ORDER BY category ASC
");

$categories->bind_param("i", $shop_id);
$categories->execute();

$categoryResult = $categories->get_result();

// STATISTICS
$stats = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'available') AS available,
        SUM(status = 'unavailable') AS unavailable,
        SUM(stock = 0) AS out_of_stock
    FROM medicines
    WHERE shop_user_id = ?
");

$stats->bind_param("i", $shop_id);
$stats->execute();

$statistics = $stats->get_result()->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Medicines | Health.i</title>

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

/* MAIN */

.main-content {
    margin-left: 250px;
    width: calc(100% - 250px);
    padding: 35px;
}

.dashboard-header {
    margin-bottom: 30px;
}

.dashboard-header h1 {
    color: #142d4e;
    font-size: 30px;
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
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 13px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.stat-card .icon {
    font-size: 26px;
    margin-bottom: 12px;
}

.stat-card h3 {
    font-size: 13px;
    color: #718096;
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

/* FORM */

.medicine-form {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group.full {
    grid-column: 1 / -1;
}

.form-group label {
    color: #34465c;
    font-size: 14px;
    font-weight: bold;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    padding: 13px;
    border: 1px solid #dce3ec;
    border-radius: 8px;
    outline: none;
    background: white;
    font-size: 14px;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    border-color: #20b99a;
    box-shadow: 0 0 0 3px rgba(32,185,154,0.1);
}

.form-group textarea {
    resize: vertical;
    min-height: 90px;
}

.submit-btn {
    background: #20b99a;
    color: white;
    border: none;
    padding: 13px 25px;
    border-radius: 8px;
    font-weight: bold;
    cursor: pointer;
}

.submit-btn:hover {
    background: #15977d;
}

/* SEARCH */

.search-form {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.search-form input,
.search-form select {
    flex: 1;
    min-width: 180px;
    padding: 13px;
    border: 1px solid #dce3ec;
    border-radius: 8px;
    outline: none;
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

.reset-btn {
    background: #edf2f7;
    color: #40536a;
    padding: 13px 20px;
    border-radius: 8px;
}

/* TABLE */

.table-container {
    width: 100%;
    overflow-x: auto;
}

.medicine-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.medicine-table th {
    background: #f1f5f9;
    color: #34465c;
    padding: 15px;
    text-align: left;
    font-size: 13px;
}

.medicine-table td {
    padding: 15px;
    border-bottom: 1px solid #edf0f4;
    font-size: 13px;
    color: #64748b;
}

.medicine-table tr:hover {
    background: #f8fafc;
}

/* STATUS */

.status {
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: bold;
}

.available {
    background: #dff8ed;
    color: #13734e;
}

.unavailable {
    background: #ffe5e5;
    color: #b42323;
}

/* ACTION BUTTONS */

.action-buttons {
    display: flex;
    gap: 8px;
}

.edit-btn,
.delete-btn {
    border: none;
    padding: 8px 12px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
}

.edit-btn {
    background: #e0eaff;
    color: #2856a3;
}

.delete-btn {
    background: #ffe5e5;
    color: #b42323;
}

/* EMPTY */

.empty-state {
    text-align: center;
    padding: 45px 20px;
    color: #718096;
    background: #f8fafc;
    border-radius: 10px;
}

.empty-state h3 {
    color: #34465c;
    margin-bottom: 10px;
}

/* EDIT MODAL */

.modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.55);
    justify-content: center;
    align-items: center;
    padding: 20px;
    z-index: 1000;
}

.modal-content {
    background: white;
    width: 100%;
    max-width: 600px;
    max-height: 90vh;
    overflow-y: auto;
    padding: 28px;
    border-radius: 13px;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    margin-bottom: 22px;
}

.close-btn {
    border: none;
    background: none;
    font-size: 25px;
    cursor: pointer;
    color: #718096;
}

/* RESPONSIVE */

@media (max-width: 1100px) {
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

    .medicine-form {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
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
            <li><a href="medicines.php" class="active">Manage Medicines</a></li>
            <li><a href="orders.php">Manage Orders</a></li>
            <li><a href="../logout.php">Logout</a></li>
        </ul>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main-content">

        <div class="dashboard-header">

            <h1>Manage Medicines</h1>

            <p>Add, update and manage your medicine inventory.</p>

        </div>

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
                <div class="icon">💊</div>
                <h3>Total Medicines</h3>
                <h2><?php echo (int)$statistics["total"]; ?></h2>
            </div>

            <div class="stat-card">
                <div class="icon">✅</div>
                <h3>Available</h3>
                <h2><?php echo (int)$statistics["available"]; ?></h2>
            </div>

            <div class="stat-card">
                <div class="icon">❌</div>
                <h3>Unavailable</h3>
                <h2><?php echo (int)$statistics["unavailable"]; ?></h2>
            </div>

            <div class="stat-card">
                <div class="icon">📦</div>
                <h3>Out of Stock</h3>
                <h2><?php echo (int)$statistics["out_of_stock"]; ?></h2>
            </div>

        </div>

        <!-- ADD MEDICINE -->

        <div class="content-card">

            <h2>Add New Medicine</h2>

            <form method="POST" class="medicine-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                >

                <div class="form-group">

                    <label>Medicine Name</label>

                    <input
                        type="text"
                        name="medicine_name"
                        placeholder="Enter medicine name"
                        maxlength="150"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Category</label>

                    <input
                        type="text"
                        name="category"
                        placeholder="Enter category"
                        maxlength="100"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Price (₹)</label>

                    <input
                        type="number"
                        name="price"
                        min="0.01"
                        step="0.01"
                        placeholder="Enter price"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Stock Quantity</label>

                    <input
                        type="number"
                        name="stock"
                        min="0"
                        placeholder="Enter stock"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Status</label>

                    <select name="status">

                        <option value="available">Available</option>
                        <option value="unavailable">Unavailable</option>

                    </select>

                </div>

                <div class="form-group full">

                    <label>Description</label>

                    <textarea
                        name="description"
                        placeholder="Enter medicine description"
                    ></textarea>

                </div>

                <div class="form-group full">

                    <button
                        type="submit"
                        name="add_medicine"
                        class="submit-btn"
                    >
                        + Add Medicine
                    </button>

                </div>

            </form>

        </div>

        <!-- MEDICINE LIST -->

        <div class="content-card">

            <h2>Your Medicine Inventory</h2>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search medicine..."
                    value="<?php echo htmlspecialchars($search); ?>"
                >

                <select name="category">

                    <option value="">All Categories</option>

                    <?php while ($cat = $categoryResult->fetch_assoc()) { ?>

                        <option
                            value="<?php echo htmlspecialchars($cat["category"]); ?>"
                            <?php echo ($category_filter === $cat["category"]) ? "selected" : ""; ?>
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

            <div class="table-container">

                <table class="medicine-table">

                    <thead>

                        <tr>
                            <th>ID</th>
                            <th>Medicine</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Stock</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if ($medicines->num_rows > 0) { ?>

                        <?php while ($medicine = $medicines->fetch_assoc()) { ?>

                            <tr>

                                <td>#<?php echo (int)$medicine["id"]; ?></td>

                                <td>
                                    <?php echo htmlspecialchars($medicine["medicine_name"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($medicine["category"]); ?>
                                </td>

                                <td>
                                    ₹<?php echo number_format((float)$medicine["price"], 2); ?>
                                </td>

                                <td>
                                    <?php echo (int)$medicine["stock"]; ?>
                                </td>

                                <td>

                                    <span class="status <?php echo htmlspecialchars($medicine["status"]); ?>">
                                        <?php echo htmlspecialchars($medicine["status"]); ?>
                                    </span>

                                </td>

                                <td>

                                    <div class="action-buttons">

                                        <button
                                            type="button"
                                            class="edit-btn"
                                            onclick='openEditModal(<?php echo htmlspecialchars(json_encode($medicine), ENT_QUOTES, "UTF-8"); ?>)'
                                        >
                                            Edit
                                        </button>

                                        <form method="POST"
                                            onsubmit="return confirm('Delete this medicine?');">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="medicine_id"
                                                value="<?php echo (int)$medicine["id"]; ?>"
                                            >

                                            <button
                                                type="submit"
                                                name="delete_medicine"
                                                class="delete-btn"
                                            >
                                                Delete
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php } ?>

                    <?php } else { ?>

                        <tr>
                            <td colspan="7">

                                <div class="empty-state">
                                    <h3>No Medicines Found</h3>
                                    <p>Add a medicine or change your search.</p>
                                </div>

                            </td>
                        </tr>

                    <?php } ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>

</div>

<!-- EDIT MEDICINE MODAL -->

<div class="modal" id="editModal">

    <div class="modal-content">

        <div class="modal-header">

            <h2>Edit Medicine</h2>

            <button
                type="button"
                class="close-btn"
                onclick="closeEditModal()"
            >
                &times;
            </button>

        </div>

        <form method="POST" class="medicine-form">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
            >

            <input type="hidden" name="medicine_id" id="edit_id">

            <div class="form-group">

                <label>Medicine Name</label>

                <input
                    type="text"
                    name="medicine_name"
                    id="edit_name"
                    maxlength="150"
                    required
                >

            </div>

            <div class="form-group">

                <label>Category</label>

                <input
                    type="text"
                    name="category"
                    id="edit_category"
                    maxlength="100"
                    required
                >

            </div>

            <div class="form-group">

                <label>Price (₹)</label>

                <input
                    type="number"
                    name="price"
                    id="edit_price"
                    min="0.01"
                    step="0.01"
                    required
                >

            </div>

            <div class="form-group">

                <label>Stock</label>

                <input
                    type="number"
                    name="stock"
                    id="edit_stock"
                    min="0"
                    required
                >

            </div>

            <div class="form-group">

                <label>Status</label>

                <select name="status" id="edit_status">

                    <option value="available">Available</option>
                    <option value="unavailable">Unavailable</option>

                </select>

            </div>

            <div class="form-group full">

                <label>Description</label>

                <textarea
                    name="description"
                    id="edit_description"
                ></textarea>

            </div>

            <div class="form-group full">

                <button
                    type="submit"
                    name="update_medicine"
                    class="submit-btn"
                >
                    Update Medicine
                </button>

            </div>

        </form>

    </div>

</div>

<script>

function openEditModal(medicine) {

    document.getElementById("edit_id").value = medicine.id;

    document.getElementById("edit_name").value = medicine.medicine_name;

    document.getElementById("edit_category").value = medicine.category;

    document.getElementById("edit_price").value = medicine.price;

    document.getElementById("edit_stock").value = medicine.stock;

    document.getElementById("edit_status").value = medicine.status;

    document.getElementById("edit_description").value =
        medicine.description || "";

    document.getElementById("editModal").style.display = "flex";
}

function closeEditModal() {

    document.getElementById("editModal").style.display = "none";
}

window.onclick = function(event) {

    const modal = document.getElementById("editModal");

    if (event.target === modal) {
        closeEditModal();
    }
};

</script>

</body>
</html>

<?php
$stmt->close();
$categories->close();
$stats->close();
$conn->close();
?>