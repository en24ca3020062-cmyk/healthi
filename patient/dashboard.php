<?php

require_once "../includes/auth.php";

requireRole("patient");

require_once "../config/db.php";


// Logged-in patient ID
$patient_id = $_SESSION["user_id"];


// Patient information
$patient_name = $_SESSION["name"];
$patient_email = $_SESSION["email"];


// Total appointments
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM appointments
     WHERE patient_id = ?"
);

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$total_appointments = $stmt->get_result()->fetch_assoc()["total"];

$stmt->close();


// Upcoming appointments
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM appointments
     WHERE patient_id = ?
     AND appointment_date >= CURDATE()
     AND status IN ('pending', 'accepted')"
);

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$upcoming_appointments = $stmt->get_result()->fetch_assoc()["total"];

$stmt->close();


// Completed appointments
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM appointments
     WHERE patient_id = ?
     AND status = 'completed'"
);

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$completed_appointments = $stmt->get_result()->fetch_assoc()["total"];

$stmt->close();


// Total prescriptions
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS total
     FROM prescriptions
     WHERE patient_id = ?"
);

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$total_prescriptions = $stmt->get_result()->fetch_assoc()["total"];

$stmt->close();


// Upcoming appointments list
$stmt = $conn->prepare(
    "SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        a.status,
        u.name AS doctor_name,
        d.specialization

     FROM appointments a

     INNER JOIN doctors d
        ON a.doctor_id = d.id

     INNER JOIN users u
        ON d.user_id = u.id

     WHERE a.patient_id = ?
     AND a.appointment_date >= CURDATE()
     AND a.status IN ('pending', 'accepted')

     ORDER BY a.appointment_date ASC,
              a.appointment_time ASC

     LIMIT 5"
);

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$upcoming_result = $stmt->get_result();

$stmt->close();


// Recent prescriptions
$stmt = $conn->prepare(
    "SELECT
        p.id,
        p.diagnosis,
        p.prescription_date,
        u.name AS doctor_name

     FROM prescriptions p

     INNER JOIN doctors d
        ON p.doctor_id = d.id

     INNER JOIN users u
        ON d.user_id = u.id

     WHERE p.patient_id = ?

     ORDER BY p.prescription_date DESC, p.id DESC

     LIMIT 3"
);

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$prescription_result = $stmt->get_result();

$stmt->close();


// Safe output helper
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Patient Dashboard | Health.i</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        body {
            background: #f4f8f9;
        }

        .dashboard-container {
            padding: 30px;
        }

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 30px;
        }

        .dashboard-header h1 {
            margin: 0;
            font-size: 27px;
        }

        .dashboard-header p {
            color: #777;
            margin-top: 7px;
        }

        .logout-btn {
            background: #e74c3c;
            color: white;
            text-decoration: none;
            padding: 10px 18px;
            border-radius: 7px;
        }

        .logout-btn:hover {
            background: #c0392b;
            color: white;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 23px;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .stat-card p {
            color: #777;
            margin: 0 0 10px;
        }

        .stat-card h2 {
            margin: 0;
            font-size: 29px;
            color: #087f8c;
        }

        .dashboard-section {
            background: white;
            padding: 24px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.05);
        }

        .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
        }

        .section-heading h2 {
            margin: 0;
            font-size: 20px;
        }

        .section-heading a {
            color: #087f8c;
            text-decoration: none;
            font-weight: 600;
        }

        .appointment-item,
        .prescription-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            padding: 16px 0;
            border-bottom: 1px solid #eee;
        }

        .appointment-item:last-child,
        .prescription-item:last-child {
            border-bottom: none;
        }

        .appointment-item h3,
        .prescription-item h3 {
            margin: 0 0 6px;
            font-size: 16px;
        }

        .appointment-item p,
        .prescription-item p {
            margin: 4px 0;
            color: #777;
            font-size: 14px;
        }

        .status-badge {
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: capitalize;
        }

        .pending {
            background: #fff4d9;
            color: #a87500;
        }

        .accepted {
            background: #e4f8ec;
            color: #168344;
        }

        .empty-state {
            text-align: center;
            padding: 25px;
            color: #888;
        }

        .quick-links {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }

        .quick-link {
            display: block;
            padding: 20px;
            background: #f4f9fa;
            border-radius: 10px;
            text-decoration: none;
            color: #087f8c;
            font-weight: 600;
            text-align: center;
            transition: 0.3s;
        }

        .quick-link:hover {
            background: #e4f3f4;
            transform: translateY(-3px);
        }

        .profile-info {
            color: #555;
            line-height: 1.9;
        }

        @media(max-width: 900px) {

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .quick-links {
                grid-template-columns: repeat(2, 1fr);
            }

        }

        @media(max-width: 550px) {

            .dashboard-container {
                padding: 15px;
            }

            .stats-grid,
            .quick-links {
                grid-template-columns: 1fr;
            }

            .appointment-item,
            .prescription-item {
                align-items: flex-start;
                flex-direction: column;
            }

        }

    </style>

