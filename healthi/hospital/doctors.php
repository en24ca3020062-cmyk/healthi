<?php

require_once "../includes/auth.php";
requireRole("hospital");

require_once "../config/db.php";

$hospital_user_id = (int)$_SESSION["user_id"];

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// Hospital profile fetch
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
    die("Hospital profile not found. Please create your hospital profile first.");
}

$hospital_id = (int)$hospital["id"];

$message = "";
$message_type = "success";

// CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

// =====================================
// ADD EXISTING DOCTOR
// =====================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $message = "Invalid request. Please try again.";
        $message_type = "error";

    } else {

        $doctor_email = trim($_POST["doctor_email"] ?? "");
        $specialization = trim($_POST["specialization"] ?? "");
        $qualification = trim($_POST["qualification"] ?? "");
        $experience = filter_var(
            $_POST["experience"] ?? null,
            FILTER_VALIDATE_INT
        );
        $fee = filter_var(
            $_POST["consultation_fee"] ?? null,
            FILTER_VALIDATE_FLOAT
        );

        if (
            !filter_var($doctor_email, FILTER_VALIDATE_EMAIL) ||
            $specialization === "" ||
            $qualification === "" ||
            $experience === false ||
            $experience < 0 ||
            $fee === false ||
            $fee < 0
        ) {
            $message = "Please enter valid doctor details.";
            $message_type = "error";

        } else {

            // Check doctor user account
            $stmt = $conn->prepare("
                SELECT id
                FROM users
                WHERE email = ?
                AND role = 'doctor'
                AND status = 'active'
                LIMIT 1
            ");

            $stmt->bind_param("s", $doctor_email);
            $stmt->execute();

            $doctor_user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$doctor_user) {

                $message = "No active doctor account found with this email.";
                $message_type = "error";

            } else {

                $doctor_user_id = (int)$doctor_user["id"];

                // Check if doctor already has a profile
                $stmt = $conn->prepare("
                    SELECT id
                    FROM doctors
                    WHERE user_id = ?
                    LIMIT 1
                ");

                $stmt->bind_param("i", $doctor_user_id);
                $stmt->execute();

                $existing_doctor = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($existing_doctor) {

                    $message = "This doctor already has a doctor profile.";
                    $message_type = "error";

                } else {

                    // New doctor profile starts pending
                    $stmt = $conn->prepare("
                        INSERT INTO doctors
                        (
                            user_id,
                            hospital_id,
                            specialization,
                            qualification,
                            experience,
                            consultation_fee,
                            status
                        )
                        VALUES (?, ?, ?, ?, ?, ?, 'pending')
                    ");

                    $stmt->bind_param(
                        "iissid",
                        $doctor_user_id,
                        $hospital_id,
                        $specialization,
                        $qualification,
                        $experience,
                        $fee
                    );

                    if ($stmt->execute()) {

                        $message = "Doctor linked successfully. Profile is pending approval.";

                    } else {

                        $message = "Unable to add doctor. Please try again.";
                        $message_type = "error";
                    }

                    $stmt->close();
                }
            }
        }
    }
}

// =====================================
// FETCH HOSPITAL DOCTORS
// =====================================

$stmt = $conn->prepare("
    SELECT
        d.id,
        d.specialization,
        d.qualification,
        d.experience,
        d.consultation_fee,
        d.status,
        u.name,
        u.email,
        u.phone

    FROM doctors d

    JOIN users u ON d.user_id = u.id

    WHERE d.hospital_id = ?

    ORDER BY d.id DESC
");

$stmt->bind_param("i", $hospital_id);
$stmt->execute();

$doctors = $stmt->get_result();

$doctor_list = [];

while ($row = $doctors->fetch_assoc()) {
    $doctor_list[] = $row;
}

$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manage Doctors | Health.i</title>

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
    text-decoration: none;
    background: #087f8c;
    color: white;
    padding: 11px 18px;
    border-radius: 7px;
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
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    margin-bottom: 8px;
    font-weight: 600;
}

.form-group input {
    padding: 12px;
    border: 1px solid #ddd;
    border-radius: 7px;
    font-size: 15px;
}

.submit-btn {
    margin-top: 20px;
    padding: 12px 22px;
    border: none;
    border-radius: 7px;
    background: #087f8c;
    color: white;
    cursor: pointer;
    font-size: 15px;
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
    padding: 14px;
    text-align: left;
    border-bottom: 1px solid #eee;
    white-space: nowrap;
}

th {
    background: #f3f7f9;
}

.status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 12px;
    background: #fff3cd;
    color: #856404;
}

.status.approved {
    background: #d4edda;
    color: #155724;
}

.status.rejected {
    background: #f8d7da;
    color: #721c24;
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
}

</style>

</head>

<body>

<div class="container">

    <!-- HEADER -->

    <div class="page-header">

        <div>
            <h1>Manage Doctors</h1>

            <p>
                <?php echo e($hospital["hospital_name"]); ?>
            </p>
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


    <!-- ADD DOCTOR -->

    <div class="box">

        <h2>Link Existing Doctor</h2>

        <p>
            Enter the email address of a doctor who has already registered on Health.i.
        </p>

        <br>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo e($_SESSION["csrf_token"]); ?>"
            >

            <div class="form-grid">

                <div class="form-group">

                    <label>Doctor Email</label>

                    <input
                        type="email"
                        name="doctor_email"
                        placeholder="doctor@example.com"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Specialization</label>

                    <input
                        type="text"
                        name="specialization"
                        placeholder="Example: Cardiology"
                        maxlength="100"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Qualification</label>

                    <input
                        type="text"
                        name="qualification"
                        placeholder="Example: MBBS, MD"
                        maxlength="150"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Experience (Years)</label>

                    <input
                        type="number"
                        name="experience"
                        min="0"
                        max="100"
                        required
                    >

                </div>


                <div class="form-group">

                    <label>Consultation Fee (₹)</label>

                    <input
                        type="number"
                        name="consultation_fee"
                        min="0"
                        step="0.01"
                        required
                    >

                </div>

            </div>

            <button type="submit" class="submit-btn">
                Add Doctor
            </button>

        </form>

    </div>


    <!-- DOCTOR LIST -->

    <div class="box">

        <h2>Registered Doctors</h2>

        <p>
            Total Doctors: <?php echo count($doctor_list); ?>
        </p>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Specialization</th>
                        <th>Qualification</th>
                        <th>Experience</th>
                        <th>Fee</th>
                        <th>Status</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (count($doctor_list) > 0): ?>

                    <?php foreach ($doctor_list as $doctor): ?>

                        <tr>

                            <td>
                                #<?php echo (int)$doctor["id"]; ?>
                            </td>

                            <td>
                                <?php echo e($doctor["name"]); ?>
                            </td>

                            <td>
                                <?php echo e($doctor["email"]); ?>
                            </td>

                            <td>
                                <?php echo e($doctor["specialization"]); ?>
                            </td>

                            <td>
                                <?php echo e($doctor["qualification"]); ?>
                            </td>

                            <td>
                                <?php echo (int)$doctor["experience"]; ?> years
                            </td>

                            <td>
                                ₹<?php echo number_format(
                                    (float)$doctor["consultation_fee"],
                                    2
                                ); ?>
                            </td>

                            <td>

                                <span class="status <?php echo e($doctor["status"]); ?>">

                                    <?php echo e(ucfirst($doctor["status"])); ?>

                                </span>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8" class="empty">
                            No doctors registered with this hospital yet.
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