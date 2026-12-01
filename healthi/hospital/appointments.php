<?php
require_once "../includes/auth.php";
requireRole("hospital");
require_once "../config/db.php";

$user_id = (int)$_SESSION["user_id"];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Fetch hospital
$stmt = $conn->prepare("
    SELECT id, hospital_name
    FROM hospitals
    WHERE user_id = ?
    LIMIT 1
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$hospital = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$hospital) {
    die("Hospital profile not found.");
}

$hospital_id = (int)$hospital["id"];


// Search and filters
$search = trim($_GET["search"] ?? "");
$statusFilter = $_GET["status"] ?? "";
$dateFilter = $_GET["date"] ?? "";

$allowedStatuses = [
    "pending",
    "accepted",
    "rejected",
    "completed",
    "cancelled"
];

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = "";
}

if ($dateFilter !== "" &&
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFilter)) {
    $dateFilter = "";
}


// Build query
$sql = "
    SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        a.reason,
        a.status,
        a.created_at,
        patient.name AS patient_name,
        patient.phone AS patient_phone,
        doctor.name AS doctor_name,
        d.specialization
    FROM appointments a
    INNER JOIN doctors d ON a.doctor_id = d.id
    INNER JOIN users patient ON a.patient_id = patient.id
    INNER JOIN users doctor ON d.user_id = doctor.id
    WHERE d.hospital_id = ?
";

$types = "i";
$params = [$hospital_id];

if ($search !== "") {
    $sql .= "
        AND (
            patient.name LIKE ?
            OR patient.phone LIKE ?
            OR doctor.name LIKE ?
            OR d.specialization LIKE ?
            OR CAST(a.id AS CHAR) LIKE ?
        )
    ";

    $searchTerm = "%" . $search . "%";

    $types .= "sssss";

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}

if ($statusFilter !== "") {
    $sql .= " AND a.status = ?";
    $types .= "s";
    $params[] = $statusFilter;
}

if ($dateFilter !== "") {
    $sql .= " AND a.appointment_date = ?";
    $types .= "s";
    $params[] = $dateFilter;
}

$sql .= " ORDER BY a.appointment_date DESC, a.appointment_time DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();

$appointments = $stmt->get_result();


// Appointment statistics
$stmtStats = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(a.status = 'pending'), 0) AS pending,
        COALESCE(SUM(a.status = 'accepted'), 0) AS accepted,
        COALESCE(SUM(a.status = 'completed'), 0) AS completed,
        COALESCE(SUM(a.status = 'cancelled'), 0) AS cancelled
    FROM appointments a
    INNER JOIN doctors d ON a.doctor_id = d.id
    WHERE d.hospital_id = ?
");

$stmtStats->bind_param("i", $hospital_id);
$stmtStats->execute();

$stats = $stmtStats->get_result()->fetch_assoc();
$stmtStats->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Hospital Appointments | Health.i</title>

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

.container {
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
    color: #43d9b0;
    font-size: 28px;
    margin-bottom: 10px;
}

