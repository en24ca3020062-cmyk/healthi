<?php
require_once "../includes/auth.php";
requireRole("hospital");

require_once "../config/db.php";

// CSRF Token
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$messageType = "";

// Fetch hospital profile
$user_id = $_SESSION["user_id"];

$stmt = $conn->prepare("SELECT id, hospital_name FROM hospitals WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();

$hospital = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$hospital) {
    die("Hospital profile not found. Please contact administrator.");
}

$hospital_id = $hospital["id"];

// Handle form actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF verification
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid request. Please refresh the page.");
    }

    $action = $_POST["action"] ?? "";

    // ADD SERVICE
    if ($action === "add") {

        $service_name = trim($_POST["service_name"] ?? "");
        $department = trim($_POST["department"] ?? "");
        $description = trim($_POST["description"] ?? "");

        if ($service_name === "" || $department === "") {
            $message = "Service name and department are required.";
            $messageType = "error";
        } elseif (
            strlen($service_name) > 150 ||
            strlen($department) > 100
        ) {
            $message = "Service name or department is too long.";
            $messageType = "error";
        } else {

            $stmt = $conn->prepare("
                INSERT INTO hospital_services
                (hospital_id, service_name, department, description, status)
                VALUES (?, ?, ?, ?, 'active')
            ");

            $stmt->bind_param(
                "isss",
                $hospital_id,
                $service_name,
                $department,
                $description
            );

            if ($stmt->execute()) {
                $message = "Service added successfully!";
                $messageType = "success";
            } else {
                $message = "Unable to add service.";
                $messageType = "error";
            }

            $stmt->close();
        }
    }

    // TOGGLE SERVICE STATUS
    elseif ($action === "toggle") {

        $service_id = (int)($_POST["service_id"] ?? 0);

        $stmt = $conn->prepare("
            UPDATE hospital_services
            SET status = CASE
                WHEN status = 'active' THEN 'inactive'
                ELSE 'active'
            END
            WHERE id = ? AND hospital_id = ?
        ");

        $stmt->bind_param("ii", $service_id, $hospital_id);

        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $message = "Service status updated successfully!";
            $messageType = "success";
        } else {
            $message = "Service not found or status unchanged.";
            $messageType = "error";
        }

        $stmt->close();
    }

    // DELETE SERVICE
    elseif ($action === "delete") {

        $service_id = (int)($_POST["service_id"] ?? 0);

        $stmt = $conn->prepare("
            DELETE FROM hospital_services
            WHERE id = ? AND hospital_id = ?
        ");

        $stmt->bind_param("ii", $service_id, $hospital_id);

        if ($stmt->execute() && $stmt->affected_rows > 0) {
            $message = "Service deleted successfully!";
            $messageType = "success";
        } else {
            $message = "Service not found.";
            $messageType = "error";
        }

        $stmt->close();
    }
}

// Fetch services
$stmt = $conn->prepare("
    SELECT *
    FROM hospital_services
    WHERE hospital_id = ?
    ORDER BY id DESC
");

$stmt->bind_param("i", $hospital_id);
$stmt->execute();

$services = $stmt->get_result();

// Fetch counts
$stmt = $conn->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(status = 'active') AS active,
        SUM(status = 'inactive') AS inactive
    FROM hospital_services
    WHERE hospital_id = ?
");

$stmt->bind_param("i", $hospital_id);
$stmt->execute();

$counts = $stmt->get_result()->fetch_assoc();
$stmt->close();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Hospital Services | Health.i</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .services-container {
            padding: 25px;
        }

        .services-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .services-header h1 {
            margin-bottom: 5px;
        }

        .services-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .stat-card,
        .service-form-card,
        .service-list-card {
            background: #fff;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.07);
        }

        .stat-card h3 {
            font-size: 26px;
            margin: 8px 0;
        }

        .service-form-card {
            margin-bottom: 25px;
        }

        .service-form-card h2,
        .service-list-card h2 {
            margin-bottom: 18px;
        }

        .form-group {
            margin-bottom: 16px;
        }

        .form-group label {
            display: block;
            margin-bottom: 7px;
            font-weight: 600;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #ddd;
            border-radius: 7px;
            box-sizing: border-box;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 90px;
        }

        .primary-btn,
        .action-btn {
            border: none;
            padding: 10px 16px;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }

        .primary-btn {
            background: #2563eb;
            color: white;
        }

        .edit-btn {
            background: #e0f2fe;
            color: #075985;
        }

        .delete-btn {
            background: #fee2e2;
            color: #b91c1c;
        }

        .status-active {
            color: #15803d;
            background: #dcfce7;
            padding: 5px 10px;
            border-radius: 20px;
        }

        .status-inactive {
            color: #b91c1c;
            background: #fee2e2;
            padding: 5px 10px;
            border-radius: 20px;
        }

        .message {
            padding: 12px;
            margin-bottom: 18px;
            border-radius: 7px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .services-table {
            width: 100%;
            border-collapse: collapse;
        }

        .services-table th,
        .services-table td {
            padding: 13px;
            border-bottom: 1px solid #eee;
            text-align: left;
        }

        .services-table th {
            background: #f8fafc;
        }

        .action-buttons {
            display: flex;
            gap: 7px;
            flex-wrap: wrap;
        }

        @media(max-width: 700px) {
            .services-stats {
                grid-template-columns: 1fr;
            }

            .services-container {
                padding: 15px;
            }
        }
    </style>
</head>

<body>

<div class="services-container">

    <div class="services-header">
        <div>
            <h1>Hospital Services</h1>
            <p>
                Manage services offered by
                <strong>
                    <?= htmlspecialchars($hospital["hospital_name"]) ?>
                </strong>
            </p>
        </div>

        <a href="dashboard.php" class="primary-btn">
            Back to Dashboard
        </a>
    </div>

    <?php if ($message !== ""): ?>
        <div class="message <?= $messageType ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <!-- Statistics -->

    <div class="services-stats">

        <div class="stat-card">
            <p>Total Services</p>
            <h3><?= (int)($counts["total"] ?? 0) ?></h3>
        </div>

        <div class="stat-card">
            <p>Active Services</p>
            <h3><?= (int)($counts["active"] ?? 0) ?></h3>
        </div>

        <div class="stat-card">
            <p>Inactive Services</p>
            <h3><?= (int)($counts["inactive"] ?? 0) ?></h3>
        </div>

    </div>

    <!-- Add Service Form -->

    <div class="service-form-card">

        <h2>Add New Service</h2>

        <form method="POST">

            <input type="hidden" name="csrf_token"
                   value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

            <input type="hidden" name="action" value="add">

            <div class="form-group">
                <label>Service Name *</label>
                <input
                    type="text"
                    name="service_name"
                    placeholder="Example: Emergency Care"
                    maxlength="150"
                    required
                >
            </div>

            <div class="form-group">
                <label>Department *</label>
                <input
                    type="text"
                    name="department"
                    placeholder="Example: Emergency Department"
                    maxlength="100"
                    required
                >
            </div>

            <div class="form-group">
                <label>Description</label>
                <textarea
                    name="description"
                    placeholder="Enter service description..."
                ></textarea>
            </div>

            <button type="submit" class="primary-btn">
                Add Service
            </button>

        </form>

    </div>

    <!-- Services List -->

    <div class="service-list-card">

        <h2>All Hospital Services</h2>

        <div class="table-responsive">

            <table class="services-table">

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Service Name</th>
                        <th>Department</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if ($services->num_rows > 0): ?>

                    <?php while ($row = $services->fetch_assoc()): ?>

                        <tr>

                            <td><?= (int)$row["id"] ?></td>

                            <td>
                                <?= htmlspecialchars($row["service_name"]) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row["department"]) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($row["description"] ?? "") ?>
                            </td>

                            <td>

                                <?php if ($row["status"] === "active"): ?>

                                    <span class="status-active">
                                        Active
                                    </span>

                                <?php else: ?>

                                    <span class="status-inactive">
                                        Inactive
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <div class="action-buttons">

                                    <!-- Toggle Status -->

                                    <form method="POST">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="toggle">

                                        <input type="hidden"
                                               name="service_id"
                                               value="<?= (int)$row["id"] ?>">

                                        <button type="submit"
                                                class="action-btn edit-btn">

                                            <?= $row["status"] === "active"
                                                ? "Deactivate"
                                                : "Activate" ?>

                                        </button>

                                    </form>

                                    <!-- Delete Service -->

                                    <form method="POST"
                                          onsubmit="return confirm('Are you sure you want to delete this service?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="delete">

                                        <input type="hidden"
                                               name="service_id"
                                               value="<?= (int)$row["id"] ?>">

                                        <button type="submit"
                                                class="action-btn delete-btn">
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6" style="text-align:center;">
                            No services added yet.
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