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


// ADD SCHEDULE
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_schedule"])) {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {

        $error = "Invalid request. Please refresh the page.";

    } elseif (!$doctor || $doctor["status"] !== "approved") {

        $error = "Your doctor profile must be approved before adding a schedule.";

    } else {

        $day = $_POST["day_of_week"] ?? "";
        $start_time = $_POST["start_time"] ?? "";
        $end_time = $_POST["end_time"] ?? "";
        $duration = (int)($_POST["consultation_duration"] ?? 0);
        $max_patients = (int)($_POST["max_patients"] ?? 0);

        $valid_days = [
            "Monday",
            "Tuesday",
            "Wednesday",
            "Thursday",
            "Friday",
            "Saturday",
            "Sunday"
        ];

        // VALIDATION
        if (
            !in_array($day, $valid_days, true) ||
            !preg_match('/^\d{2}:\d{2}$/', $start_time) ||
            !preg_match('/^\d{2}:\d{2}$/', $end_time) ||
            $start_time >= $end_time ||
            !in_array($duration, [10, 15, 20, 30, 45, 60], true) ||
            $max_patients < 1 ||
            $max_patients > 100
        ) {

            $error = "Please enter valid schedule details.";

        } else {

            // CHECK DUPLICATE DAY
            $checkStmt = $conn->prepare("
                SELECT id
                FROM doctor_schedules
                WHERE doctor_id = ?
                AND day_of_week = ?
                LIMIT 1
            ");

            $checkStmt->bind_param("is", $doctor_id, $day);
            $checkStmt->execute();

            $existingSchedule = $checkStmt->get_result()->fetch_assoc();

            $checkStmt->close();

            if ($existingSchedule) {

                $error = "A schedule for this day already exists. You can activate or deactivate the existing schedule.";

            } else {

                $insertStmt = $conn->prepare("
                    INSERT INTO doctor_schedules
                    (
                        doctor_id,
                        day_of_week,
                        start_time,
                        end_time,
                        consultation_duration,
                        max_patients,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?, ?, 'active')
                ");

                $insertStmt->bind_param(
                    "isssii",
                    $doctor_id,
                    $day,
                    $start_time,
                    $end_time,
                    $duration,
                    $max_patients
                );

                if ($insertStmt->execute()) {

                    $message = "Your schedule has been added successfully!";

                } else {

                    $error = "Unable to add schedule: " . $insertStmt->error;

                }

                $insertStmt->close();
            }
        }
    }
}


// TOGGLE SCHEDULE STATUS
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["toggle_schedule"])) {

    if (!hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"] ?? "")) {

        $error = "Invalid request. Please refresh the page.";

    } elseif (!$doctor || $doctor["status"] !== "approved") {

        $error = "Your doctor profile must be approved to manage schedules.";

    } else {

        $schedule_id = (int)($_POST["schedule_id"] ?? 0);

        $checkStmt = $conn->prepare("
            SELECT id, status
            FROM doctor_schedules
            WHERE id = ?
            AND doctor_id = ?
            LIMIT 1
        ");

        $checkStmt->bind_param(
            "ii",
            $schedule_id,
            $doctor_id
        );

        $checkStmt->execute();

        $existingSchedule = $checkStmt->get_result()->fetch_assoc();

        $checkStmt->close();

        if (!$existingSchedule) {

            $error = "Schedule not found.";

        } else {

            $new_status = (
                $existingSchedule["status"] === "active"
            ) ? "inactive" : "active";

            $updateStmt = $conn->prepare("
                UPDATE doctor_schedules
                SET status = ?
                WHERE id = ?
                AND doctor_id = ?
            ");

            $updateStmt->bind_param(
                "sii",
                $new_status,
                $schedule_id,
                $doctor_id
            );

            if ($updateStmt->execute()) {

                $message = "Schedule status updated successfully!";

            } else {

                $error = "Unable to update schedule.";

            }

            $updateStmt->close();
        }
    }
}


// FETCH SCHEDULES
$schedules = null;

$stats = [
    "total" => 0,
    "active" => 0,
    "inactive" => 0
];

if ($doctor_id > 0) {

    $scheduleStmt = $conn->prepare("
        SELECT
            id,
            day_of_week,
            start_time,
            end_time,
            consultation_duration,
            max_patients,
            status
        FROM doctor_schedules
        WHERE doctor_id = ?
        ORDER BY
            FIELD(
                day_of_week,
                'Monday',
                'Tuesday',
                'Wednesday',
                'Thursday',
                'Friday',
                'Saturday',
                'Sunday'
            )
    ");

    $scheduleStmt->bind_param("i", $doctor_id);
    $scheduleStmt->execute();

    $schedules = $scheduleStmt->get_result();


    // SCHEDULE STATISTICS
    $statsStmt = $conn->prepare("
        SELECT
            COUNT(*) AS total,
            COALESCE(SUM(status = 'active'), 0) AS active,
            COALESCE(SUM(status = 'inactive'), 0) AS inactive
        FROM doctor_schedules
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

<title>My Schedule | Health.i</title>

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

/* WARNING */

.warning-box {
    background: #fff3cd;
    color: #856404;
    padding: 18px;
    border-radius: 9px;
    margin-bottom: 22px;
    line-height: 1.6;
}

/* STATISTICS */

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

.stat-icon {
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

.schedule-form {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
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
.form-group select {
    padding: 13px;
    border: 1px solid #dce3ec;
    border-radius: 8px;
    outline: none;
    background: white;
    font-size: 14px;
}

.form-group input:focus,
.form-group select:focus {
    border-color: #20b99a;
    box-shadow: 0 0 0 3px rgba(32,185,154,0.1);
}

.form-note {
    color: #8290a2;
    font-size: 11px;
    margin-top: 7px;
}

.submit-btn {
    background: #20b99a;
    color: white;
    border: none;
    padding: 14px 22px;
    border-radius: 8px;
    font-weight: bold;
    cursor: pointer;
    font-size: 14px;
    width: fit-content;
}

.submit-btn:hover {
    background: #15977d;
}

/* TABLE */

.table-container {
    width: 100%;
    overflow-x: auto;
}

.schedule-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 700px;
}

.schedule-table th {
    background: #f1f5f9;
    color: #34465c;
    padding: 15px;
    text-align: left;
    font-size: 12px;
}

.schedule-table td {
    padding: 15px;
    border-bottom: 1px solid #edf0f4;
    color: #64748b;
    font-size: 13px;
}

.schedule-table tr:hover {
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

.active {
    background: #dff8ed;
    color: #13734e;
}

.inactive {
    background: #ffe5e5;
    color: #b42323;
}

/* TOGGLE BUTTON */

.toggle-btn {
    padding: 9px 13px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
}

.deactivate-btn {
    background: #ffe5e5;
    color: #b42323;
}

.activate-btn {
    background: #dff8ed;
    color: #13734e;
}

.toggle-btn:hover {
    opacity: 0.8;
}

/* EMPTY STATE */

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

    .schedule-form {
        grid-template-columns: 1fr;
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
                <a href="appointments.php">
                    My Appointments
                </a>
            </li>

            <li>
                <a href="schedule.php" class="active">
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

            <h1>My Schedule</h1>

            <p>
                Manage your weekly consultation timings and availability.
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

                Please contact the administrator to create your doctor profile.

            </div>

        <?php } elseif ($doctor["status"] !== "approved") { ?>

            <div class="warning-box">

                Your doctor profile is currently
                <strong>
                    <?php echo htmlspecialchars($doctor["status"]); ?>
                </strong>.

                You can view your existing schedule, but you cannot add or modify
                schedules until your profile is approved.

            </div>

        <?php } ?>


        <!-- STATISTICS -->

        <div class="stats-grid">

            <div class="stat-card">

                <div class="stat-icon">📅</div>

                <h3>Total Schedules</h3>

                <h2>
                    <?php echo (int)$stats["total"]; ?>
                </h2>

            </div>

            <div class="stat-card">

                <div class="stat-icon">✅</div>

                <h3>Active Schedules</h3>

                <h2>
                    <?php echo (int)$stats["active"]; ?>
                </h2>

            </div>

            <div class="stat-card">

                <div class="stat-icon">⏸️</div>

                <h3>Inactive Schedules</h3>

                <h2>
                    <?php echo (int)$stats["inactive"]; ?>
                </h2>

            </div>

        </div>


        <!-- ADD SCHEDULE FORM -->

        <?php if ($doctor && $doctor["status"] === "approved") { ?>

            <div class="content-card">

                <h2>Add Weekly Schedule</h2>

                <form method="POST" class="schedule-form">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                    >

                    <div class="form-group">

                        <label>Select Day</label>

                        <select name="day_of_week" required>

                            <option value="">Choose Day</option>

                            <option value="Monday">Monday</option>
                            <option value="Tuesday">Tuesday</option>
                            <option value="Wednesday">Wednesday</option>
                            <option value="Thursday">Thursday</option>
                            <option value="Friday">Friday</option>
                            <option value="Saturday">Saturday</option>
                            <option value="Sunday">Sunday</option>

                        </select>

                    </div>


                    <div class="form-group">

                        <label>Start Time</label>

                        <input
                            type="time"
                            name="start_time"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>End Time</label>

                        <input
                            type="time"
                            name="end_time"
                            required
                        >

                    </div>


                    <div class="form-group">

                        <label>Consultation Duration</label>

                        <select name="consultation_duration" required>

                            <option value="">Select Duration</option>

                            <option value="10">10 Minutes</option>
                            <option value="15">15 Minutes</option>
                            <option value="20">20 Minutes</option>
                            <option value="30">30 Minutes</option>
                            <option value="45">45 Minutes</option>
                            <option value="60">60 Minutes</option>

                        </select>

                    </div>


                    <div class="form-group">

                        <label>Maximum Patients</label>

                        <input
                            type="number"
                            name="max_patients"
                            min="1"
                            max="100"
                            placeholder="Example: 20"
                            required
                        >

                        <span class="form-note">
                            Maximum patients allowed for this day.
                        </span>

                    </div>


                    <div class="form-group" style="justify-content:end;">

                        <button
                            type="submit"
                            name="add_schedule"
                            class="submit-btn"
                        >
                            + Add Schedule
                        </button>

                    </div>

                </form>

            </div>

        <?php } ?>


        <!-- WEEKLY SCHEDULE TABLE -->

        <div class="content-card">

            <h2>My Weekly Schedule</h2>

            <?php if ($schedules && $schedules->num_rows > 0) { ?>

                <div class="table-container">

                    <table class="schedule-table">

                        <thead>

                            <tr>

                                <th>Day</th>

                                <th>Start Time</th>

                                <th>End Time</th>

                                <th>Duration</th>

                                <th>Max Patients</th>

                                <th>Status</th>

                                <th>Action</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php while ($schedule = $schedules->fetch_assoc()) { ?>

                                <tr>

                                    <td>
                                        <strong>
                                            <?php echo htmlspecialchars($schedule["day_of_week"]); ?>
                                        </strong>
                                    </td>

                                    <td>

                                        <?php
                                        echo date(
                                            "h:i A",
                                            strtotime($schedule["start_time"])
                                        );
                                        ?>

                                    </td>

                                    <td>

                                        <?php
                                        echo date(
                                            "h:i A",
                                            strtotime($schedule["end_time"])
                                        );
                                        ?>

                                    </td>

                                    <td>
                                        <?php echo (int)$schedule["consultation_duration"]; ?> minutes
                                    </td>

                                    <td>
                                        <?php echo (int)$schedule["max_patients"]; ?>
                                    </td>

                                    <td>

                                        <span class="status <?php echo htmlspecialchars($schedule["status"]); ?>">

                                            <?php echo htmlspecialchars($schedule["status"]); ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?php if ($doctor && $doctor["status"] === "approved") { ?>

                                            <form method="POST">

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="schedule_id"
                                                    value="<?php echo (int)$schedule["id"]; ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    name="toggle_schedule"
                                                    class="toggle-btn <?php echo $schedule["status"] === "active" ? "deactivate-btn" : "activate-btn"; ?>"
                                                >

                                                    <?php
                                                    echo $schedule["status"] === "active"
                                                        ? "Deactivate"
                                                        : "Activate";
                                                    ?>

                                                </button>

                                            </form>

                                        <?php } else { ?>

                                            Not Available

                                        <?php } ?>

                                    </td>

                                </tr>

                            <?php } ?>

                        </tbody>

                    </table>

                </div>

            <?php } else { ?>

                <div class="empty-state">

                    <h3>No Schedule Added</h3>

                    <p>
                        Add your weekly consultation schedule using the form above.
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