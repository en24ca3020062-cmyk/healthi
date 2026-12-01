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

// FETCH DOCTOR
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


// CREATE PRESCRIPTION
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["create_prescription"])) {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {

        $error = "Invalid request. Please refresh the page.";

    } elseif (!$doctor || $doctor["status"] !== "approved") {

        $error = "Your doctor profile must be approved to create prescriptions.";

    } else {

        $appointment_id = (int)($_POST["appointment_id"] ?? 0);
        $diagnosis = trim($_POST["diagnosis"] ?? "");
        $instructions = trim($_POST["instructions"] ?? "");

        $medicine_names = $_POST["medicine_name"] ?? [];
        $dosages = $_POST["dosage"] ?? [];
        $frequencies = $_POST["frequency"] ?? [];
        $durations = $_POST["duration"] ?? [];

        // VALIDATE BASIC FIELDS
        if (
            $appointment_id <= 0 ||
            $diagnosis === "" ||
            strlen($diagnosis) > 5000 ||
            strlen($instructions) > 5000
        ) {

            $error = "Please enter valid appointment and diagnosis details.";

        } else {

            // VALIDATE MEDICINE ARRAYS
            $medicine_count = count($medicine_names);

            if (
                $medicine_count < 1 ||
                $medicine_count > 20 ||
                count($dosages) !== $medicine_count ||
                count($frequencies) !== $medicine_count ||
                count($durations) !== $medicine_count
            ) {

                $error = "Please provide valid medicine details.";

            } else {

                $validMedicines = true;
                $cleanMedicines = [];

                for ($i = 0; $i < $medicine_count; $i++) {

                    $name = trim($medicine_names[$i] ?? "");
                    $dosage = trim($dosages[$i] ?? "");
                    $frequency = trim($frequencies[$i] ?? "");
                    $duration = trim($durations[$i] ?? "");

                    if (
                        $name === "" ||
                        $dosage === "" ||
                        $frequency === "" ||
                        $duration === "" ||
                        strlen($name) > 255 ||
                        strlen($dosage) > 100 ||
                        strlen($frequency) > 100 ||
                        strlen($duration) > 100
                    ) {

                        $validMedicines = false;
                        break;

                    }

                    $cleanMedicines[] = [
                        "name" => $name,
                        "dosage" => $dosage,
                        "frequency" => $frequency,
                        "duration" => $duration
                    ];
                }

                if (!$validMedicines) {

                    $error = "Please complete all medicine fields correctly.";

                } else {

                    // CHECK COMPLETED APPOINTMENT
                    $checkStmt = $conn->prepare("
                        SELECT id, patient_id
                        FROM appointments
                        WHERE id = ?
                        AND doctor_id = ?
                        AND status = 'completed'
                        LIMIT 1
                    ");

                    $checkStmt->bind_param(
                        "ii",
                        $appointment_id,
                        $doctor_id
                    );

                    $checkStmt->execute();

                    $appointment = $checkStmt->get_result()->fetch_assoc();

                    $checkStmt->close();

                    if (!$appointment) {

                        $error = "Only your completed appointments can receive prescriptions.";

                    } else {

                        // CHECK DUPLICATE PRESCRIPTION
                        $duplicateStmt = $conn->prepare("
                            SELECT id
                            FROM prescriptions
                            WHERE appointment_id = ?
                            LIMIT 1
                        ");

                        $duplicateStmt->bind_param(
                            "i",
                            $appointment_id
                        );

                        $duplicateStmt->execute();

                        $duplicate = $duplicateStmt->get_result()->fetch_assoc();

                        $duplicateStmt->close();

                        if ($duplicate) {

                            $error = "A prescription already exists for this appointment.";

                        } else {

                            // DATABASE TRANSACTION
                            $conn->begin_transaction();

                            try {

                                // INSERT PRESCRIPTION
                                $insertPrescription = $conn->prepare("
                                    INSERT INTO prescriptions
                                    (
                                        appointment_id,
                                        patient_id,
                                        doctor_id,
                                        diagnosis,
                                        instructions,
                                        prescription_date
                                    )
                                    VALUES (?, ?, ?, ?, ?, CURDATE())
                                ");

                                $patient_id = (int)$appointment["patient_id"];

                                $insertPrescription->bind_param(
                                    "iiiss",
                                    $appointment_id,
                                    $patient_id,
                                    $doctor_id,
                                    $diagnosis,
                                    $instructions
                                );

                                if (!$insertPrescription->execute()) {
                                    throw new Exception("Unable to create prescription.");
                                }

                                $prescription_id = $conn->insert_id;

                                $insertPrescription->close();


                                // INSERT PRESCRIPTION MEDICINES
                                $insertMedicine = $conn->prepare("
                                    INSERT INTO prescription_medicines
                                    (
                                        prescription_id,
                                        medicine_name,
                                        dosage,
                                        frequency,
                                        duration
                                    )
                                    VALUES (?, ?, ?, ?, ?)
                                ");

                                foreach ($cleanMedicines as $medicine) {

                                    $insertMedicine->bind_param(
                                        "issss",
                                        $prescription_id,
                                        $medicine["name"],
                                        $medicine["dosage"],
                                        $medicine["frequency"],
                                        $medicine["duration"]
                                    );

                                    if (!$insertMedicine->execute()) {
                                        throw new Exception("Unable to save medicine details.");
                                    }
                                }

                                $insertMedicine->close();

                                $conn->commit();

                                $message = "Prescription created successfully!";

                            } catch (Exception $e) {

                                $conn->rollback();

                                $error = "Prescription could not be saved. " . $e->getMessage();

                            }
                        }
                    }
                }
            }
        }
    }
}


// FETCH COMPLETED APPOINTMENTS WITHOUT PRESCRIPTIONS
$completedAppointments = null;

if ($doctor_id > 0) {

    $completedStmt = $conn->prepare("
        SELECT
            a.id,
            a.patient_id,
            a.appointment_date,
            a.appointment_time,
            u.name AS patient_name,
            u.email AS patient_email,
            u.phone AS patient_phone

        FROM appointments a

        INNER JOIN users u
            ON a.patient_id = u.id

        LEFT JOIN prescriptions p
            ON p.appointment_id = a.id

        WHERE a.doctor_id = ?
        AND a.status = 'completed'
        AND p.id IS NULL

        ORDER BY a.appointment_date DESC
    ");

    $completedStmt->bind_param("i", $doctor_id);
    $completedStmt->execute();

    $completedAppointments = $completedStmt->get_result();
}


// FETCH PRESCRIPTION HISTORY
$prescriptions = null;

if ($doctor_id > 0) {

    $historyStmt = $conn->prepare("
        SELECT
            p.id,
            p.appointment_id,
            p.patient_id,
            p.diagnosis,
            p.instructions,
            p.prescription_date,
            u.name AS patient_name

        FROM prescriptions p

        INNER JOIN users u
            ON p.patient_id = u.id

        WHERE p.doctor_id = ?

        ORDER BY p.id DESC
    ");

    $historyStmt->bind_param("i", $doctor_id);
    $historyStmt->execute();

    $prescriptions = $historyStmt->get_result();
}


// PRESCRIPTION COUNT
$totalPrescriptions = 0;

if ($doctor_id > 0) {

    $countStmt = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM prescriptions
        WHERE doctor_id = ?
    ");

    $countStmt->bind_param("i", $doctor_id);
    $countStmt->execute();

    $countResult = $countStmt->get_result()->fetch_assoc();

    $totalPrescriptions = (int)$countResult["total"];

    $countStmt->close();
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Prescriptions | Health.i</title>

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

/* WARNING */

.warning-box {
    background: #fff3cd;
    color: #856404;
    padding: 18px;
    border-radius: 9px;
    margin-bottom: 22px;
    line-height: 1.6;
}

/* STAT CARD */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 22px;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.stat-card .icon {
    font-size: 26px;
    margin-bottom: 12px;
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

/* CONTENT CARD */

.content-card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
    margin-bottom: 25px;
}

.content-card h2 {
    color: #142d4e;
    font-size: 21px;
    margin-bottom: 20px;
}

/* FORM */

.prescription-form {
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    color: #34465c;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 9px;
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

.form-group textarea {
    resize: vertical;
    min-height: 90px;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    border-color: #20b99a;
    box-shadow: 0 0 0 3px rgba(32,185,154,0.1);
}

/* PATIENT DETAILS */

.patient-info {
    background: #f1f8ff;
    border: 1px solid #dceafa;
    padding: 16px;
    border-radius: 9px;
    color: #34465c;
    font-size: 13px;
    line-height: 1.8;
}

/* MEDICINE SECTION */

.medicine-section {
    border: 1px solid #e5ebf2;
    border-radius: 10px;
    padding: 20px;
    background: #fbfcfe;
}

.medicine-section h3 {
    color: #142d4e;
    font-size: 17px;
    margin-bottom: 17px;
}

.medicine-item {
    background: white;
    border: 1px solid #e5ebf2;
    padding: 17px;
    border-radius: 9px;
    margin-bottom: 14px;
}

.medicine-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 13px;
}

.remove-btn {
    background: #ffe5e5;
    color: #b42323;
    border: none;
    padding: 9px 13px;
    border-radius: 7px;
    cursor: pointer;
    margin-top: 13px;
    font-size: 12px;
    font-weight: bold;
}

.add-btn {
    background: #e7f8f3;
    color: #15977d;
    border: none;
    padding: 11px 16px;
    border-radius: 7px;
    cursor: pointer;
    font-weight: bold;
    margin-top: 5px;
}

.submit-btn {
    background: #20b99a;
    color: white;
    border: none;
    padding: 14px 22px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: bold;
    font-size: 14px;
    width: fit-content;
}

.submit-btn:hover,
.add-btn:hover {
    opacity: 0.85;
}

/* APPOINTMENT SELECT */

.appointment-option {
    padding: 12px;
}

/* HISTORY */

.prescription-card {
    border: 1px solid #e5ebf2;
    border-radius: 11px;
    padding: 20px;
    margin-bottom: 16px;
}

.prescription-header {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
    margin-bottom: 15px;
}

.prescription-header h3 {
    color: #142d4e;
    font-size: 17px;
    margin-bottom: 6px;
}

.prescription-header p {
    color: #8290a2;
    font-size: 12px;
}

.prescription-info {
    background: #f8fafc;
    padding: 14px;
    border-radius: 8px;
    margin-bottom: 12px;
}

.prescription-info label {
    display: block;
    color: #8290a2;
    font-size: 12px;
    margin-bottom: 7px;
}

.prescription-info p {
    color: #34465c;
    font-size: 14px;
    line-height: 1.6;
}

/* MEDICINE TABLE */

.table-container {
    width: 100%;
    overflow-x: auto;
}

.medicine-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 550px;
}

.medicine-table th {
    background: #f1f5f9;
    padding: 12px;
    text-align: left;
    color: #34465c;
    font-size: 12px;
}

.medicine-table td {
    padding: 12px;
    border-bottom: 1px solid #edf0f4;
    color: #64748b;
    font-size: 13px;
}

/* EMPTY */

.empty-state {
    text-align: center;
    padding: 40px 20px;
    background: #f8fafc;
    border-radius: 10px;
    color: #718096;
}

.empty-state h3 {
    color: #34465c;
    margin-bottom: 10px;
}

/* RESPONSIVE */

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

    .medicine-grid {
        grid-template-columns: 1fr;
    }

    .prescription-header {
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
                <a href="dashboard.php">Dashboard</a>
            </li>

            <li>
                <a href="appointments.php">My Appointments</a>
            </li>

            <li>
                <a href="schedule.php">My Schedule</a>
            </li>

            <li>
                <a href="prescriptions.php" class="active">Prescriptions</a>
            </li>

            <li>
                <a href="../logout.php">Logout</a>
            </li>

        </ul>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="main-content">

        <div class="page-header">

            <h1>Prescriptions</h1>

            <p>
                Create and manage patient prescriptions.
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

                Doctor profile not found. Please contact the administrator.

            </div>

        <?php } elseif ($doctor["status"] !== "approved") { ?>

            <div class="warning-box">

                Your doctor profile is currently
                <strong>
                    <?php echo htmlspecialchars($doctor["status"]); ?>
                </strong>.

                Prescription creation is disabled until approval.

            </div>

        <?php } ?>


        <!-- STATISTICS -->

        <div class="stats-grid">

            <div class="stat-card">

                <div class="icon">💊</div>

                <h3>Total Prescriptions</h3>

                <h2>
                    <?php echo $totalPrescriptions; ?>
                </h2>

            </div>

            <div class="stat-card">

                <div class="icon">📅</div>

                <h3>Completed Appointments Available</h3>

                <h2>
                    <?php
                    echo $completedAppointments
                        ? $completedAppointments->num_rows
                        : 0;
                    ?>
                </h2>

            </div>

            <div class="stat-card">

                <div class="icon">👨‍⚕️</div>

                <h3>Doctor Account</h3>

                <h2 style="font-size:20px;">
                    <?php echo $doctor ? ucfirst(htmlspecialchars($doctor["status"])) : "Not Found"; ?>
                </h2>

            </div>

        </div>


        <!-- CREATE PRESCRIPTION -->

        <?php if ($doctor && $doctor["status"] === "approved") { ?>

            <div class="content-card">

                <h2>Create New Prescription</h2>

                <?php if ($completedAppointments && $completedAppointments->num_rows > 0) { ?>

                    <form method="POST" class="prescription-form">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                        >

                        <!-- APPOINTMENT -->

                        <div class="form-group">

                            <label>Select Completed Appointment</label>

                            <select name="appointment_id" id="appointment_id" required>

                                <option value="">Choose Patient Appointment</option>

                                <?php while ($appointment = $completedAppointments->fetch_assoc()) { ?>

                                    <option
                                        value="<?php echo (int)$appointment["id"]; ?>"
                                        data-name="<?php echo htmlspecialchars($appointment["patient_name"], ENT_QUOTES, "UTF-8"); ?>"
                                        data-email="<?php echo htmlspecialchars($appointment["patient_email"], ENT_QUOTES, "UTF-8"); ?>"
                                        data-phone="<?php echo htmlspecialchars($appointment["patient_phone"] ?? "", ENT_QUOTES, "UTF-8"); ?>"
                                        data-date="<?php echo htmlspecialchars($appointment["appointment_date"]); ?>"
                                    >

                                        Appointment #<?php echo (int)$appointment["id"]; ?>
                                        -
                                        <?php echo htmlspecialchars($appointment["patient_name"]); ?>
                                        -
                                        <?php echo date("d M Y", strtotime($appointment["appointment_date"])); ?>

                                    </option>

                                <?php } ?>

                            </select>

                        </div>


                        <!-- PATIENT INFORMATION -->

                        <div class="patient-info" id="patientInfo">

                            Select an appointment to view patient information.

                        </div>


                        <!-- DIAGNOSIS -->

                        <div class="form-group">

                            <label>Diagnosis</label>

                            <textarea
                                name="diagnosis"
                                placeholder="Enter the diagnosis documented by the doctor..."
                                maxlength="5000"
                                required
                            ></textarea>

                        </div>


                        <!-- INSTRUCTIONS -->

                        <div class="form-group">

                            <label>Prescription Instructions</label>

                            <textarea
                                name="instructions"
                                placeholder="Enter follow-up and other instructions..."
                                maxlength="5000"
                            ></textarea>

                        </div>


                        <!-- MEDICINES -->

                        <div class="medicine-section">

                            <h3>Prescription Medicines</h3>

                            <div id="medicineContainer">

                                <div class="medicine-item">

                                    <div class="medicine-grid">

                                        <div class="form-group">

                                            <label>Medicine Name</label>

                                            <input
                                                type="text"
                                                name="medicine_name[]"
                                                maxlength="255"
                                                placeholder="Medicine name"
                                                required
                                            >

                                        </div>

                                        <div class="form-group">

                                            <label>Dosage</label>

                                            <input
                                                type="text"
                                                name="dosage[]"
                                                maxlength="100"
                                                placeholder="As prescribed"
                                                required
                                            >

                                        </div>

                                        <div class="form-group">

                                            <label>Frequency</label>

                                            <input
                                                type="text"
                                                name="frequency[]"
                                                maxlength="100"
                                                placeholder="As prescribed"
                                                required
                                            >

                                        </div>

                                        <div class="form-group">

                                            <label>Duration</label>

                                            <input
                                                type="text"
                                                name="duration[]"
                                                maxlength="100"
                                                placeholder="As prescribed"
                                                required
                                            >

                                        </div>

                                    </div>

                                    <button
                                        type="button"
                                        class="remove-btn"
                                        onclick="removeMedicine(this)"
                                        style="display:none;"
                                    >
                                        Remove Medicine
                                    </button>

                                </div>

                            </div>

                            <button
                                type="button"
                                class="add-btn"
                                onclick="addMedicine()"
                            >
                                + Add Another Medicine
                            </button>

                        </div>


                        <button
                            type="submit"
                            name="create_prescription"
                            class="submit-btn"
                        >
                            Create Prescription
                        </button>

                    </form>

                <?php } else { ?>

                    <div class="empty-state">

                        <h3>No Eligible Appointments</h3>

                        <p>
                            Completed appointments without prescriptions will appear here.
                        </p>

                    </div>

                <?php } ?>

            </div>

        <?php } ?>


        <!-- PRESCRIPTION HISTORY -->

        <div class="content-card">

            <h2>Prescription History</h2>

            <?php if ($prescriptions && $prescriptions->num_rows > 0) { ?>

                <?php while ($prescription = $prescriptions->fetch_assoc()) { ?>

                    <div class="prescription-card">

                        <div class="prescription-header">

                            <div>

                                <h3>
                                    Prescription #<?php echo (int)$prescription["id"]; ?>
                                </h3>

                                <p>
                                    Appointment #<?php echo (int)$prescription["appointment_id"]; ?>
                                </p>

                            </div>

                            <p>
                                <?php
                                echo date(
                                    "d M Y",
                                    strtotime($prescription["prescription_date"])
                                );
                                ?>
                            </p>

                        </div>


                        <div class="prescription-info">

                            <label>Patient Name</label>

                            <p>
                                <?php echo htmlspecialchars($prescription["patient_name"]); ?>
                            </p>

                        </div>


                        <div class="prescription-info">

                            <label>Diagnosis</label>

                            <p>
                                <?php echo nl2br(htmlspecialchars($prescription["diagnosis"])); ?>
                            </p>

                        </div>


                        <div class="prescription-info">

                            <label>Instructions</label>

                            <p>
                                <?php echo nl2br(htmlspecialchars($prescription["instructions"] ?? "No instructions")); ?>
                            </p>

                        </div>


                        <h3 style="font-size:15px;color:#142d4e;margin:18px 0 12px;">
                            Prescribed Medicines
                        </h3>


                        <?php

                        $medicineStmt = $conn->prepare("
                            SELECT
                                medicine_name,
                                dosage,
                                frequency,
                                duration

                            FROM prescription_medicines

                            WHERE prescription_id = ?
                        ");

                        $medicineStmt->bind_param(
                            "i",
                            $prescription["id"]
                        );

                        $medicineStmt->execute();

                        $prescriptionMedicines = $medicineStmt->get_result();

                        ?>


                        <div class="table-container">

                            <table class="medicine-table">

                                <thead>

                                    <tr>

                                        <th>Medicine</th>

                                        <th>Dosage</th>

                                        <th>Frequency</th>

                                        <th>Duration</th>

                                    </tr>

                                </thead>

                                <tbody>

                                    <?php if ($prescriptionMedicines->num_rows > 0) { ?>

                                        <?php while ($medicine = $prescriptionMedicines->fetch_assoc()) { ?>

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

                                    <?php } else { ?>

                                        <tr>
                                            <td colspan="4">
                                                No medicine details available.
                                            </td>
                                        </tr>

                                    <?php } ?>

                                </tbody>

                            </table>

                        </div>

                        <?php $medicineStmt->close(); ?>

                    </div>

                <?php } ?>

            <?php } else { ?>

                <div class="empty-state">

                    <h3>No Prescriptions Found</h3>

                    <p>
                        Your created prescriptions will appear here.
                    </p>

                </div>

            <?php } ?>

        </div>

    </main>

</div>


<script>

// SHOW PATIENT INFORMATION
const appointmentSelect = document.getElementById("appointment_id");

if (appointmentSelect) {

    appointmentSelect.addEventListener("change", function() {

        const option = this.options[this.selectedIndex];

        const patientInfo = document.getElementById("patientInfo");

        if (!this.value) {

            patientInfo.textContent =
                "Select an appointment to view patient information.";

            return;

        }

        const name = option.dataset.name || "";
        const email = option.dataset.email || "";
        const phone = option.dataset.phone || "";
        const date = option.dataset.date || "";

        patientInfo.innerHTML = "";

        const details = [
            ["Patient Name", name],
            ["Email", email],
            ["Phone", phone || "Not provided"],
            ["Appointment Date", date]
        ];

        details.forEach(function(detail) {

            const row = document.createElement("div");
            const label = document.createElement("strong");
            const value = document.createElement("span");

            label.textContent = detail[0] + ": ";
            value.textContent = detail[1];

            row.appendChild(label);
            row.appendChild(value);

            patientInfo.appendChild(row);

        });

    });

}


// ADD MEDICINE
function addMedicine() {

    const container = document.getElementById("medicineContainer");

    if (container.children.length >= 20) {

        alert("Maximum 20 medicines can be added.");

        return;

    }

    const item = document.createElement("div");

    item.className = "medicine-item";

    item.innerHTML = `
        <div class="medicine-grid">

            <div class="form-group">
                <label>Medicine Name</label>
                <input
                    type="text"
                    name="medicine_name[]"
                    maxlength="255"
                    placeholder="Medicine name"
                    required
                >
            </div>

            <div class="form-group">
                <label>Dosage</label>
                <input
                    type="text"
                    name="dosage[]"
                    maxlength="100"
                    placeholder="As prescribed"
                    required
                >
            </div>

            <div class="form-group">
                <label>Frequency</label>
                <input
                    type="text"
                    name="frequency[]"
                    maxlength="100"
                    placeholder="As prescribed"
                    required
                >
            </div>

            <div class="form-group">
                <label>Duration</label>
                <input
                    type="text"
                    name="duration[]"
                    maxlength="100"
                    placeholder="As prescribed"
                    required
                >
            </div>

        </div>

        <button
            type="button"
            class="remove-btn"
            onclick="removeMedicine(this)"
        >
            Remove Medicine
        </button>
    `;

    container.appendChild(item);

}


// REMOVE MEDICINE
function removeMedicine(button) {

    const container = document.getElementById("medicineContainer");

    if (container.children.length <= 1) {

        alert("At least one medicine entry is required.");

        return;

    }

    button.closest(".medicine-item").remove();

}

</script>

</body>
</html>

<?php

$doctorStmt->close();

$conn->close();

?>