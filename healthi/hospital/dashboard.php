<?php
require_once "../includes/auth.php";
requireRole("hospital");
require_once "../config/db.php";

$user_id = (int) $_SESSION["user_id"];

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

// HOSPITAL DETAILS
$stmt = $conn->prepare("
    SELECT id, hospital_name, address, city, state, status
    FROM hospitals
    WHERE user_id = ?
    LIMIT 1
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$hospital = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$hospital) {
    die("Hospital profile not found. Please contact administrator.");
}

$hospital_id = (int) $hospital["id"];


// DOCTOR STATISTICS
$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'approved'), 0) AS approved,
        COALESCE(SUM(status = 'pending'), 0) AS pending,
        COALESCE(SUM(status = 'rejected'), 0) AS rejected
    FROM doctors
    WHERE hospital_id = ?
");

$stmt->bind_param("i", $hospital_id);
$stmt->execute();

$doctorStats = $stmt->get_result()->fetch_assoc();
$stmt->close();


// APPOINTMENT STATISTICS
$stmt = $conn->prepare("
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

$stmt->bind_param("i", $hospital_id);
$stmt->execute();

$appointmentStats = $stmt->get_result()->fetch_assoc();
$stmt->close();


// SERVICE STATISTICS
$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status = 'active'), 0) AS active,
        COALESCE(SUM(status = 'inactive'), 0) AS inactive
    FROM hospital_services
    WHERE hospital_id = ?
");

$stmt->bind_param("i", $hospital_id);
$stmt->execute();

$serviceStats = $stmt->get_result()->fetch_assoc();
$stmt->close();