</head>

<body>

<div class="dashboard-container">


    <!-- Dashboard Header -->

    <div class="dashboard-header">

        <div>

            <h1>
                Welcome, <?php echo e($patient_name); ?>!
            </h1>

            <p>Your personal healthcare dashboard.</p>

        </div>

        <a href="../logout.php" class="logout-btn">
            Logout
        </a>

    </div>


    <!-- Statistics -->

    <div class="stats-grid">

        <div class="stat-card">

            <p>Total Appointments</p>

            <h2><?php echo $total_appointments; ?></h2>

        </div>


        <div class="stat-card">

            <p>Upcoming Appointments</p>

            <h2><?php echo $upcoming_appointments; ?></h2>

        </div>


        <div class="stat-card">

            <p>Completed Appointments</p>

            <h2><?php echo $completed_appointments; ?></h2>

        </div>


        <div class="stat-card">

            <p>Total Prescriptions</p>

            <h2><?php echo $total_prescriptions; ?></h2>

        </div>

    </div>


    <!-- Upcoming Appointments -->

    <div class="dashboard-section">

        <div class="section-heading">

            <h2>Upcoming Appointments</h2>

            <a href="appointments.php">View All</a>

        </div>


        <?php if ($upcoming_result->num_rows > 0): ?>

            <?php while ($appointment = $upcoming_result->fetch_assoc()): ?>

                <div class="appointment-item">

                    <div>

                        <h3>
                            Dr. <?php echo e($appointment["doctor_name"]); ?>
                        </h3>

                        <p>
                            <?php echo e($appointment["specialization"]); ?>
                        </p>

                        <p>
                            Date:
                            <?php echo date("d M Y", strtotime($appointment["appointment_date"])); ?>
                        </p>

                        <p>
                            Time:
                            <?php echo date("h:i A", strtotime($appointment["appointment_time"])); ?>
                        </p>

                    </div>


                    <span class="status-badge <?php echo e($appointment["status"]); ?>">

                        <?php echo e($appointment["status"]); ?>

                    </span>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="empty-state">

                No upcoming appointments found.

                <br><br>

                <a href="doctors.php">
                    Find a Doctor
                </a>

            </div>

        <?php endif; ?>

    </div>


    <!-- Recent Prescriptions -->

    <div class="dashboard-section">

        <div class="section-heading">

            <h2>Recent Prescriptions</h2>

            <a href="prescriptions.php">View All</a>

        </div>


        <?php if ($prescription_result->num_rows > 0): ?>

            <?php while ($prescription = $prescription_result->fetch_assoc()): ?>

                <div class="prescription-item">

                    <div>

                        <h3>
                            <?php echo e($prescription["diagnosis"] ?: "Prescription"); ?>
                        </h3>

                        <p>
                            Doctor:
                            Dr. <?php echo e($prescription["doctor_name"]); ?>
                        </p>

                        <p>
                            Date:
                            <?php echo date("d M Y", strtotime($prescription["prescription_date"])); ?>
                        </p>

                    </div>

                </div>

            <?php endwhile; ?>

        <?php else: ?>

            <div class="empty-state">

                No prescriptions available yet.

            </div>

        <?php endif; ?>

    </div>


    <!-- Quick Links -->

    <div class="dashboard-section">

        <div class="section-heading">

            <h2>Quick Access</h2>

        </div>


        <div class="quick-links">

            <a href="doctors.php" class="quick-link">
                Find Doctors
            </a>

            <a href="appointments.php" class="quick-link">
                My Appointments
            </a>

            <a href="prescriptions.php" class="quick-link">
                My Prescriptions
            </a>

            <a href="medicines.php" class="quick-link">
                Medicines
            </a>
            <a href="profile.php" class="quick-link">
    <span>👤</span>
    <span>My Profile</span>
</a>

            <a href="complaints.php" class="quick-link">
    <span>📝</span>
    <span>Complaints & Support</span>
</a>

        </div>

    </div>


    <!-- Patient Profile -->

    <div class="dashboard-section">

        <div class="section-heading">

            <h2>My Profile</h2>

        </div>

        <div class="profile-info">

            <strong>Name:</strong>
            <?php echo e($patient_name); ?>

            <br>

            <strong>Email:</strong>
            <?php echo e($patient_email); ?>

            <br>

            <strong>Account Type:</strong>
            Patient

        </div>

    </div>
    <div class="dashboard-card">
    <div class="card-icon">📝</div>

    <h3>Complaints & Support</h3>

    <p>
        Submit complaints and track admin responses.
    </p>

    <a href="complaints.php" class="btn">
        View Complaints
    </a>
</div>


</div>

</body>
</html>