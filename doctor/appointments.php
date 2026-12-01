<?php
require_once "../includes/auth.php";
requireRole("doctor");
require_once "../config/db.php";

$user_id = $_SESSION["user_id"];

$message = "";
$error = "";

// CSRF TOKEN
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// FETCH DOCTOR PROFILE
$doctorStmt = $conn->prepare("
    SELECT id, status
    FROM doctors
    WHERE user_id = ?
    LIMIT 1
");

$doctorStmt->bind_param("i", $user_id);
$doctorStmt->execute();

$doctor = $doctorStmt->get_result()->fetch_assoc();

$doctor_id = $doctor ? (int)$doctor["id"] : 0;


// UPDATE APPOINTMENT STATUS
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_appointment"])) {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {

        $error = "Invalid request. Please refresh the page.";

    } elseif (!$doctor || $doctor["status"] !== "approved") {

        $error = "Your doctor profile must be approved to manage appointments.";

    } else {

        $appointment_id = (int)($_POST["appointment_id"] ?? 0);
        $new_status = $_POST["status"] ?? "";

        $allowed_statuses = [
            "accepted",
            "rejected",
            "completed"
        ];

        if (
            $appointment_id <= 0 ||
            !in_array($new_status, $allowed_statuses, true)
        ) {

            $error = "Invalid appointment details.";

        } else {

            // CHECK CURRENT STATUS AND OWNERSHIP
            $checkStmt = $conn->prepare("
                SELECT status
                FROM appointments
                WHERE id = ?
                AND doctor_id = ?
                LIMIT 1
            ");

            $checkStmt->bind_param(
                "ii",
                $appointment_id,
                $doctor_id
            );

            $checkStmt->execute();

            $existingAppointment = $checkStmt->get_result()->fetch_assoc();

            $checkStmt->close();

            if (!$existingAppointment) {

                $error = "Appointment not found.";

            } else {

                $current_status = $existingAppointment["status"];

                // ALLOWED STATUS TRANSITIONS
                $validTransition = false;

                if (
                    $current_status === "pending" &&
                    in_array($new_status, ["accepted", "rejected"], true)
                ) {
                    $validTransition = true;
                }

                if (
                    $current_status === "accepted" &&
                    $new_status === "completed"
                ) {
                    $validTransition = true;
                }

                if (!$validTransition) {

                    $error = "This status change is not allowed.";

                } else {

                    $updateStmt = $conn->prepare("
                        UPDATE appointments
                        SET status = ?
                        WHERE id = ?
                        AND doctor_id = ?
                        AND status = ?
                    ");

                    $updateStmt->bind_param(
                        "siis",
                        $new_status,
                        $appointment_id,
                        $doctor_id,
                        $current_status
                    );

                    if ($updateStmt->execute()) {

                        if ($updateStmt->affected_rows > 0) {

                            $message = "Appointment status updated successfully!";

                        } else {

                            $error = "Appointment was not updated. Please refresh and try again.";

                        }

                    } else {

                        $error = "Unable to update appointment.";

                    }

                    $updateStmt->close();
                }
            }
        }
    }
}


// SEARCH AND FILTER
$search = trim($_GET["search"] ?? "");
$status_filter = trim($_GET["status"] ?? "");

$appointments = null;

if ($doctor_id > 0) {

    $sql = "
        SELECT
            a.id,
            a.patient_id,
            a.appointment_date,
            a.appointment_time,
            a.reason,
            a.status,
            a.created_at,

            u.name AS patient_name,
            u.email AS patient_email,
            u.phone AS patient_phone

        FROM appointments a

        INNER JOIN users u
            ON a.patient_id = u.id

        WHERE a.doctor_id = ?
    ";

    $params = [$doctor_id];
    $types = "i";

    // SEARCH
    if ($search !== "") {

        $sql .= "
            AND (
                CAST(a.id AS CHAR) LIKE ?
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

    // STATUS FILTER
    $validFilters = [
        "pending",
        "accepted",
        "rejected",
        "completed",
        "cancelled"
    ];

    if (in_array($status_filter, $validFilters, true)) {

        $sql .= " AND a.status = ?";

        $params[] = $status_filter;
        $types .= "s";
    }

    $sql .= "
        ORDER BY
            a.appointment_date DESC,
            a.appointment_time DESC
    ";

    $stmt = $conn->prepare($sql);

    $stmt->bind_param($types, ...$params);

    $stmt->execute();

    $appointments = $stmt->get_result();
}


// APPOINTMENT STATISTICS
$stats = [
    "total" => 0,
    "pending" => 0,
    "accepted" => 0,
    "rejected" => 0,
    "completed" => 0
];

if ($doctor_id > 0) {

    $statsStmt = $conn->prepare("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(status = 'pending'), 0) AS pending,
            COALESCE(SUM(status = 'accepted'), 0) AS accepted,
            COALESCE(SUM(status = 'rejected'), 0) AS rejected,
            COALESCE(SUM(status = 'completed'), 0) AS completed

        FROM appointments
        WHERE doctor_id = ?
    ");

    $statsStmt->bind_param("i", $doctor_id);

    $statsStmt->execute();

    $stats = $statsStmt->get_result()->fetch_assoc();

    $statsStmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Appointments | Health.i</title>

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

/* HEADER */

.page-header {
    margin-bottom: 28px;
}

.page-header h1 {
    color: #142d4e;
    font-size: 30px;
    margin-bottom: 8px;
}

.page-header p {
    color: #78879a;
    font-size: 14px;
}

/* ALERT */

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
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.stat-card .icon {
    font-size: 25px;
    margin-bottom: 12px;
}

.stat-card h3 {
    color: #78879a;
    font-size: 12px;
    margin-bottom: 10px;
}

.stat-card h2 {
    color: #142d4e;
    font-size: 27px;
}

/* CONTENT CARD */

.content-card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.content-card h2 {
    color: #142d4e;
    font-size: 21px;
    margin-bottom: 20px;
}

/* SEARCH */

.search-form {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.search-form input,
.search-form select {
    flex: 1;
    min-width: 180px;
    padding: 13px 15px;
    border: 1px solid #dce3ec;
    border-radius: 8px;
    outline: none;
    background: white;
    font-size: 14px;
}

.search-form input:focus,
.search-form select:focus {
    border-color: #20b99a;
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

/* APPOINTMENT CARD */

.appointment-card {
    border: 1px solid #e5ebf2;
    border-radius: 12px;
    margin-bottom: 20px;
    overflow: hidden;
}

.appointment-header {
    background: #f8fafc;
    padding: 18px 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    border-bottom: 1px solid #edf0f4;
}

.appointment-header h3 {
    color: #142d4e;
    font-size: 18px;
    margin-bottom: 7px;
}

.appointment-header p {
    color: #8290a2;
    font-size: 12px;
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

.accepted {
    background: #e0eaff;
    color: #2856a3;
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

/* CARD BODY */

.appointment-body {
    padding: 22px;
}

.details-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 14px;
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

.reason-box {
    grid-column: 1 / -1;
}

/* ACTION FORM */

.action-form {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    border-top: 1px solid #edf0f4;
    margin-top: 20px;
    padding-top: 18px;
}

.action-form label {
    font-size: 13px;
    font-weight: bold;
    color: #34465c;
}

.action-form select {
    padding: 10px 13px;
    border: 1px solid #dce3ec;
    border-radius: 7px;
    outline: none;
}

.update-btn {
    background: #20b99a;
    color: white;
    border: none;
    padding: 11px 18px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
    font-size: 12px;
}

.update-btn:hover {
    background: #15977d;
}

/* COMPLETED MESSAGE */

.completed-message {
    margin-top: 18px;
    padding: 12px 15px;
    background: #dff8ed;
    color: #13734e;
    border-radius: 8px;
    font-size: 13px;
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

/* WARNING */

.warning-box {
    background: #fff3cd;
    color: #856404;
    padding: 18px;
    border-radius: 9px;
    margin-bottom: 20px;
    line-height: 1.6;
}

/* RESPONSIVE */

@media(max-width: 1200px) {

    .stats-grid {
        grid-template-columns: repeat(3, 1fr);
    }

}

@media(max-width: 900px) {

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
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

    .details-grid {
        grid-template-columns: 1fr;
    }

    .reason-box {
        grid-column: auto;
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

    .appointment-header {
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
                <a href="dashboard.php">
                    Dashboard
                </a>
            </li>

            <li>
                <a href="appointments.php" class="active">
                    My Appointments
                </a>
            </li>

            <li>
                <a href="schedule.php">
                    My Schedule
                </a>
            </li>

            <li>
                <a href="prescriptions.php">
                    Prescriptions
                </a>
            </li>

            <li>
                <a href="../logout.php">
                    Logout
                </a>
            </li>

        </ul>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main-content">

        <div class="page-header">

            <h1>Manage Appointments</h1>

            <p>
                View patient details and manage your appointments.
            </p>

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

        <?php if (!$doctor) { ?>

            <div class="warning-box">

                <strong>Doctor Profile Not Found!</strong><br>

                Your doctor profile is not registered.
                Please contact the administrator.

            </div>

        <?php } elseif ($doctor["status"] !== "approved") { ?>

            <div class="warning-box">

                Your doctor profile is currently
                <strong>
                    <?php echo htmlspecialchars($doctor["status"]); ?>
                </strong>.

                You can view your appointments, but you cannot update their status
                until your profile is approved.

            </div>

        <?php } ?>

        <!-- STATISTICS -->

        <div class="stats-grid">

            <div class="stat-card">

                <div class="icon">📅</div>

                <h3>Total Appointments</h3>

                <h2>
                    <?php echo (int)$stats["total"]; ?>
                </h2>

            </div>

            <div class="stat-card">

                <div class="icon">⏳</div>

                <h3>Pending</h3>

                <h2>
                    <?php echo (int)$stats["pending"]; ?>
                </h2>

            </div>

            <div class="stat-card">

                <div class="icon">🔵</div>

                <h3>Accepted</h3>

                <h2>
                    <?php echo (int)$stats["accepted"]; ?>
                </h2>

            </div>

            <div class="stat-card">

                <div class="icon">❌</div>

                <h3>Rejected</h3>

                <h2>
                    <?php echo (int)$stats["rejected"]; ?>
                </h2>

            </div>

            <div class="stat-card">

                <div class="icon">✅</div>

                <h3>Completed</h3>

                <h2>
                    <?php echo (int)$stats["completed"]; ?>
                </h2>

            </div>

        </div>

        <!-- APPOINTMENT LIST -->

        <div class="content-card">

            <h2>Patient Appointments</h2>

            <!-- SEARCH FORM -->

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search appointment ID, patient name, email or phone"
                    value="<?php echo htmlspecialchars($search); ?>"
                >

                <select name="status">

                    <option value="">All Appointments</option>

                    <option value="pending"
                        <?php echo $status_filter === "pending" ? "selected" : ""; ?>>
                        Pending
                    </option>

                    <option value="accepted"
                        <?php echo $status_filter === "accepted" ? "selected" : ""; ?>>
                        Accepted
                    </option>

                    <option value="rejected"
                        <?php echo $status_filter === "rejected" ? "selected" : ""; ?>>
                        Rejected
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

                <a href="appointments.php" class="reset-btn">
                    Reset
                </a>

            </form>

            <!-- APPOINTMENTS -->

            <?php if ($appointments && $appointments->num_rows > 0) { ?>

                <?php while ($appointment = $appointments->fetch_assoc()) { ?>

                    <div class="appointment-card">

                        <!-- HEADER -->

                        <div class="appointment-header">

                            <div>

                                <h3>
                                    Appointment #<?php echo (int)$appointment["id"]; ?>
                                </h3>

                                <p>

                                    Booked on:

                                    <?php
                                    echo date(
                                        "d M Y, h:i A",
                                        strtotime($appointment["created_at"])
                                    );
                                    ?>

                                </p>

                            </div>

                            <span class="status <?php echo htmlspecialchars($appointment["status"]); ?>">

                                <?php echo htmlspecialchars($appointment["status"]); ?>

                            </span>

                        </div>

                        <!-- BODY -->

                        <div class="appointment-body">

                            <div class="details-grid">

                                <div class="detail-box">

                                    <label>Patient Name</label>

                                    <p>
                                        <?php echo htmlspecialchars($appointment["patient_name"]); ?>
                                    </p>

                                </div>

                                <div class="detail-box">

                                    <label>Patient Email</label>

                                    <p>
                                        <?php echo htmlspecialchars($appointment["patient_email"]); ?>
                                    </p>

                                </div>

                                <div class="detail-box">

                                    <label>Contact Number</label>

                                    <p>
                                        <?php echo htmlspecialchars($appointment["patient_phone"] ?? "Not provided"); ?>
                                    </p>

                                </div>

                                <div class="detail-box">

                                    <label>Appointment Date</label>

                                    <p>

                                        <?php
                                        echo date(
                                            "d M Y",
                                            strtotime($appointment["appointment_date"])
                                        );
                                        ?>

                                    </p>

                                </div>

                                <div class="detail-box">

                                    <label>Appointment Time</label>

                                    <p>

                                        <?php
                                        echo date(
                                            "h:i A",
                                            strtotime($appointment["appointment_time"])
                                        );
                                        ?>

                                    </p>

                                </div>

                                <div class="detail-box">

                                    <label>Current Status</label>

                                    <p>
                                        <?php echo ucfirst(htmlspecialchars($appointment["status"])); ?>
                                    </p>

                                </div>

                                <div class="detail-box reason-box">

                                    <label>Patient's Reason for Appointment</label>

                                    <p>
                                        <?php echo nl2br(htmlspecialchars($appointment["reason"] ?? "No reason provided")); ?>
                                    </p>

                                </div>

                            </div>

                            <!-- STATUS UPDATE -->

                            <?php if (
                                $doctor &&
                                $doctor["status"] === "approved" &&
                                $appointment["status"] === "pending"
                            ) { ?>

                                <form method="POST" class="action-form">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="appointment_id"
                                        value="<?php echo (int)$appointment["id"]; ?>"
                                    >

                                    <label>Appointment Action:</label>

                                    <select name="status" required>

                                        <option value="accepted">
                                            Accept Appointment
                                        </option>

                                        <option value="rejected">
                                            Reject Appointment
                                        </option>

                                    </select>

                                    <button
                                        type="submit"
                                        name="update_appointment"
                                        class="update-btn"
                                    >
                                        Update Appointment
                                    </button>

                                </form>

                            <?php } elseif (
                                $doctor &&
                                $doctor["status"] === "approved" &&
                                $appointment["status"] === "accepted"
                            ) { ?>

                                <form method="POST" class="action-form">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="appointment_id"
                                        value="<?php echo (int)$appointment["id"]; ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="status"
                                        value="completed"
                                    >

                                    <label>Appointment Action:</label>

                                    <button
                                        type="submit"
                                        name="update_appointment"
                                        class="update-btn"
                                    >
                                        Mark as Completed
                                    </button>

                                </form>

                            <?php } elseif ($appointment["status"] === "completed") { ?>

                                <div class="completed-message">

                                    ✓ This appointment has been completed.

                                </div>

                            <?php } elseif ($appointment["status"] === "rejected") { ?>

                                <div class="completed-message" style="background:#ffe5e5;color:#b42323;">

                                    This appointment has been rejected.

                                </div>

                            <?php } elseif ($appointment["status"] === "cancelled") { ?>

                                <div class="completed-message" style="background:#ffe5e5;color:#b42323;">

                                    This appointment was cancelled by the patient.

                                </div>

                            <?php } ?>

                        </div>

                    </div>

                <?php } ?>

            <?php } else { ?>

                <div class="empty-state">

                    <h3>No Appointments Found</h3>

                    <p>
                        Patient appointments will appear here when they book an appointment.
                    </p>

                </div>

            <?php } ?>

        </div>

    </main>

</div>

</body>
</html>

<?php

$doctorStmt->close();

$conn->close();

?>