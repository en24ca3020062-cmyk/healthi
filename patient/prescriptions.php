<?php
require_once "../includes/auth.php";
requireRole("patient");
require_once "../config/db.php";

$patient_id = $_SESSION["user_id"];

// Fetch prescriptions
$stmt = $conn->prepare("
    SELECT
        p.id,
        p.appointment_id,
        p.diagnosis,
        p.instructions,
        p.prescription_date,
        u.name AS doctor_name,
        d.specialization,
        h.hospital_name
    FROM prescriptions p
    INNER JOIN doctors d ON p.doctor_id = d.id
    INNER JOIN users u ON d.user_id = u.id
    LEFT JOIN hospitals h ON d.hospital_id = h.id
    WHERE p.patient_id = ?
    ORDER BY p.prescription_date DESC, p.id DESC
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$prescriptions = $stmt->get_result();

// Count prescriptions
$countStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM prescriptions
    WHERE patient_id = ?
");

$countStmt->bind_param("i", $patient_id);
$countStmt->execute();

$totalPrescriptions = $countStmt->get_result()->fetch_assoc()["total"];
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Prescriptions | Health.i</title>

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

/* STAT CARD */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 24px;
    border-radius: 13px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.stat-card h3 {
    color: #718096;
    font-size: 14px;
    margin-bottom: 12px;
}

.stat-card h2 {
    color: #142d4e;
    font-size: 30px;
}

.stat-icon {
    font-size: 25px;
    margin-bottom: 12px;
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

/* PRESCRIPTION CARD */

.prescription-card {
    border: 1px solid #e5ebf2;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 22px;
    transition: 0.3s;
}

.prescription-card:hover {
    box-shadow: 0 8px 20px rgba(20,45,78,0.07);
    transform: translateY(-3px);
}

.prescription-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    padding-bottom: 18px;
    border-bottom: 1px solid #edf0f4;
    margin-bottom: 20px;
}

.prescription-header h3 {
    color: #142d4e;
    font-size: 20px;
}

.prescription-date {
    background: #e5f8f3;
    color: #15977d;
    padding: 8px 13px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

/* DETAILS */

.doctor-details {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
    margin-bottom: 22px;
}

.detail-box {
    background: #f8fafc;
    padding: 15px;
    border-radius: 9px;
}

.detail-box label {
    display: block;
    font-size: 12px;
    color: #8290a2;
    margin-bottom: 7px;
}

.detail-box p {
    color: #34465c;
    font-size: 14px;
    font-weight: bold;
}

/* DIAGNOSIS */

.section-title {
    color: #142d4e;
    font-size: 16px;
    margin: 22px 0 12px;
}

.diagnosis-box {
    background: #f0f7ff;
    border-left: 4px solid #4285d4;
    padding: 16px;
    border-radius: 7px;
    color: #40536a;
    line-height: 1.6;
    font-size: 14px;
}

.instructions-box {
    background: #fff8e8;
    border-left: 4px solid #e6a23c;
    padding: 16px;
    border-radius: 7px;
    color: #725b2b;
    line-height: 1.6;
    font-size: 14px;
}

/* MEDICINES TABLE */

.table-container {
    width: 100%;
    overflow-x: auto;
}

.medicine-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 550px;
    margin-top: 12px;
}

.medicine-table th {
    background: #f1f5f9;
    color: #34465c;
    padding: 14px;
    text-align: left;
    font-size: 13px;
}

.medicine-table td {
    padding: 14px;
    border-bottom: 1px solid #edf0f4;
    font-size: 13px;
    color: #64748b;
}

.medicine-table tr:hover {
    background: #f8fafc;
}

/* EMPTY STATE */

.empty-state {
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

@media (max-width: 1000px) {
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

    .doctor-details {
        grid-template-columns: 1fr;
    }

    .prescription-header {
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
            <li><a href="dashboard.php">Dashboard</a></li>
            <li><a href="doctors.php">Find Doctors</a></li>
            <li><a href="appointments.php">My Appointments</a></li>
            <li><a href="prescriptions.php" class="active">Prescriptions</a></li>
            <li><a href="medicines.php">Medicines</a></li>
            <li><a href="complaints.php">Complaints</a></li>
            <li><a href="profile.php">My Profile</a></li>
            <li><a href="../logout.php">Logout</a></li>
        </ul>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main-content">

        <div class="dashboard-header">

            <h1>My Prescriptions</h1>

            <p>View prescriptions provided by your doctors.</p>

        </div>

        <!-- STATISTICS -->

        <div class="stats-grid">

            <div class="stat-card">

                <div class="stat-icon">📋</div>

                <h3>Total Prescriptions</h3>

                <h2><?php echo (int)$totalPrescriptions; ?></h2>

            </div>

            <div class="stat-card">

                <div class="stat-icon">👨‍⚕️</div>

                <h3>Prescription Records</h3>

                <h2><?php echo (int)$prescriptions->num_rows; ?></h2>

            </div>

            <div class="stat-card">

                <div class="stat-icon">💊</div>

                <h3>Health.i</h3>

                <h2>Records</h2>

            </div>

        </div>

        <!-- PRESCRIPTION HISTORY -->

        <div class="content-card">

            <h2>Prescription History</h2>

            <?php if ($prescriptions->num_rows > 0) { ?>

                <?php while ($prescription = $prescriptions->fetch_assoc()) { ?>

                    <div class="prescription-card">

                        <div class="prescription-header">

                            <h3>
                                Prescription #<?php echo (int)$prescription["id"]; ?>
                            </h3>

                            <span class="prescription-date">

                                <?php
                                echo date(
                                    "d M Y",
                                    strtotime($prescription["prescription_date"])
                                );
                                ?>

                            </span>

                        </div>

                        <!-- DOCTOR DETAILS -->

                        <div class="doctor-details">

                            <div class="detail-box">

                                <label>Doctor Name</label>

                                <p>
                                    Dr. <?php echo htmlspecialchars($prescription["doctor_name"]); ?>
                                </p>

                            </div>

                            <div class="detail-box">

                                <label>Specialization</label>

                                <p>
                                    <?php echo htmlspecialchars($prescription["specialization"]); ?>
                                </p>

                            </div>

                            <div class="detail-box">

                                <label>Hospital</label>

                                <p>
                                    <?php echo htmlspecialchars($prescription["hospital_name"] ?? "Independent"); ?>
                                </p>

                            </div>

                            <div class="detail-box">

                                <label>Appointment ID</label>

                                <p>
                                    #<?php echo (int)$prescription["appointment_id"]; ?>
                                </p>

                            </div>

                        </div>

                        <!-- DIAGNOSIS -->

                        <h3 class="section-title">Diagnosis</h3>

                        <div class="diagnosis-box">

                            <?php
                            echo nl2br(htmlspecialchars(
                                $prescription["diagnosis"] ?? "Not specified"
                            ));
                            ?>

                        </div>

                        <!-- INSTRUCTIONS -->

                        <h3 class="section-title">Doctor's Instructions</h3>

                        <div class="instructions-box">

                            <?php
                            echo nl2br(htmlspecialchars(
                                $prescription["instructions"] ?? "No instructions provided."
                            ));
                            ?>

                        </div>

                        <!-- MEDICINES -->

                        <h3 class="section-title">Prescribed Medicines</h3>

                        <?php

                        $medicineStmt = $conn->prepare("
                            SELECT
                                medicine_name,
                                dosage,
                                frequency,
                                duration
                            FROM prescription_medicines
                            WHERE prescription_id = ?
                            ORDER BY id ASC
                        ");

                        $medicineStmt->bind_param(
                            "i",
                            $prescription["id"]
                        );

                        $medicineStmt->execute();

                        $medicines = $medicineStmt->get_result();

                        ?>

                        <?php if ($medicines->num_rows > 0) { ?>

                            <div class="table-container">

                                <table class="medicine-table">

                                    <thead>

                                        <tr>
                                            <th>Medicine Name</th>
                                            <th>Dosage</th>
                                            <th>Frequency</th>
                                            <th>Duration</th>
                                        </tr>

                                    </thead>

                                    <tbody>

                                        <?php while ($medicine = $medicines->fetch_assoc()) { ?>

                                            <tr>

                                                <td>
                                                    <?php echo htmlspecialchars($medicine["medicine_name"]); ?>
                                                </td>

                                                <td>
                                                    <?php echo htmlspecialchars($medicine["dosage"]); ?>
                                                </td>

                                                <td>
                                                    <?php echo htmlspecialchars($medicine["frequency"]); ?>
                                                </td>

                                                <td>
                                                    <?php echo htmlspecialchars($medicine["duration"]); ?>
                                                </td>

                                            </tr>

                                        <?php } ?>

                                    </tbody>

                                </table>

                            </div>

                        <?php } else { ?>

                            <p style="color:#8290a2; font-size:14px;">
                                No medicines added to this prescription.
                            </p>

                        <?php } ?>

                        <?php $medicineStmt->close(); ?>

                    </div>

                <?php } ?>

            <?php } else { ?>

                <div class="empty-state">

                    <h3>No Prescriptions Available</h3>

                    <p>
                        Your prescriptions will appear here after your doctor issues them.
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
$countStmt->close();
$conn->close();
?>