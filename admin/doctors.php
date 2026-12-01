<?php
require_once "../includes/auth.php";
requireRole("admin");

require_once "../config/db.php";

// CSRF token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$messageType = "";

// Handle doctor approval/rejection
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid request. Please refresh the page.");
    }

    $doctor_id = (int)($_POST["doctor_id"] ?? 0);
    $action = $_POST["action"] ?? "";

    if ($doctor_id <= 0) {
        $message = "Invalid doctor selected.";
        $messageType = "error";
    } else {

        if ($action === "approve") {
            $new_status = "approved";
            $user_status = "active";
        } elseif ($action === "reject") {
            $new_status = "rejected";
            $user_status = "pending";
        } elseif ($action === "pending") {
            $new_status = "pending";
            $user_status = "pending";
        } else {
            $new_status = "";
            $user_status = "";
        }

        if ($new_status !== "") {

            // Update doctor profile
            $stmt = $conn->prepare("
                UPDATE doctors
                SET status = ?
                WHERE id = ?
            ");

            $stmt->bind_param("si", $new_status, $doctor_id);

            if ($stmt->execute() && $stmt->affected_rows > 0) {

                // Update linked doctor account
                $userStmt = $conn->prepare("
                    UPDATE users u
                    JOIN doctors d ON d.user_id = u.id
                    SET u.status = ?
                    WHERE d.id = ?
                    AND u.role = 'doctor'
                ");

                $userStmt->bind_param("si", $user_status, $doctor_id);
                $userStmt->execute();
                $userStmt->close();

                $message = "Doctor status updated successfully!";
                $messageType = "success";

            } else {
                $message = "Doctor not found or status unchanged.";
                $messageType = "error";
            }

            $stmt->close();

        } else {
            $message = "Invalid action.";
            $messageType = "error";
        }
    }
}

// Search and filters
$search = trim($_GET["search"] ?? "");
$status = $_GET["status"] ?? "";

$allowed_statuses = [
    "pending",
    "approved",
    "rejected"
];

$where = ["1=1"];
$params = [];
$types = "";

if ($search !== "") {

    $where[] = "
        (
            u.name LIKE ?
            OR u.email LIKE ?
            OR d.specialization LIKE ?
            OR d.qualification LIKE ?
            OR h.hospital_name LIKE ?
        )
    ";

    $searchTerm = "%" . $search . "%";

    for ($i = 0; $i < 5; $i++) {
        $params[] = $searchTerm;
    }

    $types .= "sssss";
}

if (in_array($status, $allowed_statuses, true)) {
    $where[] = "d.status = ?";
    $params[] = $status;
    $types .= "s";
}

$whereSQL = implode(" AND ", $where);

// Fetch doctors
$sql = "
    SELECT
        d.id,
        d.user_id,
        d.hospital_id,
        d.specialization,
        d.qualification,
        d.experience,
        d.consultation_fee,
        d.status,
        u.name,
        u.email,
        u.phone,
        h.hospital_name
    FROM doctors d
    JOIN users u ON d.user_id = u.id
    LEFT JOIN hospitals h ON d.hospital_id = h.id
    WHERE $whereSQL
    ORDER BY d.id DESC
";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$doctors = $stmt->get_result();

// Dashboard counts
$total = $conn->query("
    SELECT COUNT(*) AS total FROM doctors
")->fetch_assoc()["total"];

$pending = $conn->query("
    SELECT COUNT(*) AS total
    FROM doctors WHERE status = 'pending'
")->fetch_assoc()["total"];

$approved = $conn->query("
    SELECT COUNT(*) AS total
    FROM doctors WHERE status = 'approved'
")->fetch_assoc()["total"];

$rejected = $conn->query("
    SELECT COUNT(*) AS total
    FROM doctors WHERE status = 'rejected'
")->fetch_assoc()["total"];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Doctors | Health.i</title>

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

        .container {
            padding: 25px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-header p {
            color: #64748b;
        }

        .back-btn {
            background: #2563eb;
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
        }

        .stat-card p {
            color: #64748b;
            margin: 0;
        }

        .stat-card h2 {
            font-size: 28px;
            margin: 12px 0 0;
        }

        .main-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .filter-form {
            display: grid;
            grid-template-columns: 2fr 1fr auto auto;
            gap: 10px;
            margin-bottom: 22px;
        }

        .filter-form input,
        .filter-form select {
            padding: 11px;
            border: 1px solid #ddd;
            border-radius: 7px;
            width: 100%;
        }

        .search-btn,
        .reset-btn {
            padding: 11px 18px;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            text-align: center;
            cursor: pointer;
        }

        .search-btn {
            background: #2563eb;
            color: white;
        }

        .reset-btn {
            background: #e2e8f0;
            color: #334155;
        }

        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 1100px;
            border-collapse: collapse;
        }

        th, td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee;
            vertical-align: top;
        }

        th {
            background: #f8fafc;
            color: #475569;
        }

        .badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            text-transform: capitalize;
        }

        .pending {
            background: #fef3c7;
            color: #92400e;
        }

        .approved {
            background: #dcfce7;
            color: #166534;
        }

        .rejected {
            background: #fee2e2;
            color: #991b1b;
        }

        .action-btn {
            border: none;
            padding: 8px 11px;
            border-radius: 5px;
            cursor: pointer;
            margin: 3px;
        }

        .approve-btn {
            background: #dcfce7;
            color: #166534;
        }

        .reject-btn {
            background: #fee2e2;
            color: #991b1b;
        }

        .pending-btn {
            background: #fef3c7;
            color: #92400e;
        }

        .message {
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .empty {
            text-align: center;
            padding: 25px;
            color: #64748b;
        }

        @media(max-width: 850px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .filter-form {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media(max-width: 500px) {
            .stats-grid,
            .filter-form {
                grid-template-columns: 1fr;
            }

            .container {
                padding: 15px;
            }
        }

    </style>

</head>

<body>

<div class="container">

    <!-- Header -->

    <div class="page-header">

        <div>
            <h1>Manage Doctors</h1>
            <p>Review doctor registrations and manage approvals.</p>
        </div>

        <a href="dashboard.php" class="back-btn">
            Back to Dashboard
        </a>

    </div>


    <!-- Message -->

    <?php if ($message !== ""): ?>

        <div class="message <?= $messageType ?>">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>


    <!-- Statistics -->

    <div class="stats-grid">

        <div class="stat-card">
            <p>Total Doctors</p>
            <h2><?= (int)$total ?></h2>
        </div>

        <div class="stat-card">
            <p>Pending Approval</p>
            <h2><?= (int)$pending ?></h2>
        </div>

        <div class="stat-card">
            <p>Approved Doctors</p>
            <h2><?= (int)$approved ?></h2>
        </div>

        <div class="stat-card">
            <p>Rejected Doctors</p>
            <h2><?= (int)$rejected ?></h2>
        </div>

    </div>


    <!-- Doctor List -->

    <div class="main-card">

        <h2>Registered Doctors</h2>

        <!-- Search and Filter -->

        <form method="GET" class="filter-form">

            <input
                type="text"
                name="search"
                placeholder="Search doctor, email, specialization or hospital..."
                value="<?= htmlspecialchars($search) ?>"
            >

            <select name="status">

                <option value="">All Status</option>

                <option value="pending"
                    <?= $status === "pending" ? "selected" : "" ?>>
                    Pending
                </option>

                <option value="approved"
                    <?= $status === "approved" ? "selected" : "" ?>>
                    Approved
                </option>

                <option value="rejected"
                    <?= $status === "rejected" ? "selected" : "" ?>>
                    Rejected
                </option>

            </select>

            <button type="submit" class="search-btn">
                Search
            </button>

            <a href="doctors.php" class="reset-btn">
                Reset
            </a>

        </form>


        <!-- Table -->

        <div class="table-responsive">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Doctor Details</th>
                        <th>Specialization</th>
                        <th>Qualification</th>
                        <th>Experience</th>
                        <th>Consultation Fee</th>
                        <th>Hospital</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                <?php if ($doctors->num_rows > 0): ?>

                    <?php while ($doctor = $doctors->fetch_assoc()): ?>

                        <tr>

                            <td>
                                <?= (int)$doctor["id"] ?>
                            </td>

                            <td>
                                <strong>
                                    <?= htmlspecialchars($doctor["name"]) ?>
                                </strong>
                                <br>

                                <?= htmlspecialchars($doctor["email"]) ?>
                                <br>

                                <?= htmlspecialchars($doctor["phone"] ?? "") ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($doctor["specialization"]) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($doctor["qualification"]) ?>
                            </td>

                            <td>
                                <?= (int)$doctor["experience"] ?> years
                            </td>

                            <td>
                                ₹<?= number_format((float)$doctor["consultation_fee"], 2) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($doctor["hospital_name"] ?? "Not Assigned") ?>
                            </td>

                            <td>
                                <span class="badge <?= htmlspecialchars($doctor["status"]) ?>">
                                    <?= htmlspecialchars($doctor["status"]) ?>
                                </span>
                            </td>

                            <td>

                                <?php if ($doctor["status"] !== "approved"): ?>

                                    <form method="POST">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                               name="doctor_id"
                                               value="<?= (int)$doctor["id"] ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="approve">

                                        <button type="submit"
                                                class="action-btn approve-btn">
                                            Approve
                                        </button>

                                    </form>

                                <?php endif; ?>


                                <?php if ($doctor["status"] !== "rejected"): ?>

                                    <form method="POST"
                                          onsubmit="return confirm('Reject this doctor registration?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                               name="doctor_id"
                                               value="<?= (int)$doctor["id"] ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="reject">

                                        <button type="submit"
                                                class="action-btn reject-btn">
                                            Reject
                                        </button>

                                    </form>

                                <?php endif; ?>


                                <?php if ($doctor["status"] !== "pending"): ?>

                                    <form method="POST">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                               name="doctor_id"
                                               value="<?= (int)$doctor["id"] ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="pending">

                                        <button type="submit"
                                                class="action-btn pending-btn">
                                            Set Pending
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="9" class="empty">
                            No doctors found.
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
$stmt->close();
$conn->close();
?>