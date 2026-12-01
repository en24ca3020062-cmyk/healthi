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

// Update user status
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        die("Invalid request. Please refresh the page.");
    }

    $action = $_POST["action"] ?? "";
    $user_id = (int)($_POST["user_id"] ?? 0);

    // Prevent admin from changing their own status
    if ($user_id === (int)$_SESSION["user_id"]) {
        $message = "You cannot change your own account status.";
        $messageType = "error";
    } elseif ($user_id <= 0) {
        $message = "Invalid user selected.";
        $messageType = "error";
    } else {

        // Activate user
        if ($action === "activate") {
            $new_status = "active";
        }

        // Deactivate user
        elseif ($action === "deactivate") {
            $new_status = "inactive";
        }

        // Block user
        elseif ($action === "block") {
            $new_status = "blocked";
        }

        // Unblock user
        elseif ($action === "unblock") {
            $new_status = "active";
        }

        else {
            $new_status = "";
        }

        if ($new_status !== "") {

            $stmt = $conn->prepare("
                UPDATE users
                SET status = ?
                WHERE id = ? AND role != 'admin'
            ");

            $stmt->bind_param("si", $new_status, $user_id);

            if ($stmt->execute() && $stmt->affected_rows > 0) {
                $message = "User status updated successfully!";
                $messageType = "success";
            } else {
                $message = "User not found or status is unchanged.";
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
$role = $_GET["role"] ?? "";
$status = $_GET["status"] ?? "";

$allowed_roles = [
    "patient",
    "doctor",
    "hospital",
    "medical_shop"
];

$allowed_statuses = [
    "active",
    "inactive",
    "pending",
    "blocked"
];

$where = ["role != 'admin'"];
$params = [];
$types = "";

// Search by name, email or phone
if ($search !== "") {
    $where[] = "(name LIKE ? OR email LIKE ? OR phone LIKE ?)";

    $searchTerm = "%" . $search . "%";

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;

    $types .= "sss";
}

// Filter by role
if (in_array($role, $allowed_roles, true)) {
    $where[] = "role = ?";
    $params[] = $role;
    $types .= "s";
}

// Filter by status
if (in_array($status, $allowed_statuses, true)) {
    $where[] = "status = ?";
    $params[] = $status;
    $types .= "s";
}

$whereSQL = implode(" AND ", $where);

// Fetch users
$sql = "
    SELECT id, name, email, phone, role, status, created_at
    FROM users
    WHERE $whereSQL
    ORDER BY id DESC
";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$users = $stmt->get_result();

// Count total non-admin users
$total_users = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role != 'admin'
")->fetch_assoc()["total"];

// Count active users
$active_users = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role != 'admin' AND status = 'active'
")->fetch_assoc()["total"];

// Count blocked users
$blocked_users = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role != 'admin' AND status = 'blocked'
")->fetch_assoc()["total"];

// Count inactive users
$inactive_users = $conn->query("
    SELECT COUNT(*) AS total
    FROM users
    WHERE role != 'admin' AND status = 'inactive'
")->fetch_assoc()["total"];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Users | Health.i</title>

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

        .users-container {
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

        .page-header h1 {
            margin-bottom: 5px;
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
            font-size: 27px;
            margin: 12px 0 0;
        }

        .users-card {
            background: white;
            padding: 22px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .filter-form {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto auto;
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
            border: none;
            padding: 11px 18px;
            border-radius: 7px;
            cursor: pointer;
            text-decoration: none;
            text-align: center;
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
            min-width: 850px;
            border-collapse: collapse;
        }

        th, td {
            padding: 13px;
            text-align: left;
            border-bottom: 1px solid #eee;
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

        .active {
            background: #dcfce7;
            color: #166534;
        }

        .inactive {
            background: #e2e8f0;
            color: #475569;
        }

        .blocked {
            background: #fee2e2;
            color: #991b1b;
        }

        .pending {
            background: #fef3c7;
            color: #92400e;
        }

        .role {
            background: #dbeafe;
            color: #1e40af;
        }

        .action-form {
            display: inline-block;
        }

        .action-btn {
            border: none;
            padding: 7px 10px;
            border-radius: 5px;
            cursor: pointer;
            margin: 2px;
        }

        .activate-btn {
            background: #dcfce7;
            color: #166534;
        }

        .deactivate-btn {
            background: #fef3c7;
            color: #92400e;
        }

        .block-btn {
            background: #fee2e2;
            color: #991b1b;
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

        @media(max-width: 950px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .filter-form {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media(max-width: 550px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }

            .filter-form {
                grid-template-columns: 1fr;
            }

            .users-container {
                padding: 15px;
            }
        }

    </style>

</head>

<body>

<div class="users-container">

    <!-- Header -->

    <div class="page-header">

        <div>
            <h1>Manage Users</h1>
            <p>View and manage registered Health.i users.</p>
        </div>

        <a href="dashboard.php" class="back-btn">
            Back to Dashboard
        </a>

    </div>


    <!-- Messages -->

    <?php if ($message !== ""): ?>

        <div class="message <?= $messageType ?>">
            <?= htmlspecialchars($message) ?>
        </div>

    <?php endif; ?>


    <!-- Statistics -->

    <div class="stats-grid">

        <div class="stat-card">
            <p>Total Users</p>
            <h2><?= (int)$total_users ?></h2>
        </div>

        <div class="stat-card">
            <p>Active Users</p>
            <h2><?= (int)$active_users ?></h2>
        </div>

        <div class="stat-card">
            <p>Inactive Users</p>
            <h2><?= (int)$inactive_users ?></h2>
        </div>

        <div class="stat-card">
            <p>Blocked Users</p>
            <h2><?= (int)$blocked_users ?></h2>
        </div>

    </div>


    <!-- Users Table -->

    <div class="users-card">

        <h2>Registered Users</h2>

        <!-- Search and Filters -->

        <form method="GET" class="filter-form">

            <input
                type="text"
                name="search"
                placeholder="Search name, email or phone..."
                value="<?= htmlspecialchars($search) ?>"
            >

            <select name="role">

                <option value="">All Roles</option>

                <option value="patient" <?= $role === "patient" ? "selected" : "" ?>>
                    Patient
                </option>

                <option value="doctor" <?= $role === "doctor" ? "selected" : "" ?>>
                    Doctor
                </option>

                <option value="hospital" <?= $role === "hospital" ? "selected" : "" ?>>
                    Hospital
                </option>

                <option value="medical_shop" <?= $role === "medical_shop" ? "selected" : "" ?>>
                    Medical Shop
                </option>

            </select>

            <select name="status">

                <option value="">All Status</option>

                <option value="active" <?= $status === "active" ? "selected" : "" ?>>
                    Active
                </option>

                <option value="inactive" <?= $status === "inactive" ? "selected" : "" ?>>
                    Inactive
                </option>

                <option value="pending" <?= $status === "pending" ? "selected" : "" ?>>
                    Pending
                </option>

                <option value="blocked" <?= $status === "blocked" ? "selected" : "" ?>>
                    Blocked
                </option>

            </select>

            <button type="submit" class="search-btn">
                Search
            </button>

            <a href="users.php" class="reset-btn">
                Reset
            </a>

        </form>


        <!-- Table -->

        <div class="table-responsive">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Registered</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                <?php if ($users->num_rows > 0): ?>

                    <?php while ($user = $users->fetch_assoc()): ?>

                        <tr>

                            <td><?= (int)$user["id"] ?></td>

                            <td>
                                <?= htmlspecialchars($user["name"]) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($user["email"]) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($user["phone"] ?? "") ?>
                            </td>

                            <td>
                                <span class="badge role">
                                    <?= htmlspecialchars($user["role"]) ?>
                                </span>
                            </td>

                            <td>
                                <span class="badge <?= htmlspecialchars($user["status"]) ?>">
                                    <?= htmlspecialchars($user["status"]) ?>
                                </span>
                            </td>

                            <td>
                                <?= htmlspecialchars($user["created_at"]) ?>
                            </td>

                            <td>

                                <?php if ($user["status"] === "active"): ?>

                                    <form method="POST" class="action-form">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                               name="user_id"
                                               value="<?= (int)$user["id"] ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="deactivate">

                                        <button class="action-btn deactivate-btn">
                                            Deactivate
                                        </button>

                                    </form>

                                    <form method="POST" class="action-form"
                                          onsubmit="return confirm('Block this user?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                               name="user_id"
                                               value="<?= (int)$user["id"] ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="block">

                                        <button class="action-btn block-btn">
                                            Block
                                        </button>

                                    </form>

                                <?php elseif ($user["status"] === "blocked"): ?>

                                    <form method="POST" class="action-form">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                               name="user_id"
                                               value="<?= (int)$user["id"] ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="unblock">

                                        <button class="action-btn activate-btn">
                                            Unblock
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <form method="POST" class="action-form">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>">

                                        <input type="hidden"
                                               name="user_id"
                                               value="<?= (int)$user["id"] ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="activate">

                                        <button class="action-btn activate-btn">
                                            Activate
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endwhile; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8" class="empty">
                            No users found.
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