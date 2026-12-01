<?php
require_once "../includes/auth.php";
requireRole("patient");
require_once "../config/db.php";

$patient_id = $_SESSION["user_id"];

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

// BOOK APPOINTMENT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["book_appointment"])) {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please try again.";
    } else {

        $doctor_id = (int)($_POST["doctor_id"] ?? 0);
        $appointment_date = $_POST["appointment_date"] ?? "";
        $appointment_time = $_POST["appointment_time"] ?? "";
        $reason = trim($_POST["reason"] ?? "");

        if ($doctor_id <= 0 || $appointment_date === "" || $appointment_time === "" || $reason === "") {
            $error = "Please fill all appointment details.";
        } elseif ($appointment_date < date("Y-m-d")) {
            $error = "You cannot book an appointment for a past date.";
        } else {

            // Check approved and active doctor
            $doctorCheck = $conn->prepare("
                SELECT d.id
                FROM doctors d
                INNER JOIN users u ON d.user_id = u.id
                WHERE d.id = ?
                AND d.status = 'approved'
                AND u.status = 'active'
            ");

            $doctorCheck->bind_param("i", $doctor_id);
            $doctorCheck->execute();

            $doctorResult = $doctorCheck->get_result();

            if ($doctorResult->num_rows === 0) {
                $error = "Selected doctor is not available.";
            } else {

                // Check duplicate appointment
                $duplicateCheck = $conn->prepare("
                    SELECT id
                    FROM appointments
                    WHERE doctor_id = ?
                    AND appointment_date = ?
                    AND appointment_time = ?
                    AND status IN ('pending', 'accepted')
                ");

                $duplicateCheck->bind_param(
                    "iss",
                    $doctor_id,
                    $appointment_date,
                    $appointment_time
                );

                $duplicateCheck->execute();

                $duplicateResult = $duplicateCheck->get_result();

                if ($duplicateResult->num_rows > 0) {
                    $error = "This time slot is already booked. Please choose another time.";
                } else {

                    $insert = $conn->prepare("
                        INSERT INTO appointments
                        (patient_id, doctor_id, appointment_date, appointment_time, reason, status)
                        VALUES (?, ?, ?, ?, ?, 'pending')
                    ");

                    $insert->bind_param(
                        "iisss",
                        $patient_id,
                        $doctor_id,
                        $appointment_date,
                        $appointment_time,
                        $reason
                    );

                    if ($insert->execute()) {
                        $message = "Appointment booked successfully!";
                    } else {
                        $error = "Unable to book appointment. Please try again.";
                    }

                    $insert->close();
                }

                $duplicateCheck->close();
            }

            $doctorCheck->close();
        }
    }
}

// CANCEL APPOINTMENT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["cancel_appointment"])) {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {
        $error = "Invalid request. Please try again.";
    } else {

        $appointment_id = (int)($_POST["appointment_id"] ?? 0);

        $cancel = $conn->prepare("
            UPDATE appointments
            SET status = 'cancelled'
            WHERE id = ?
            AND patient_id = ?
            AND status = 'pending'
        ");

        $cancel->bind_param("ii", $appointment_id, $patient_id);

        if ($cancel->execute() && $cancel->affected_rows > 0) {
            $message = "Appointment cancelled successfully.";
        } else {
            $error = "Appointment could not be cancelled.";
        }

        $cancel->close();
    }
}

// FETCH APPROVED DOCTORS
$doctors = $conn->query("
    SELECT
        d.id,
        d.specialization,
        d.consultation_fee,
        u.name AS doctor_name
    FROM doctors d
    INNER JOIN users u ON d.user_id = u.id
    WHERE d.status = 'approved'
    AND u.status = 'active'
    ORDER BY u.name ASC
");

// FETCH APPOINTMENTS
$stmt = $conn->prepare("
    SELECT
        a.*,
        u.name AS doctor_name,
        d.specialization,
        d.consultation_fee,
        h.hospital_name
    FROM appointments a
    INNER JOIN doctors d ON a.doctor_id = d.id
    INNER JOIN users u ON d.user_id = u.id
    LEFT JOIN hospitals h ON d.hospital_id = h.id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date DESC, a.appointment_time DESC
");

$stmt->bind_param("i", $patient_id);
$stmt->execute();

$appointments = $stmt->get_result();

$selected_doctor = (int)($_GET["doctor_id"] ?? 0);
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>My Appointments | Health.i</title>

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

/* CARDS */

.content-card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    margin-bottom: 25px;
    box-shadow: 0 4px 15px rgba(0,0,0,0.04);
}

.content-card h2 {
    font-size: 21px;
    color: #142d4e;
    margin-bottom: 22px;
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

/* FORM */

.appointment-form {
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
    font-size: 14px;
    font-weight: bold;
    color: #34465c;
}

.form-group input,
.form-group select,
.form-group textarea {
    width: 100%;
    padding: 13px;
    border: 1px solid #dce3ec;
    border-radius: 8px;
    outline: none;
    font-size: 14px;
    background: white;
}

.form-group input:focus,
.form-group select:focus,
.form-group textarea:focus {
    border-color: #20b99a;
    box-shadow: 0 0 0 3px rgba(32,185,154,0.1);
}

.form-group textarea {
    resize: vertical;
    min-height: 100px;
}

.submit-btn {
    background: #20b99a;
    color: white;
    padding: 13px 25px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-size: 14px;
    font-weight: bold;
}

.submit-btn:hover {
    background: #15977d;
}

/* APPOINTMENT LIST */

.appointment-list {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}

.appointment-card {
    border: 1px solid #e5ebf2;
    padding: 22px;
    border-radius: 12px;
    transition: 0.3s;
}

.appointment-card:hover {
    box-shadow: 0 8px 20px rgba(20,45,78,0.07);
    transform: translateY(-3px);
}

.appointment-card h3 {
    color: #142d4e;
    margin-bottom: 15px;
    font-size: 19px;
}

.appointment-card p {
    color: #718096;
    font-size: 14px;
    margin-bottom: 11px;
    line-height: 1.5;
}

.appointment-card strong {
    color: #34465c;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    text-transform: capitalize;
}

.status-pending {
    background: #fff3cd;
    color: #946c00;
}

.status-accepted {
    background: #dff8ed;
    color: #13734e;
}

.status-rejected {
    background: #ffe5e5;
    color: #b42323;
}

.status-completed {
    background: #e0eaff;
    color: #2856a3;
}

.status-cancelled {
    background: #edf0f4;
    color: #596579;
}

/* CANCEL BUTTON */

.cancel-btn {
    background: #ffe5e5;
    color: #b42323;
    border: none;
    padding: 10px 15px;
    border-radius: 7px;
    cursor: pointer;
    margin-top: 15px;
    font-weight: bold;
}

.cancel-btn:hover {
    background: #ffd0d0;
}

/* EMPTY STATE */

.empty-state {
    text-align: center;
    padding: 45px 20px;
    background: #f8fafc;
    border-radius: 10px;
    color: #718096;
    grid-column: 1 / -1;
}

.empty-state h3 {
    color: #34465c;
    margin-bottom: 10px;
}

/* RESPONSIVE */

@media (max-width: 1000px) {
    .appointment-list {
        grid-template-columns: 1fr;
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

    .appointment-form {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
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
            <li><a href="appointments.php" class="active">My Appointments</a></li>
            <li><a href="prescriptions.php">Prescriptions</a></li>
            <li><a href="medicines.php">Medicines</a></li>
            <li><a href="complaints.php">Complaints</a></li>
            <li><a href="profile.php">My Profile</a></li>
            <li><a href="../logout.php">Logout</a></li>
        </ul>

    </aside>

    <!-- MAIN CONTENT -->

    <main class="main-content">

        <div class="dashboard-header">
            <h1>My Appointments</h1>
            <p>Book and manage your doctor appointments.</p>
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

        <!-- BOOK APPOINTMENT FORM -->

        <div class="content-card">

            <h2>Book New Appointment</h2>

            <form method="POST" class="appointment-form">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                >

                <div class="form-group full">

                    <label>Select Doctor</label>

                    <select name="doctor_id" required>

                        <option value="">Choose a Doctor</option>

                        <?php while ($doctor = $doctors->fetch_assoc()) { ?>

                            <option
                                value="<?php echo (int)$doctor["id"]; ?>"
                                <?php echo ($selected_doctor === (int)$doctor["id"]) ? "selected" : ""; ?>
                            >
                                Dr. <?php echo htmlspecialchars($doctor["doctor_name"]); ?>
                                - <?php echo htmlspecialchars($doctor["specialization"]); ?>
                                (₹<?php echo number_format((float)$doctor["consultation_fee"], 2); ?>)
                            </option>

                        <?php } ?>

                    </select>

                </div>

                <div class="form-group">

                    <label>Appointment Date</label>

                    <input
                        type="date"
                        name="appointment_date"
                        min="<?php echo date("Y-m-d"); ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Appointment Time</label>

                    <input
                        type="time"
                        name="appointment_time"
                        required
                    >

                </div>

                <div class="form-group full">

                    <label>Reason for Appointment</label>

                    <textarea
                        name="reason"
                        placeholder="Briefly describe why you want to consult the doctor..."
                        required
                    ></textarea>

                </div>

                <div class="form-group full">

                    <button
                        type="submit"
                        name="book_appointment"
                        class="submit-btn"
                    >
                        Book Appointment
                    </button>

                </div>

            </form>

        </div>

        <!-- APPOINTMENT HISTORY -->

        <div class="content-card">

            <h2>Appointment History</h2>

            <div class="appointment-list">

                <?php if ($appointments->num_rows > 0) { ?>

                    <?php while ($appointment = $appointments->fetch_assoc()) { ?>

                        <div class="appointment-card">

                            <h3>
                                Dr. <?php echo htmlspecialchars($appointment["doctor_name"]); ?>
                            </h3>

                            <p>
                                <strong>Specialization:</strong>
                                <?php echo htmlspecialchars($appointment["specialization"]); ?>
                            </p>

                            <p>
                                <strong>Hospital:</strong>
                                <?php echo htmlspecialchars($appointment["hospital_name"] ?? "Independent"); ?>
                            </p>

                            <p>
                                <strong>Date:</strong>
                                <?php echo date("d M Y", strtotime($appointment["appointment_date"])); ?>
                            </p>

                            <p>
                                <strong>Time:</strong>
                                <?php echo date("h:i A", strtotime($appointment["appointment_time"])); ?>
                            </p>

                            <p>
                                <strong>Reason:</strong>
                                <?php echo htmlspecialchars($appointment["reason"]); ?>
                            </p>

                            <p>
                                <strong>Status:</strong>

                                <span class="status status-<?php echo htmlspecialchars($appointment["status"]); ?>">
                                    <?php echo htmlspecialchars($appointment["status"]); ?>
                                </span>

                            </p>

                            <?php if ($appointment["status"] === "pending") { ?>

                                <form method="POST">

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

                                    <button
                                        type="submit"
                                        name="cancel_appointment"
                                        class="cancel-btn"
                                        onclick="return confirm('Are you sure you want to cancel this appointment?')"
                                    >
                                        Cancel Appointment
                                    </button>

                                </form>

                            <?php } ?>

                        </div>

                    <?php } ?>

                <?php } else { ?>

                    <div class="empty-state">
                        <h3>No Appointments Yet</h3>
                        <p>Your booked appointments will appear here.</p>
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