<?php

require_once "../includes/auth.php";
requireRole("hospital");

require_once "../config/db.php";

$hospital_user_id = (int)$_SESSION["user_id"];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// =====================================
// CSRF TOKEN
// =====================================

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["csrf_token"];

$message = "";
$message_type = "success";

// =====================================
// FETCH HOSPITAL
// =====================================

$stmt = $conn->prepare("
    SELECT id, hospital_name
    FROM hospitals
    WHERE user_id = ?
    LIMIT 1
");

$stmt->bind_param("i", $hospital_user_id);
$stmt->execute();

$hospital = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$hospital) {
    die("Hospital profile not found.");
}

$hospital_id = (int)$hospital["id"];

// =====================================
// HANDLE FORM SUBMISSION
// =====================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($csrf_token, $_POST["csrf_token"])
    ) {
        $message = "Invalid request.";
        $message_type = "error";

    } else {

        $action = $_POST["action"] ?? "";

        // =====================================
        // ADD SCHEDULE
        // =====================================

        if ($action === "add") {

            $doctor_id = (int)($_POST["doctor_id"] ?? 0);
            $day = $_POST["day_of_week"] ?? "";
            $start = $_POST["start_time"] ?? "";
            $end = $_POST["end_time"] ?? "";
            $duration = filter_var(
                $_POST["consultation_duration"] ?? null,
                FILTER_VALIDATE_INT
            );
            $max_patients = filter_var(
                $_POST["max_patients"] ?? null,
                FILTER_VALIDATE_INT
            );

            $days = [
                "Monday", "Tuesday", "Wednesday",
                "Thursday", "Friday", "Saturday", "Sunday"
            ];

            $valid_start = is_string($start) &&
                preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start);

            $valid_end = is_string($end) &&
                preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end);

            if (
                $doctor_id <= 0 ||
                !in_array($day, $days, true) ||
                !$valid_start ||
                !$valid_end ||
                $start >= $end ||
                $duration === false ||
                $duration < 5 ||
                $duration > 240 ||
                $max_patients === false ||
                $max_patients < 1 ||
                $max_patients > 500
            ) {

                $message = "Please enter valid schedule details.";
                $message_type = "error";

            } else {

                // Verify doctor belongs to this hospital
                $check = $conn->prepare("
                    SELECT id
                    FROM doctors
                    WHERE id = ?
                    AND hospital_id = ?
                    AND status = 'approved'
                ");

                $check->bind_param(
                    "ii",
                    $doctor_id,
                    $hospital_id
                );

                $check->execute();

                $doctor_exists = $check->get_result()->fetch_assoc();

                $check->close();

                if (!$doctor_exists) {

                    $message = "Please select an approved doctor from your hospital.";
                    $message_type = "error";

                } else {

                    // Prevent duplicate active schedule for same day
                    $check = $conn->prepare("
                        SELECT id
                        FROM doctor_schedules
                        WHERE doctor_id = ?
                        AND day_of_week = ?
                        AND status = 'active'
                    ");

                    $check->bind_param("is", $doctor_id, $day);
                    $check->execute();

                    $duplicate = $check->get_result()->fetch_assoc();
                    $check->close();

                    if ($duplicate) {

                        $message = "An active schedule already exists for this doctor and day.";
                        $message_type = "error";

                    } else {

                        $stmt = $conn->prepare("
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

                        $stmt->bind_param(
                            "isssii",
                            $doctor_id,
                            $day,
                            $start,
                            $end,
                            $duration,
                            $max_patients
                        );

                        if ($stmt->execute()) {
                            $message = "Doctor schedule added successfully!";
                        } else {
                            $message = "Unable to add schedule.";
                            $message_type = "error";
                        }

                        $stmt->close();
                    }
                }
            }
        }

        // =====================================
        // CHANGE SCHEDULE STATUS
        // =====================================

        elseif ($action === "toggle") {

            $schedule_id = (int)($_POST["schedule_id"] ?? 0);

            $stmt = $conn->prepare("
                UPDATE doctor_schedules ds

                JOIN doctors d ON ds.doctor_id = d.id

                SET ds.status = CASE
                    WHEN ds.status = 'active' THEN 'inactive'
                    ELSE 'active'
                END

                WHERE ds.id = ?
                AND d.hospital_id = ?
                AND (
                    ds.status = 'active'
                    OR NOT EXISTS (
                        SELECT 1
                        FROM doctor_schedules other
                        WHERE other.doctor_id = ds.doctor_id
                        AND other.day_of_week = ds.day_of_week
                        AND other.status = 'active'
                        AND other.id <> ds.id
                    )
                )
            ");

            $stmt->bind_param(
                "ii",
                $schedule_id,
                $hospital_id
            );

            $stmt->execute();

            if ($stmt->affected_rows > 0) {
                $message = "Schedule status updated successfully!";
            } else {
                $message = "Unable to activate this schedule. Another active schedule may already exist.";
                $message_type = "error";
            }

            $stmt->close();
        }

    }
}

// =====================================
// FETCH APPROVED DOCTORS
// =====================================

$stmt = $conn->prepare("
    SELECT
        d.id,
        u.name,
        d.specialization

    FROM doctors d

    JOIN users u ON d.user_id = u.id

    WHERE d.hospital_id = ?
    AND d.status = 'approved'
    AND u.status = 'active'

    ORDER BY u.name
");

$stmt->bind_param("i", $hospital_id);
$stmt->execute();

$doctors_result = $stmt->get_result();

$doctor_list = [];

while ($row = $doctors_result->fetch_assoc()) {
    $doctor_list[] = $row;
}

$stmt->close();

// =====================================
// FETCH SCHEDULES
// =====================================

$stmt = $conn->prepare("
    SELECT
        ds.id,
        ds.day_of_week,
        ds.start_time,
        ds.end_time,
        ds.consultation_duration,
        ds.max_patients,
        ds.status,
        u.name AS doctor_name,
        d.specialization

    FROM doctor_schedules ds

    JOIN doctors d ON ds.doctor_id = d.id

    JOIN users u ON d.user_id = u.id

    WHERE d.hospital_id = ?

    ORDER BY
        FIELD(
            ds.day_of_week,
            'Monday',
            'Tuesday',
            'Wednesday',
            'Thursday',
            'Friday',
            'Saturday',
            'Sunday'
        ),
        u.name
");

$stmt->bind_param("i", $hospital_id);
$stmt->execute();

$schedules_result = $stmt->get_result();

$schedules = [];

while ($row = $schedules_result->fetch_assoc()) {
    $schedules[] = $row;
}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Doctor Schedules | Health.i</title>

<link rel="stylesheet" href="../assets/css/style.css">

<style>

body {
    background: #f5f8fa;
}

.container {
    max-width: 1200px;
    margin: 35px auto;
    padding: 20px;
}

.page-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 25px;
}

.back-btn {
    background: #087f8c;
    color: white;
    padding: 11px 18px;
    border-radius: 7px;
    text-decoration: none;
}

.box {
    background: white;
    padding: 25px;
    border-radius: 12px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.05);
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
    margin-top: 20px;
}

.form-group {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.form-group label {
    font-weight: 600;
}

.form-group input,
.form-group select {
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 7px;
}

.submit-btn {
    background: #087f8c;
    color: white;
    border: none;
    padding: 13px 20px;
    border-radius: 7px;
    cursor: pointer;
}

.message {
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.success {
    background: #d4edda;
    color: #155724;
}

.error {
    background: #f8d7da;
    color: #721c24;
}

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
}

th, td {
    padding: 13px;
    border-bottom: 1px solid #eee;
    text-align: left;
    white-space: nowrap;
}

th {
    background: #f5f8fa;
}

.badge {
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
}

.active {
    background: #d4edda;
    color: #155724;
}

.inactive {
    background: #f8d7da;
    color: #721c24;
}

.toggle-btn {
    padding: 8px 12px;
    border: none;
    border-radius: 5px;
    background: #ffc107;
    cursor: pointer;
}

.empty {
    text-align: center;
    padding: 30px;
    color: #777;
}

@media(max-width: 650px) {
    .form-grid {
        grid-template-columns: 1fr;
    }

    .box {
        padding: 15px;
    }
}

</style>

</head>

<body>

<div class="container">

    <!-- HEADER -->

    <div class="page-header">

        <div>
            <h1>Doctor Schedules</h1>
            <p><?php echo e($hospital["hospital_name"]); ?></p>
        </div>

        <a href="dashboard.php" class="back-btn">
            Back to Dashboard
        </a>

    </div>


    <!-- MESSAGE -->

    <?php if ($message !== ""): ?>

        <div class="message <?php echo e($message_type); ?>">
            <?php echo e($message); ?>
        </div>

    <?php endif; ?>


    <!-- ADD SCHEDULE -->

    <div class="box">

        <h2>Add Doctor Schedule</h2>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e($csrf_token); ?>"
            >

            <input
                type="hidden"
                name="action"
                value="add"
            >

            <div class="form-grid">

                <div class="form-group">

                    <label>Select Doctor</label>

                    <select name="doctor_id" required>

                        <option value="">Choose Doctor</option>

                        <?php foreach ($doctor_list as $doctor): ?>

                            <option value="<?php echo (int)$doctor["id"]; ?>">

                                <?php echo e($doctor["name"]); ?>
                                -
                                <?php echo e($doctor["specialization"]); ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>


                <div class="form-group">

                    <label>Day of Week</label>

                    <select name="day_of_week" required>

                        <option value="">Select Day</option>

                        <option>Monday</option>
                        <option>Tuesday</option>
                        <option>Wednesday</option>
                        <option>Thursday</option>
                        <option>Friday</option>
                        <option>Saturday</option>
                        <option>Sunday</option>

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

                    <label>Consultation Duration (Minutes)</label>

                    <input
                        type="number"
                        name="consultation_duration"
                        min="5"
                        max="240"
                        value="30"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Maximum Patients</label>

                    <input
                        type="number"
                        name="max_patients"
                        min="1"
                        max="500"
                        value="20"
                        required
                    >

                </div>

            </div>


            <br>

            <button
                type="submit"
                class="submit-btn"
                <?php echo count($doctor_list) === 0 ? "disabled" : ""; ?>
            >
                Add Schedule
            </button>

            <?php if (count($doctor_list) === 0): ?>

                <p>No approved doctors available. Approve a doctor first.</p>

            <?php endif; ?>

        </form>

    </div>


    <!-- SCHEDULE LIST -->

    <div class="box">

        <h2>All Doctor Schedules</h2>

        <p>Total Schedules: <?php echo count($schedules); ?></p>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Doctor</th>
                        <th>Specialization</th>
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

                <?php if (count($schedules) > 0): ?>

                    <?php foreach ($schedules as $schedule): ?>

                        <tr>

                            <td>#<?php echo (int)$schedule["id"]; ?></td>

                            <td><?php echo e($schedule["doctor_name"]); ?></td>

                            <td><?php echo e($schedule["specialization"]); ?></td>

                            <td><?php echo e($schedule["day_of_week"]); ?></td>

                            <td>
                                <?php echo date(
                                    "h:i A",
                                    strtotime($schedule["start_time"])
                                ); ?>
                            </td>

                            <td>
                                <?php echo date(
                                    "h:i A",
                                    strtotime($schedule["end_time"])
                                ); ?>
                            </td>

                            <td>
                                <?php echo (int)$schedule["consultation_duration"]; ?> min
                            </td>

                            <td>
                                <?php echo (int)$schedule["max_patients"]; ?>
                            </td>

                            <td>

                                <span class="badge <?php echo e($schedule["status"]); ?>">

                                    <?php echo e(ucfirst($schedule["status"])); ?>

                                </span>

                            </td>

                            <td>

                                <form method="POST">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo e($csrf_token); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="toggle"
                                    >

                                    <input
                                        type="hidden"
                                        name="schedule_id"
                                        value="<?php echo (int)$schedule["id"]; ?>"
                                    >

                                    <button type="submit" class="toggle-btn">

                                        <?php echo $schedule["status"] === "active"
                                            ? "Deactivate"
                                            : "Activate"; ?>

                                    </button>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="10" class="empty">
                            No doctor schedules available.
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