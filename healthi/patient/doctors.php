<?php
require_once "../includes/auth.php";
requireRole("patient");
require_once "../config/db.php";

$search = trim($_GET["search"] ?? "");
$specialization = trim($_GET["specialization"] ?? "");

$sql = "SELECT
            d.id,
            d.specialization,
            d.qualification,
            d.experience,
            d.consultation_fee,
            u.name AS doctor_name,
            h.hospital_name,
            h.city
        FROM doctors d
        INNER JOIN users u ON d.user_id = u.id
        LEFT JOIN hospitals h ON d.hospital_id = h.id
        WHERE d.status = 'approved'
        AND u.status = 'active'";

$params = [];
$types = "";

if ($search !== "") {
    $sql .= " AND (
        u.name LIKE ?
        OR d.specialization LIKE ?
        OR d.qualification LIKE ?
        OR h.hospital_name LIKE ?
    )";

    $keyword = "%$search%";

    $params = [$keyword, $keyword, $keyword, $keyword];
    $types .= "ssss";
}

if ($specialization !== "") {
    $sql .= " AND d.specialization = ?";
    $params[] = $specialization;
    $types .= "s";
}

$sql .= " ORDER BY u.name ASC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$specializations = $conn->query("
    SELECT DISTINCT specialization
    FROM doctors
    WHERE status = 'approved'
    AND specialization IS NOT NULL
    AND specialization != ''
    ORDER BY specialization ASC
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Find Doctors | Health.i</title>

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
    left: 0;
    top: 0;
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
    display: flex;
    justify-content: space-between;
    align-items: center;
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
    margin-bottom: 22px;
    color: #142d4e;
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
    background: #fff;
}

.search-form input:focus,
.search-form select:focus {
    border-color: #20b99a;
    box-shadow: 0 0 0 3px rgba(32,185,154,0.1);
}

.search-btn {
    padding: 13px 25px;
    background: #20b99a;
    color: white;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
    transition: 0.3s;
}

.search-btn:hover {
    background: #15977d;
}

.reset-btn {
    padding: 13px 20px;
    background: #edf2f7;
    color: #40536a;
    border-radius: 8px;
    font-size: 14px;
}

/* DOCTOR GRID */

.doctor-list {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 22px;
}

/* DOCTOR CARD */

.doctor-card {
    background: #ffffff;
    border: 1px solid #e5ebf2;
    border-radius: 13px;
    padding: 23px;
    transition: 0.3s;
    position: relative;
    overflow: hidden;
}

.doctor-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(20,45,78,0.09);
    border-color: #20b99a;
}

.doctor-icon {
    width: 58px;
    height: 58px;
    border-radius: 50%;
    background: #e5f8f3;
    color: #15977d;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 25px;
    margin-bottom: 17px;
}

.doctor-card h3 {
    font-size: 19px;
    color: #142d4e;
    margin-bottom: 15px;
}

.doctor-card p {
    font-size: 14px;
    color: #718096;
    margin-bottom: 12px;
    line-height: 1.5;
}

.doctor-card p strong {
    color: #34465c;
}

.doctor-fee {
    color: #15977d !important;
    font-size: 16px !important;
    font-weight: bold;
    margin-top: 15px;
}

/* BOOK BUTTON */

.btn {
    display: block;
    text-align: center;
    background: #20b99a;
    color: white;
    padding: 12px;
    border-radius: 8px;
    margin-top: 20px;
    font-size: 14px;
    font-weight: bold;
    transition: 0.3s;
}

.btn:hover {
    background: #15977d;
}

/* EMPTY STATE */

.empty-state {
    text-align: center;
    padding: 50px 20px;
    color: #718096;
    background: #f8fafc;
    border-radius: 10px;
    grid-column: 1 / -1;
}

.empty-state h3 {
    color: #34465c;
    margin-bottom: 10px;
}

/* RESPONSIVE */

@media (max-width: 1100px) {
    .doctor-list {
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

    .doctor-list {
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

    <aside class="sidebar">

        <h2>Health.i</h2>

        <ul>
            <li><a href="dashboard.php">Dashboard</a></li>
            <li><a href="doctors.php" class="active">Find Doctors</a></li>
            <li><a href="appointments.php">My Appointments</a></li>
            <li><a href="prescriptions.php">Prescriptions</a></li>
            <li><a href="medicines.php">Medicines</a></li>
            <li><a href="complaints.php">Complaints</a></li>
            <li><a href="profile.php">My Profile</a></li>
            <li><a href="../logout.php">Logout</a></li>
        </ul>

    </aside>

    <main class="main-content">

        <div class="dashboard-header">
            <div>
                <h1>Find Doctors</h1>
                <p>Search and explore available doctors.</p>
            </div>
        </div>

        <div class="content-card">

            <h2>Search Doctors</h2>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search doctor, hospital or qualification"
                    value="<?php echo htmlspecialchars($search); ?>"
                >

                <select name="specialization">

                    <option value="">All Specializations</option>

                    <?php while ($spec = $specializations->fetch_assoc()) { ?>

                        <option
                            value="<?php echo htmlspecialchars($spec["specialization"]); ?>"
                            <?php echo ($specialization === $spec["specialization"]) ? "selected" : ""; ?>
                        >
                            <?php echo htmlspecialchars($spec["specialization"]); ?>
                        </option>

                    <?php } ?>

                </select>

                <button type="submit" class="search-btn">Search</button>

                <a href="doctors.php" class="reset-btn">Reset</a>

            </form>

        </div>

        <div class="content-card">

            <h2>Available Doctors</h2>

            <div class="doctor-list">

                <?php if ($result->num_rows > 0) { ?>

                    <?php while ($doctor = $result->fetch_assoc()) { ?>

                        <div class="doctor-card">

                            <div class="doctor-icon">⚕</div>

                            <h3>
                                Dr. <?php echo htmlspecialchars($doctor["doctor_name"]); ?>
                            </h3>

                            <p>
                                <strong>Specialization:</strong>
                                <?php echo htmlspecialchars($doctor["specialization"]); ?>
                            </p>

                            <p>
                                <strong>Qualification:</strong>
                                <?php echo htmlspecialchars($doctor["qualification"] ?? "Not specified"); ?>
                            </p>

                            <p>
                                <strong>Experience:</strong>
                                <?php echo htmlspecialchars($doctor["experience"] ?? "0"); ?> years
                            </p>

                            <p>
                                <strong>Hospital:</strong>
                                <?php echo htmlspecialchars($doctor["hospital_name"] ?? "Independent"); ?>
                            </p>

                            <p>
                                <strong>City:</strong>
                                <?php echo htmlspecialchars($doctor["city"] ?? "Not specified"); ?>
                            </p>

                            <p class="doctor-fee">
                                Consultation Fee:
                                ₹<?php echo number_format((float)$doctor["consultation_fee"], 2); ?>
                            </p>

                            <a
                                href="appointments.php?doctor_id=<?php echo (int)$doctor["id"]; ?>"
                                class="btn"
                            >
                                Book Appointment
                            </a>

                        </div>

                    <?php } ?>

                <?php } else { ?>

                    <div class="empty-state">
                        <h3>No Doctors Found</h3>
                        <p>Try changing your search or specialization filter.</p>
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