.subtitle {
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
    color: #dce6f3;
    padding: 13px 15px;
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

.main {
    margin-left: 250px;
    width: calc(100% - 250px);
    padding: 35px;
}

/* HEADER */

.header {
    margin-bottom: 28px;
}

.header h1 {
    color: #142d4e;
    font-size: 27px;
    margin-bottom: 8px;
}

.header p {
    color: #8290a2;
    font-size: 13px;
}

/* SUMMARY */

.stats {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 15px;
    margin-bottom: 28px;
}

.stat-card {
    background: white;
    padding: 20px;
    border-radius: 11px;
    border-bottom: 3px solid #20b99a;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.stat-card .icon {
    font-size: 24px;
    margin-bottom: 12px;
}

.stat-card h3 {
    color: #8290a2;
    font-size: 12px;
    margin-bottom: 9px;
}

.stat-card h2 {
    color: #142d4e;
    font-size: 25px;
}

/* CONTENT CARD */

.card {
    background: white;
    padding: 24px;
    border-radius: 13px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.card h2 {
    color: #142d4e;
    font-size: 19px;
    margin-bottom: 20px;
}

/* FILTER */

.filter-form {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr auto auto;
    gap: 12px;
    margin-bottom: 24px;
}

.filter-form input,
.filter-form select {
    width: 100%;
    padding: 12px;
    border: 1px solid #dce4ed;
    border-radius: 7px;
    outline: none;
    font-size: 12px;
    background: white;
}

.filter-form input:focus,
.filter-form select:focus {
    border-color: #20b99a;
}

.btn {
    padding: 12px 17px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
}

.btn-search {
    background: #15977d;
    color: white;
}

.btn-reset {
    background: #e9eef5;
    color: #34465c;
}

/* TABLE */

.table-container {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 950px;
}

th {
    background: #f1f5f9;
    color: #34465c;
    padding: 14px 12px;
    text-align: left;
    font-size: 11px;
}

td {
    padding: 15px 12px;
    border-bottom: 1px solid #edf0f4;
    color: #64748b;
    font-size: 12px;
    vertical-align: middle;
}

td strong {
    color: #34465c;
}

.patient-info small,
.doctor-info small {
    display: block;
    margin-top: 5px;
    color: #8290a2;
    font-size: 10px;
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

.accepted {
    background: #e1edff;
    color: #2460aa;
}

.completed {
    background: #dff8ed;
    color: #13734e;
}

.rejected,
.cancelled {
    background: #ffe5e5;
    color: #b42323;
}

/* EMPTY */

.empty {
    text-align: center;
    padding: 45px 15px;
    background: #f8fafc;
    border-radius: 9px;
}

.empty h3 {
    color: #34465c;
    margin-bottom: 9px;
}

.empty p {
    color: #8290a2;
    font-size: 13px;
}

/* NOTICE */

.notice {
    background: #eaf4ff;
    border-left: 4px solid #3983ca;
    padding: 14px 16px;
    margin-bottom: 22px;
    border-radius: 6px;
    color: #315a7e;
    font-size: 12px;
    line-height: 1.6;
}

/* RESPONSIVE */

@media(max-width: 1200px) {
    .stats {
        grid-template-columns: repeat(3, 1fr);
    }

    .filter-form {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 768px) {
    .sidebar {
        width: 200px;
    }

    .main {
        margin-left: 200px;
        width: calc(100% - 200px);
        padding: 20px;
    }

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 550px) {
    .container {
        display: block;
    }

    .sidebar {
        position: relative;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
        width: 100%;
        padding: 18px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .filter-form {
        grid-template-columns: 1fr;
    }
}

</style>

</head>

<body>

<div class="container">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <h2>Health.i</h2>

        <p class="subtitle">Hospital Panel</p>

        <ul>

            <li>
                <a href="dashboard.php">
                    📊 Dashboard
                </a>
            </li>

            <li>
                <a href="doctors.php">
                    👨‍⚕️ Manage Doctors
                </a>
            </li>

            <li>
                <a href="appointments.php" class="active">
                    📋 Appointments
                </a>
            </li>

            <li>
                <a href="schedule.php">
                    📅 Doctor Schedules
                </a>
            </li>

            <li>
                <a href="services.php">
                    🏥 Hospital Services
                </a>
            </li>

            <li>
                <a href="../logout.php">
                    🚪 Logout
                </a>
            </li>

        </ul>

    </aside>


    <!-- MAIN -->

    <main class="main">

        <div class="header">

            <h1>Hospital Appointments</h1>

            <p>
                <?php echo e($hospital["hospital_name"]); ?> -
                Monitor appointments of all your registered doctors.
            </p>

        </div>


        <!-- STATISTICS -->

        <div class="stats">

            <div class="stat-card">

                <div class="icon">📋</div>

                <h3>Total Appointments</h3>

                <h2><?php echo (int)$stats["total"]; ?></h2>

            </div>

            <div class="stat-card">

                <div class="icon">⏳</div>

                <h3>Pending</h3>

                <h2><?php echo (int)$stats["pending"]; ?></h2>

            </div>

            <div class="stat-card">

                <div class="icon">📅</div>

                <h3>Accepted</h3>

                <h2><?php echo (int)$stats["accepted"]; ?></h2>

            </div>

            <div class="stat-card">

                <div class="icon">✅</div>

                <h3>Completed</h3>

                <h2><?php echo (int)$stats["completed"]; ?></h2>

            </div>

            <div class="stat-card">

                <div class="icon">❌</div>

                <h3>Cancelled</h3>

                <h2><?php echo (int)$stats["cancelled"]; ?></h2>

            </div>

        </div>


        <!-- APPOINTMENTS TABLE -->

        <div class="card">

            <h2>All Hospital Appointments</h2>

            <div class="notice">

                ℹ️ This page is for hospital monitoring.
                Doctors manage appointment acceptance, rejection and completion
                from their own dashboard.

            </div>


            <!-- FILTER FORM -->

            <form method="GET" class="filter-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search patient, doctor, phone or ID..."
                    value="<?php echo e($search); ?>"
                >

                <select name="status">

                    <option value="">All Statuses</option>

                    <?php foreach ($allowedStatuses as $status) { ?>

                        <option
                            value="<?php echo e($status); ?>"
                            <?php echo $statusFilter === $status ? "selected" : ""; ?>
                        >
                            <?php echo ucfirst($status); ?>
                        </option>

                    <?php } ?>

                </select>

                <input
                    type="date"
                    name="date"
                    value="<?php echo e($dateFilter); ?>"
                >

                <button type="submit" class="btn btn-search">
                    Search
                </button>

                <a href="appointments.php" class="btn btn-reset">
                    Reset
                </a>

            </form>


            <!-- TABLE -->

            <?php if ($appointments->num_rows > 0) { ?>

                <div class="table-container">

                    <table>

                        <thead>

                            <tr>

                                <th>Appointment ID</th>
                                <th>Patient Details</th>
                                <th>Doctor</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Reason</th>
                                <th>Status</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php while ($appointment = $appointments->fetch_assoc()) { ?>

                                <tr>

                                    <td>
                                        <strong>
                                            #<?php echo (int)$appointment["id"]; ?>
                                        </strong>
                                    </td>

                                    <td>

                                        <div class="patient-info">

                                            <strong>
                                                <?php echo e($appointment["patient_name"]); ?>
                                            </strong>

                                            <small>
                                                <?php echo e($appointment["patient_phone"]); ?>
                                            </small>

                                        </div>

                                    </td>

                                    <td>

                                        <div class="doctor-info">

                                            <strong>
                                                <?php echo e($appointment["doctor_name"]); ?>
                                            </strong>

                                            <small>
                                                <?php echo e($appointment["specialization"]); ?>
                                            </small>

                                        </div>

                                    </td>

                                    <td>
                                        <?php echo e($appointment["appointment_date"]); ?>
                                    </td>

                                    <td>
                                        <?php echo e($appointment["appointment_time"]); ?>
                                    </td>

                                    <td>
                                        <?php echo e($appointment["reason"] ?: "Not specified"); ?>
                                    </td>

                                    <td>

                                        <span class="status <?php echo e($appointment["status"]); ?>">

                                            <?php echo e($appointment["status"]); ?>

                                        </span>

                                    </td>

                                </tr>

                            <?php } ?>

                        </tbody>

                    </table>

                </div>

            <?php } else { ?>

                <div class="empty">

                    <h3>No Appointments Found</h3>

                    <p>
                        No appointments match your current search or filter.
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
$conn->close();
?>