// RECENT DOCTORS
$stmt = $conn->prepare("
    SELECT
        d.id,
        u.name,
        d.specialization,
        d.qualification,
        d.experience,
        d.consultation_fee,
        d.status
    FROM doctors d
    INNER JOIN users u ON d.user_id = u.id
    WHERE d.hospital_id = ?
    ORDER BY d.id DESC
    LIMIT 6
");

$stmt->bind_param("i", $hospital_id);
$stmt->execute();

$recentDoctors = $stmt->get_result();


// RECENT APPOINTMENTS
$stmt = $conn->prepare("
    SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        a.status,
        u.name AS patient_name,
        du.name AS doctor_name
    FROM appointments a
    INNER JOIN doctors d ON a.doctor_id = d.id
    INNER JOIN users u ON a.patient_id = u.id
    INNER JOIN users du ON d.user_id = du.id
    WHERE d.hospital_id = ?
    ORDER BY a.id DESC
    LIMIT 6
");

$stmt->bind_param("i", $hospital_id);
$stmt->execute();

$recentAppointments = $stmt->get_result();


// RECENT SERVICES
$stmt = $conn->prepare("
    SELECT service_name, department, status
    FROM hospital_services
    WHERE hospital_id = ?
    ORDER BY id DESC
    LIMIT 5
");

$stmt->bind_param("i", $hospital_id);
$stmt->execute();

$recentServices = $stmt->get_result();


// HOSPITAL OWNER DETAILS
$stmt = $conn->prepare("
    SELECT name, email
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $user_id);
$stmt->execute();

$owner = $stmt->get_result()->fetch_assoc();
$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Hospital Dashboard | Health.i</title>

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
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 30px;
        }

        .header h1 {
            color: #142d4e;
            font-size: 27px;
            margin-bottom: 7px;
        }

        .header p {
            color: #8290a2;
            font-size: 13px;
        }

        .profile {
            display: flex;
            align-items: center;
            gap: 12px;
            background: white;
            padding: 12px 17px;
            border-radius: 10px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, 0.04);
        }

        .profile-icon {
            width: 42px;
            height: 42px;
            border-radius: 50%;
            background: #e0f7f0;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 20px;
        }

        .profile h4 {
            color: #142d4e;
            font-size: 13px;
            margin-bottom: 4px;
        }

        .profile p {
            color: #8290a2;
            font-size: 11px;
        }

        /* WELCOME */

        .welcome {
            background: linear-gradient(120deg, #142d4e, #1c5270);
            padding: 28px;
            border-radius: 14px;
            color: white;
            margin-bottom: 28px;
        }

        .welcome h2 {
            font-size: 23px;
            margin-bottom: 10px;
        }

        .welcome p {
            color: #d2e5ef;
            font-size: 13px;
            line-height: 1.7;
        }

        .hospital-location {
            margin-top: 12px;
            color: #b9d8e6;
            font-size: 12px;
        }

        /* SECTION */

        .section-title {
            font-size: 19px;
            color: #142d4e;
            margin-bottom: 17px;
        }

        /* STATS */

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 17px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            border-bottom: 3px solid #20b99a;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
        }

        .stat-card .icon {
            font-size: 25px;
            margin-bottom: 12px;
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
            color: #8290a2;
            font-size: 11px;
            margin-top: 7px;
        }

        /* CARDS */

        .card {
            background: white;
            padding: 23px;
            border-radius: 13px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.04);
            margin-bottom: 25px;
        }

        .card-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
        }

        .card-heading h2 {
            color: #142d4e;
            font-size: 18px;
        }

        .view-all {
            color: #15977d;
            font-size: 12px;
            font-weight: bold;
        }

        /* TWO COLUMNS */

        .two-column {
            display: grid;
            grid-template-columns: 1.5fr 1fr;
            gap: 20px;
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
            color: #64748b;
            font-size: 12px;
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

        .approved,
        .accepted,
        .completed,
        .active {
            background: #dff8ed;
            color: #13734e;
        }

        .pending {
            background: #fff2d6;
            color: #a66a00;
        }

        .rejected,
        .cancelled,
        .inactive {
            background: #ffe5e5;
            color: #b42323;
        }

        /* SERVICES */

        .service-item {
            padding: 14px 0;
            border-bottom: 1px solid #edf0f4;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
        }

        .service-item:last-child {
            border-bottom: none;
        }

        .service-item h4 {
            color: #34465c;
            font-size: 13px;
            margin-bottom: 5px;
        }

        .service-item p {
            color: #8290a2;
            font-size: 11px;
        }

        /* QUICK ACTIONS */

        .quick-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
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

        .empty {
            text-align: center;
            padding: 28px 15px;
            background: #f8fafc;
            border-radius: 9px;
            color: #8290a2;
            font-size: 13px;
        }

        .empty h3 {
            color: #34465c;
            margin-bottom: 8px;
        }

        /* HOSPITAL STATUS */

        .hospital-status {
            margin-top: 14px;
            font-size: 12px;
        }

        .hospital-status strong {
            color: white;
        }

        .hospital-status span {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            background: rgba(255, 255, 255, 0.17);
            text-transform: capitalize;
        }

        /* RESPONSIVE */

        @media(max-width: 1100px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .two-column {
                grid-template-columns: 1fr;
            }

            .quick-grid {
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

            .quick-grid {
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
                    <a href="dashboard.php" class="active">
                        📊 Dashboard
                    </a>
                </li>

                <li>
                    <a href="doctors.php">
                        👨‍⚕️ Manage Doctors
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


        <!-- MAIN CONTENT -->

        <main class="main">

            <!-- HEADER -->

            <div class="header">

                <div>

                    <h1>Hospital Dashboard</h1>

                    <p>Manage your hospital operations from one place.</p>

                </div>

                <div class="profile">

                    <div class="profile-icon">🏥</div>

                    <div>

                        <h4><?php echo e($hospital["hospital_name"]); ?></h4>

                        <p><?php echo e($owner["email"] ?? ""); ?></p>

                    </div>

                </div>

            </div>


            <!-- WELCOME -->

            <div class="welcome">

                <h2>
                    Welcome, <?php echo e($hospital["hospital_name"]); ?>!
                </h2>

                <p>
                    Monitor your registered doctors, appointments and hospital
                    services. Keep your hospital information and operations updated.
                </p>

                <div class="hospital-location">

                    📍 <?php echo e($hospital["city"]); ?>,
                    <?php echo e($hospital["state"]); ?>

                </div>

                <div class="hospital-status">

                    Hospital Status:
                    <span><?php echo e($hospital["status"]); ?></span>

                </div>

            </div>


            <!-- DOCTOR STATISTICS -->

            <h2 class="section-title">Doctor Overview</h2>

            <div class="stats">

                <div class="stat-card">

                    <div class="icon">👨‍⚕️</div>

                    <h3>Total Doctors</h3>

                    <h2><?php echo (int) $doctorStats["total"]; ?></h2>

                    <small>Doctors linked to your hospital</small>

                </div>

                <div class="stat-card">

                    <div class="icon">✅</div>

                    <h3>Approved Doctors</h3>

                    <h2><?php echo (int) $doctorStats["approved"]; ?></h2>

                    <small>Approved by administrator</small>

                </div>

                <div class="stat-card">

                    <div class="icon">🕒</div>

                    <h3>Pending Doctors</h3>

                    <h2><?php echo (int) $doctorStats["pending"]; ?></h2>

                    <small>Waiting for approval</small>

                </div>

                <div class="stat-card">

                    <div class="icon">❌</div>

                    <h3>Rejected Doctors</h3>

                    <h2><?php echo (int) $doctorStats["rejected"]; ?></h2>

                    <small>Rejected applications</small>

                </div>

            </div>


            <!-- APPOINTMENT STATISTICS -->

            <h2 class="section-title">Appointment Overview</h2>

            <div class="stats">

                <div class="stat-card">

                    <div class="icon">📋</div>

                    <h3>Total Appointments</h3>

                    <h2><?php echo (int) $appointmentStats["total"]; ?></h2>

                    <small>All hospital appointments</small>

                </div>

                <div class="stat-card">

                    <div class="icon">⏳</div>

                    <h3>Pending</h3>

                    <h2><?php echo (int) $appointmentStats["pending"]; ?></h2>

                    <small>Awaiting doctor response</small>

                </div>

                <div class="stat-card">

                    <div class="icon">📅</div>

                    <h3>Accepted</h3>

                    <h2><?php echo (int) $appointmentStats["accepted"]; ?></h2>

                    <small>Accepted appointments</small>

                </div>

                <div class="stat-card">

                    <div class="icon">✔️</div>

                    <h3>Completed</h3>

                    <h2><?php echo (int) $appointmentStats["completed"]; ?></h2>

                    <small>Completed appointments</small>

                </div>

            </div>


            <!-- RECENT DOCTORS -->

            <div class="card">

                <div class="card-heading">

                    <h2>Recently Added Doctors</h2>

                    <a href="doctors.php" class="view-all">
                        View All
                    </a>

                </div>

                <?php if ($recentDoctors->num_rows > 0) { ?>

                    <div class="table-container">

                        <table>

                            <thead>

                                <tr>

                                    <th>Doctor</th>
                                    <th>Specialization</th>
                                    <th>Experience</th>
                                    <th>Fee</th>
                                    <th>Status</th>

                                </tr>

                            </thead>

                            <tbody>

                                <?php while ($doctor = $recentDoctors->fetch_assoc()) { ?>

                                    <tr>

                                        <td>
                                            <strong><?php echo e($doctor["name"]); ?></strong>
                                        </td>

                                        <td>
                                            <?php echo e($doctor["specialization"]); ?>
                                        </td>

                                        <td>
                                            <?php echo (int) $doctor["experience"]; ?> years
                                        </td>

                                        <td>
                                            ₹<?php echo number_format((float) $doctor["consultation_fee"], 2); ?>
                                        </td>

                                        <td>

                                            <span class="status <?php echo e($doctor["status"]); ?>">
                                                <?php echo e($doctor["status"]); ?>
                                            </span>

                                        </td>

                                    </tr>

                                <?php } ?>

                            </tbody>

                        </table>

                    </div>

                <?php } else { ?>

                    <div class="empty">

                        <h3>No Doctors Added</h3>

                        <p>Doctors linked to your hospital will appear here.</p>

                    </div>

                <?php } ?>

            </div>


            <!-- APPOINTMENTS AND SERVICES -->

            <div class="two-column">

                <!-- APPOINTMENTS -->

                <div class="card">

                    <div class="card-heading">

                        <h2>Recent Appointments</h2>

                        <a href="doctors.php" class="view-all">
                            Doctors
                        </a>

                    </div>

                    <?php if ($recentAppointments->num_rows > 0) { ?>

                        <div class="table-container">

                            <table>

                                <thead>

                                    <tr>

                                        <th>Patient</th>
                                        <th>Doctor</th>
                                        <th>Date</th>
                                        <th>Status</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php while ($appointment = $recentAppointments->fetch_assoc()) { ?>

                                        <tr>

                                            <td>
                                                <?php echo e($appointment["patient_name"]); ?>
                                            </td>

                                            <td>
                                                <?php echo e($appointment["doctor_name"]); ?>
                                            </td>

                                            <td>
                                                <?php echo e($appointment["appointment_date"]); ?>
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

                            <h3>No Appointments</h3>

                            <p>Hospital appointments will appear here.</p>

                        </div>

                    <?php } ?>

                </div>


                <!-- SERVICES -->

                <div class="card">

                    <div class="card-heading">

                        <h2>Hospital Services</h2>

                        <a href="services.php" class="view-all">
                            Manage
                        </a>

                    </div>

                    <?php if ($recentServices->num_rows > 0) { ?>

                        <?php while ($service = $recentServices->fetch_assoc()) { ?>

                            <div class="service-item">

                                <div>

                                    <h4><?php echo e($service["service_name"]); ?></h4>

                                    <p><?php echo e($service["department"]); ?></p>

                                </div>

                                <span class="status <?php echo e($service["status"]); ?>">
                                    <?php echo e($service["status"]); ?>
                                </span>

                            </div>

                        <?php } ?>

                    <?php } else { ?>

                        <div class="empty">

                            <h3>No Services Added</h3>

                            <p>Add hospital services to display them here.</p>

                        </div>

                    <?php } ?>

                </div>

            </div>


            <!-- QUICK ACTIONS -->

            <div class="card">

                <div class="card-heading">

                    <h2>Quick Actions</h2>

                </div>

                <div class="quick-grid">

                    <a href="doctors.php" class="quick-card">

                        <div class="icon">👨‍⚕️</div>

                        <h3>Manage Doctors</h3>

                        <p>Register and manage hospital doctors.</p>

                    </a>

                    <a href="schedule.php" class="quick-card">

                        <div class="icon">📅</div>

                        <h3>Doctor Schedules</h3>

                        <p>Manage weekly doctor availability.</p>

                    </a>

                    <a href="services.php" class="quick-card">

                        <div class="icon">🏥</div>

                        <h3>Hospital Services</h3>

                        <p>Add and manage hospital departments.</p>

                    </a>

                    <a href="../logout.php" class="quick-card">

                        <div class="icon">🚪</div>

                        <h3>Logout</h3>

                        <p>Securely log out of your account.</p>

                    </a>

                    <a href="appointments.php" class="quick-card">

                        <div class="icon">📋</div>

                        <h3>Hospital Appointments</h3>

                        <p>Monitor appointments of all registered doctors.</p>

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