<?php
//require_once "../includes/auth.php";
//requireRole("admin");

require_once "../config/db.php";

// Fetch dashboard statistics

$total_users = $conn->query("
    SELECT COUNT(*) AS total FROM users
")->fetch_assoc()["total"];

$total_patients = $conn->query("
    SELECT COUNT(*) AS total FROM users WHERE role = 'patient'
")->fetch_assoc()["total"];

$total_doctors = $conn->query("
    SELECT COUNT(*) AS total FROM doctors
")->fetch_assoc()["total"];

$total_hospitals = $conn->query("
    SELECT COUNT(*) AS total FROM hospitals
")->fetch_assoc()["total"];

$total_shops = $conn->query("
    SELECT COUNT(*) AS total FROM users WHERE role = 'medical_shop'
")->fetch_assoc()["total"];

$total_appointments = $conn->query("
    SELECT COUNT(*) AS total FROM appointments
")->fetch_assoc()["total"];

$pending_hospitals = $conn->query("
    SELECT COUNT(*) AS total
    FROM hospitals
    WHERE status = 'pending'
")->fetch_assoc()["total"];

$pending_doctors = $conn->query("
    SELECT COUNT(*) AS total
    FROM doctors
    WHERE status = 'pending'
")->fetch_assoc()["total"];

$pending_appointments = $conn->query("
    SELECT COUNT(*) AS total
    FROM appointments
    WHERE status = 'pending'
")->fetch_assoc()["total"];

$pending_complaints = $conn->query("
    SELECT COUNT(*) AS total
    FROM complaints
    WHERE status = 'pending'
")->fetch_assoc()["total"];

// Latest registered users

$recent_users = $conn->query("
    SELECT id, name, email, role, status, created_at
    FROM users
    ORDER BY id DESC
    LIMIT 6
");

// Latest hospitals

$recent_hospitals = $conn->query("
    SELECT
        h.id,
        h.hospital_name,
        h.city,
        h.status,
        u.name AS owner_name
    FROM hospitals h
    JOIN users u ON h.user_id = u.id
    ORDER BY h.id DESC
    LIMIT 5
");

// Latest appointments

$recent_appointments = $conn->query("
    SELECT
        a.id,
        a.appointment_date,
        a.appointment_time,
        a.status,
        p.name AS patient_name,
        u.name AS doctor_name
    FROM appointments a
    JOIN users p ON a.patient_id = p.id
    JOIN doctors d ON a.doctor_id = d.id
    JOIN users u ON d.user_id = u.id
    ORDER BY a.id DESC
    LIMIT 5
");

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | Health.i</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f4f7fb;
            font-family: Arial, sans-serif;
        }

        .admin-container {
            padding: 25px;
        }

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .dashboard-header h1 {
            margin-bottom: 5px;
        }

        .dashboard-header p {
            color: #64748b;
        }

        .logout-btn {
            background: #dc2626;
            color: white;
            padding: 11px 18px;
            text-decoration: none;
            border-radius: 7px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border-left: 4px solid #2563eb;
        }

        .stat-card p {
            color: #64748b;
            margin: 0;
        }

        .stat-card h2 {
            font-size: 28px;
            margin: 12px 0 0;
            color: #1e293b;
        }

        .section-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }

        .section-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .section-card h2 {
            margin-top: 0;
            margin-bottom: 18px;
            font-size: 20px;
        }

        .quick-links {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 12px;
        }

        .quick-links a {
            text-decoration: none;
            padding: 15px;
            background: #eff6ff;
            color: #1d4ed8;
            border-radius: 8px;
            text-align: center;
            font-weight: 600;
        }

        .quick-links a:hover {
            background: #dbeafe;
        }

        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 550px;
        }

        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        th {
            background: #f8fafc;
            color: #475569;
        }

        .badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 12px;
            text-transform: capitalize;
        }

        .pending {
            background: #fef3c7;
            color: #92400e;
        }

        .approved, .active, .completed {
            background: #dcfce7;
            color: #166534;
        }

        .rejected, .blocked, .cancelled {
            background: #fee2e2;
            color: #991b1b;
        }

        .inactive {
            background: #e2e8f0;
            color: #475569;
        }

        .in_progress {
            background: #dbeafe;
            color: #1e40af;
        }

        .view-link {
            color: #2563eb;
            text-decoration: none;
            font-weight: 600;
        }

        .empty-message {
            color: #64748b;
            text-align: center;
            padding: 20px;
        }

        @media(max-width: 1000px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 700px) {
            .section-grid {
                grid-template-columns: 1fr;
            }

            .quick-links {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 450px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }

            .quick-links {
                grid-template-columns: 1fr;
            }

            .admin-container {
                padding: 15px;
            }
        }

    </style>

</head>

<body>

<div class="admin-container">

    <!-- Header -->

    <div class="dashboard-header">

        <div>
            <h1>Admin Dashboard</h1>

            <p>
                Welcome,
                <?= htmlspecialchars($_SESSION["name"] ?? "Administrator") ?>!
                Manage your Health.i platform.
            </p>
        </div>

        <a href="../logout.php" class="logout-btn">
            Logout
        </a>

    </div>


    <!-- Statistics -->

    <div class="stats-grid">

        <div class="stat-card">
            <p>Total Users</p>
            <h2><?= (int)$total_users ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Patients</p>
            <h2><?= (int)$total_patients ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Doctors</p>
            <h2><?= (int)$total_doctors ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Hospitals</p>
            <h2><?= (int)$total_hospitals ?></h2>
        </div>

        <div class="stat-card">
            <p>Medical Shops</p>
            <h2><?= (int)$total_shops ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Appointments</p>
            <h2><?= (int)$total_appointments ?></h2>
        </div>

        <div class="stat-card">
            <p>Pending Hospitals</p>
            <h2><?= (int)$pending_hospitals ?></h2>
        </div>

        <div class="stat-card">
            <p>Pending Doctors</p>
            <h2><?= (int)$pending_doctors ?></h2>
        </div>

    </div>


    <!-- Pending Overview -->

    <div class="section-grid">

        <div class="section-card">

            <h2>Pending Activities</h2>

            <p>
                Pending Appointments:
                <strong><?= (int)$pending_appointments ?></strong>
            </p>

            <p>
                Pending Complaints:
                <strong><?= (int)$pending_complaints ?></strong>
            </p>

            <p>
                Hospitals Awaiting Approval:
                <strong><?= (int)$pending_hospitals ?></strong>
            </p>

            <p>
                Doctors Awaiting Approval:
                <strong><?= (int)$pending_doctors ?></strong>
            </p>

        </div>


        <div class="section-card">

            <h2>Quick Management</h2>

            <div class="quick-links">

                <a href="users.php">Manage Users</a>

                <a href="hospitals.php">Hospitals</a>

                <a href="doctors.php">Doctors</a>

                <a href="orders.php">Orders</a>

                <a href="complaints.php">Complaints</a>

                <a href="../index.php">Visit Website</a>

            </div>

        </div>

    </div>


    <!-- Recent Users -->

    <div class="section-card" style="margin-bottom:25px;">

        <h2>Recently Registered Users</h2>

        <div class="table-responsive">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Registered</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($recent_users && $recent_users->num_rows > 0): ?>

                    <?php while ($user = $recent_users->fetch_assoc()): ?>

                        <tr>

                            <td><?= (int)$user["id"] ?></td>

                            <td><?= htmlspecialchars($user["name"]) ?></td>

                            <td><?= htmlspecialchars($user["email"]) ?></td>

                            <td><?= htmlspecialchars($user["role"]) ?></td>

                            <td>
                                <span class="badge <?= htmlspecialchars($user["status"]) ?>">
                                    <?= htmlspecialchars($user["status"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= htmlspecialchars($user["created_at"]) ?>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty-message">
                            No users found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


    <!-- Recent Hospitals -->

    <div class="section-card" style="margin-bottom:25px;">

        <h2>Recently Registered Hospitals</h2>

        <div class="table-responsive">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Hospital</th>
                        <th>Owner</th>
                        <th>City</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($recent_hospitals && $recent_hospitals->num_rows > 0): ?>

                    <?php while ($hospital = $recent_hospitals->fetch_assoc()): ?>

                        <tr>

                            <td><?= (int)$hospital["id"] ?></td>

                            <td>
                                <?= htmlspecialchars($hospital["hospital_name"]) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($hospital["owner_name"]) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($hospital["city"]) ?>
                            </td>

                            <td>
                                <span class="badge <?= htmlspecialchars($hospital["status"]) ?>">
                                    <?= htmlspecialchars($hospital["status"]) ?>
                                </span>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="5" class="empty-message">
                            No hospitals registered yet.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>


    <!-- Recent Appointments -->

    <div class="section-card">

        <h2>Recent Appointments</h2>

        <div class="table-responsive">

            <table>

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Patient</th>
                        <th>Doctor</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($recent_appointments && $recent_appointments->num_rows > 0): ?>

                    <?php while ($appointment = $recent_appointments->fetch_assoc()): ?>

                        <tr>

                            <td><?= (int)$appointment["id"] ?></td>

                            <td>
                                <?= htmlspecialchars($appointment["patient_name"]) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($appointment["doctor_name"]) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($appointment["appointment_date"]) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($appointment["appointment_time"]) ?>
                            </td>

                            <td>
                                <span class="badge <?= htmlspecialchars($appointment["status"]) ?>">
                                    <?= htmlspecialchars($appointment["status"]) ?>
                                </span>
                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty-message">
                            No appointments found.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>
</html>

<?php
$conn->close();
?>