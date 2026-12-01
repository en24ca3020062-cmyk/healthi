<?php
require_once "../includes/auth.php";
requireRole("doctor");
require_once "../config/db.php";

$user_id = $_SESSION["user_id"];

// DOCTOR PROFILE
$doctorStmt = $conn->prepare("
    SELECT
        d.id,
        d.specialization,
        d.qualification,
        d.experience,
        d.consultation_fee,
        d.status,
        h.hospital_name,
        h.city
    FROM doctors d
    LEFT JOIN hospitals h ON d.hospital_id = h.id
    WHERE d.user_id = ?
    LIMIT 1
");

$doctorStmt->bind_param("i", $user_id);
$doctorStmt->execute();

$doctor = $doctorStmt->get_result()->fetch_assoc();

$doctor_id = $doctor ? (int)$doctor["id"] : 0;

// DEFAULT STATISTICS
$stats = [
    "total_appointments" => 0,
    "pending_appointments" => 0,
    "accepted_appointments" => 0,
    "completed_appointments" => 0,
    "total_patients" => 0,
    "total_prescriptions" => 0,
    "today_appointments" => 0
];

$recentAppointments = null;

if ($doctor_id > 0) {

    // APPOINTMENT STATISTICS
    $statsStmt = $conn->prepare("
        SELECT
            COUNT(*) AS total_appointments,

            COALESCE(SUM(status = 'pending'), 0)
                AS pending_appointments,

            COALESCE(SUM(status = 'accepted'), 0)
                AS accepted_appointments,

            COALESCE(SUM(status = 'completed'), 0)
                AS completed_appointments,

            COUNT(DISTINCT patient_id) AS total_patients,

            COALESCE(SUM(appointment_date = CURDATE()), 0)
                AS today_appointments

        FROM appointments
        WHERE doctor_id = ?
    ");

    $statsStmt->bind_param("i", $doctor_id);
    $statsStmt->execute();

    $appointmentStats = $statsStmt->get_result()->fetch_assoc();

    if ($appointmentStats) {
        $stats = array_merge($stats, $appointmentStats);
    }

    // PRESCRIPTION COUNT
    $prescriptionStmt = $conn->prepare("
        SELECT COUNT(*) AS total_prescriptions
        FROM prescriptions
        WHERE doctor_id = ?
    ");

    $prescriptionStmt->bind_param("i", $doctor_id);
    $prescriptionStmt->execute();

    $prescriptionCount = $prescriptionStmt->get_result()->fetch_assoc();

    $stats["total_prescriptions"] =
        $prescriptionCount["total_prescriptions"] ?? 0;

    // RECENT APPOINTMENTS
    $recentStmt = $conn->prepare("
        SELECT
            a.id,
            a.appointment_date,
            a.appointment_time,
            a.reason,
            a.status,
            u.name AS patient_name,
            u.phone AS patient_phone
        FROM appointments a
        INNER JOIN users u ON a.patient_id = u.id
        WHERE a.doctor_id = ?
        ORDER BY a.appointment_date DESC, a.appointment_time DESC
        LIMIT 5
    ");

    $recentStmt->bind_param("i", $doctor_id);
    $recentStmt->execute();

    $recentAppointments = $recentStmt->get_result();

    $statsStmt->close();
    $prescriptionStmt->close();
    $recentStmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Doctor Dashboard | Health.i</title>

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

.dashboard-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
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

.welcome-badge {
    background: #dff8ed;
    color: #13734e;
    padding: 11px 17px;
    border-radius: 25px;
    font-size: 13px;
    font-weight: bold;
}

/* PROFILE CARD */

.profile-card {
    background: linear-gradient(120deg, #142d4e, #24567b);
    color: white;
    padding: 28px;
    border-radius: 14px;
    margin-bottom: 28px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
}

.profile-info h2 {
    font-size: 23px;
    margin-bottom: 10px;
}

.profile-info p {
    color: #d5e2ef;
    font-size: 14px;
    margin-top: 7px;
}

.profile-status {
    background: rgba(255,255,255,0.15);
    padding: 10px 17px;
    border-radius: 20px;
    font-size: 12px;
    text-transform: capitalize;
}

/* STATISTICS */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 28px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 13px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
    transition: 0.3s;
}

.stat-card:hover {
    transform: translateY(-4px);
}

.stat-icon {
    width: 45px;
    height: 45px;
    background: #e7f8f3;
    display: flex;
    justify-content: center;
    align-items: center;
    border-radius: 10px;
    font-size: 23px;
    margin-bottom: 15px;
}

.stat-card h3 {
    color: #78879a;
    font-size: 13px;
    margin-bottom: 10px;
}

.stat-card h2 {
    color: #142d4e;
    font-size: 28px;
}

/* SECTION GRID */

.section-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 22px;
    margin-bottom: 25px;
}

/* CONTENT CARD */

.content-card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
    margin-bottom: 25px;
}

.content-card h2 {
    font-size: 20px;
    color: #142d4e;
    margin-bottom: 20px;
}

/* QUICK ACTIONS */

.action-list {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 13px;
}

.action-item {
    padding: 17px;
    border: 1px solid #e5ebf2;
    border-radius: 10px;
    transition: 0.3s;
}

.action-item:hover {
    border-color: #20b99a;
    background: #f4fffb;
}

.action-item .icon {
    font-size: 24px;
    margin-bottom: 12px;
}

.action-item h3 {
    font-size: 14px;
    color: #263445;
    margin-bottom: 6px;
}

.action-item p {
    color: #8290a2;
    font-size: 12px;
}

/* SUMMARY */

.summary-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 15px 0;
    border-bottom: 1px solid #edf0f4;
}

.summary-item:last-child {
    border-bottom: none;
}

.summary-item span {
    color: #64748b;
    font-size: 14px;
}

.summary-item strong {
    color: #142d4e;
    font-size: 17px;
}

/* TABLE */

.table-container {
    width: 100%;
    overflow-x: auto;
}

.appointment-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

.appointment-table th {
    background: #f1f5f9;
    color: #34465c;
    padding: 15px;
    text-align: left;
    font-size: 12px;
}

.appointment-table td {
    padding: 15px;
    border-bottom: 1px solid #edf0f4;
    font-size: 13px;
    color: #64748b;
}

.appointment-table tr:hover {
    background: #f9fbfd;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 7px 12px;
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

/* VIEW BUTTON */

.view-btn {
    background: #e7f8f3;
    color: #15977d;
    padding: 8px 13px;
    border-radius: 7px;
    font-size: 12px;
    font-weight: bold;
}

.view-btn:hover {
    background: #20b99a;
    color: white;
}

/* EMPTY STATE */

.empty-state {
    text-align: center;
    padding: 35px 20px;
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
    padding: 17px 20px;
    border-radius: 9px;
    margin-bottom: 25px;
    font-size: 14px;
    line-height: 1.6;
}

/* RESPONSIVE */

@media(max-width: 1100px) {

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .section-grid {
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

    .action-list {
        grid-template-columns: 1fr;
    }

    .dashboard-header {
        align-items: flex-start;
    }

    .profile-card {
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
                <a href="dashboard.php" class="active">
                    Dashboard
                </a>
            </li>

            <li>
                <a href="appointments.php">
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

        <!-- HEADER -->

        <div class="dashboard-header">

            <div>

                <h1>Doctor Dashboard</h1>

                <p>
                    Welcome back,
                    <?php echo htmlspecialchars($_SESSION["name"]); ?>!
                    Here's your practice overview.
                </p>

            </div>

            <div class="welcome-badge">
                Doctor Account
            </div>

        </div>

        <?php if (!$doctor) { ?>

            <div class="warning-box">

                <strong>Doctor Profile Not Found!</strong><br>

                Your doctor profile has not been created yet.
                Please contact the hospital administrator.

            </div>

        <?php } else { ?>

            <!-- DOCTOR PROFILE -->

            <div class="profile-card">

                <div class="profile-info">

                    <h2>
                        Dr. <?php echo htmlspecialchars($_SESSION["name"]); ?>
                    </h2>

                    <p>
                        Specialization:
                        <?php echo htmlspecialchars($doctor["specialization"]); ?>
                    </p>

                    <p>
                        Qualification:
                        <?php echo htmlspecialchars($doctor["qualification"]); ?>
                    </p>

                    <p>
                        Experience:
                        <?php echo (int)$doctor["experience"]; ?> years
                    </p>

                    <p>
                        Hospital:
                        <?php echo htmlspecialchars($doctor["hospital_name"] ?? "Not Assigned"); ?>
                    </p>

                    <p>
                        Consultation Fee:
                        ₹<?php echo number_format((float)$doctor["consultation_fee"], 2); ?>
                    </p>

                </div>

                <div class="profile-status">

                    Profile:
                    <?php echo htmlspecialchars($doctor["status"]); ?>

                </div>

            </div>

            <?php if ($doctor["status"] !== "approved") { ?>

                <div class="warning-box">

                    Your doctor profile is currently
                    <strong>
                        <?php echo htmlspecialchars($doctor["status"]); ?>
                    </strong>.

                    Some hospital features may remain unavailable until
                    your profile is approved by the administrator.

                </div>

            <?php } ?>

        <?php } ?>

        <!-- STATISTICS -->

        <div class="stats-grid">

            <div class="stat-card">

                <div class="stat-icon">📅</div>

                <h3>Total Appointments</h3>

                <h2>
                    <?php echo (int)$stats["total_appointments"]; ?>
                </h2>

            </div>

            <div class="stat-card">

                <div class="stat-icon">⏳</div>

                <h3>Pending Appointments</h3>

                <h2>
                    <?php echo (int)$stats["pending_appointments"]; ?>
                </h2>

            </div>

            <div class="stat-card">

                <div class="stat-icon">👥</div>

                <h3>Total Patients</h3>

                <h2>
                    <?php echo (int)$stats["total_patients"]; ?>
                </h2>

            </div>

            <div class="stat-card">

                <div class="stat-icon">💊</div>

                <h3>Total Prescriptions</h3>

                <h2>
                    <?php echo (int)$stats["total_prescriptions"]; ?>
                </h2>

            </div>

        </div>

        <!-- SECONDARY INFORMATION -->

        <div class="section-grid">

            <!-- APPOINTMENT SUMMARY -->

            <div class="content-card">

                <h2>Appointment Summary</h2>

                <div class="summary-item">

                    <span>Today's Appointments</span>

                    <strong>
                        <?php echo (int)$stats["today_appointments"]; ?>
                    </strong>

                </div>

                <div class="summary-item">

                    <span>Accepted Appointments</span>

                    <strong>
                        <?php echo (int)$stats["accepted_appointments"]; ?>
                    </strong>

                </div>

                <div class="summary-item">

                    <span>Completed Appointments</span>

                    <strong>
                        <?php echo (int)$stats["completed_appointments"]; ?>
                    </strong>

                </div>

            </div>

            <!-- QUICK ACTIONS -->

            <div class="content-card">

                <h2>Quick Actions</h2>

                <div class="action-list">

                    <a href="appointments.php" class="action-item">

                        <div class="icon">📅</div>

                        <h3>Appointments</h3>

                        <p>View and manage appointments</p>

                    </a>

                    <a href="schedule.php" class="action-item">

                        <div class="icon">🕒</div>

                        <h3>My Schedule</h3>

                        <p>View your available timings</p>

                    </a>

                    <a href="prescriptions.php" class="action-item">

                        <div class="icon">💊</div>

                        <h3>Prescriptions</h3>

                        <p>Manage patient prescriptions</p>

                    </a>

                    <a href="../logout.php" class="action-item">

                        <div class="icon">🚪</div>

                        <h3>Logout</h3>

                        <p>Securely logout from account</p>

                    </a>

                </div>

            </div>

        </div>

        <!-- RECENT APPOINTMENTS -->

        <div class="content-card">

            <h2>Recent Appointments</h2>

            <?php if ($recentAppointments && $recentAppointments->num_rows > 0) { ?>

                <div class="table-container">

                    <table class="appointment-table">

                        <thead>

                            <tr>

                                <th>Appointment ID</th>

                                <th>Patient Name</th>

                                <th>Date</th>

                                <th>Time</th>

                                <th>Status</th>

                                <th>Action</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php while ($appointment = $recentAppointments->fetch_assoc()) { ?>

                                <tr>

                                    <td>
                                        #<?php echo (int)$appointment["id"]; ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($appointment["patient_name"]); ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo date(
                                            "d M Y",
                                            strtotime($appointment["appointment_date"])
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo date(
                                            "h:i A",
                                            strtotime($appointment["appointment_time"])
                                        );
                                        ?>
                                    </td>

                                    <td>

                                        <span class="status <?php echo htmlspecialchars($appointment["status"]); ?>">

                                            <?php echo htmlspecialchars($appointment["status"]); ?>

                                        </span>

                                    </td>

                                    <td>

                                        <a href="appointments.php" class="view-btn">
                                            View
                                        </a>

                                    </td>

                                </tr>

                            <?php } ?>

                        </tbody>

                    </table>

                </div>

            <?php } else { ?>

                <div class="empty-state">

                    <h3>No Appointments Yet</h3>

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