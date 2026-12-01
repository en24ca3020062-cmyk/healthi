<?php
require_once "../includes/auth.php";
requireRole("admin");
require_once "../config/db.php";

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$message = "";
$error = "";

// Update complaint
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_complaint"])) {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $error = "Invalid request. Please try again.";
    } else {

        $complaint_id = (int)($_POST["complaint_id"] ?? 0);
        $admin_reply = trim($_POST["admin_reply"] ?? "");
        $status = $_POST["status"] ?? "";

        $allowed_statuses = [
            "pending",
            "in_progress",
            "resolved"
        ];

        if ($complaint_id <= 0 || !in_array($status, $allowed_statuses, true)) {
            $error = "Invalid complaint details.";
        } else {

            $stmt = $conn->prepare("
                UPDATE complaints
                SET admin_reply = ?, status = ?
                WHERE id = ?
            ");

            $stmt->bind_param(
                "ssi",
                $admin_reply,
                $status,
                $complaint_id
            );

            if ($stmt->execute()) {
                $message = "Complaint updated successfully!";
            } else {
                $error = "Unable to update complaint.";
            }

            $stmt->close();
        }
    }
}

// Search and filters
$search = trim($_GET["search"] ?? "");
$status_filter = $_GET["status"] ?? "";
$category_filter = trim($_GET["category"] ?? "");

$allowed_statuses = [
    "",
    "pending",
    "in_progress",
    "resolved"
];

if (!in_array($status_filter, $allowed_statuses, true)) {
    $status_filter = "";
}

// Statistics
$count_query = "
    SELECT
        COUNT(*) AS total,
        SUM(status = 'pending') AS pending,
        SUM(status = 'in_progress') AS in_progress,
        SUM(status = 'resolved') AS resolved
    FROM complaints
";

$count_result = $conn->query($count_query);
$counts = $count_result->fetch_assoc();

// Fetch categories for filter
$categories = [];

$category_result = $conn->query("
    SELECT DISTINCT category
    FROM complaints
    WHERE category IS NOT NULL AND category != ''
    ORDER BY category
");

while ($category_row = $category_result->fetch_assoc()) {
    $categories[] = $category_row["category"];
}

// Fetch complaints
$sql = "
    SELECT
        c.id,
        c.user_id,
        c.category,
        c.subject,
        c.message,
        c.admin_reply,
        c.status,
        c.created_at,
        u.name AS user_name,
        u.email AS user_email,
        u.role AS user_role
    FROM complaints c
    INNER JOIN users u ON c.user_id = u.id
    WHERE 1=1
";

$params = [];
$types = "";

if ($search !== "") {
    $sql .= "
        AND (
            CAST(c.id AS CHAR) LIKE ?
            OR c.subject LIKE ?
            OR c.message LIKE ?
            OR u.name LIKE ?
            OR u.email LIKE ?
        )
    ";

    $search_value = "%" . $search . "%";

    $params = array_merge($params, [
        $search_value,
        $search_value,
        $search_value,
        $search_value,
        $search_value
    ]);

    $types .= "sssss";
}

if ($status_filter !== "") {
    $sql .= " AND c.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if ($category_filter !== "") {
    $sql .= " AND c.category = ?";
    $params[] = $category_filter;
    $types .= "s";
}

$sql .= " ORDER BY c.created_at DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$complaints_result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Manage Complaints | Health.i Admin</title>

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        .admin-container {
            padding: 25px;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
        }

        .stat-card h3 {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
        }

        .stat-card p {
            font-size: 25px;
            font-weight: bold;
        }

        .filter-box,
        .table-container {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }

        .filter-form {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .filter-form input,
        .filter-form select {
            padding: 11px;
            border: 1px solid #ddd;
            border-radius: 6px;
            flex: 1;
            min-width: 170px;
        }

        .filter-form button {
            padding: 11px 20px;
            border: none;
            border-radius: 6px;
            background: #087f8c;
            color: white;
            cursor: pointer;
        }

        .table-container {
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
            background: #f5f7f8;
        }

        .status {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .pending {
            background: #fff3cd;
            color: #856404;
        }

        .in_progress {
            background: #cce5ff;
            color: #004085;
        }

        .resolved {
            background: #d4edda;
            color: #155724;
        }

        .reply-form {
            min-width: 220px;
        }

        .reply-form textarea {
            width: 100%;
            min-height: 75px;
            padding: 9px;
            border: 1px solid #ddd;
            border-radius: 5px;
            resize: vertical;
            margin-bottom: 8px;
        }

        .reply-form select {
            width: 100%;
            padding: 8px;
            margin-bottom: 8px;
            border: 1px solid #ddd;
            border-radius: 5px;
        }

        .reply-form button {
            padding: 9px 14px;
            background: #087f8c;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }

        .alert {
            padding: 12px;
            margin-bottom: 15px;
            border-radius: 6px;
        }

        .success {
            background: #d4edda;
            color: #155724;
        }

        .danger {
            background: #f8d7da;
            color: #721c24;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 15px;
            text-decoration: none;
        }

        .message-text {
            max-width: 250px;
            white-space: normal;
            overflow-wrap: anywhere;
        }
    </style>
</head>

<body>

<div class="admin-container">

    <a href="dashboard.php" class="back-link">
        ← Back to Dashboard
    </a>

    <div class="page-heading">
        <h1>Manage Complaints</h1>
        <p>Review user complaints and provide administrative replies.</p>
    </div>

    <?php if ($message): ?>
        <div class="alert success">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert danger">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <!-- Statistics -->

    <div class="stats-grid">

        <div class="stat-card">
            <h3>Total Complaints</h3>
            <p><?= (int)$counts["total"] ?></p>
        </div>

        <div class="stat-card">
            <h3>Pending</h3>
            <p><?= (int)$counts["pending"] ?></p>
        </div>

        <div class="stat-card">
            <h3>In Progress</h3>
            <p><?= (int)$counts["in_progress"] ?></p>
        </div>

        <div class="stat-card">
            <h3>Resolved</h3>
            <p><?= (int)$counts["resolved"] ?></p>
        </div>

    </div>

    <!-- Search and Filters -->

    <div class="filter-box">

        <form method="GET" class="filter-form">

            <input
                type="text"
                name="search"
                placeholder="Search complaint, subject or user..."
                value="<?= htmlspecialchars($search) ?>"
            >

            <select name="category">

                <option value="">All Categories</option>

                <?php foreach ($categories as $category): ?>

                    <option
                        value="<?= htmlspecialchars($category) ?>"
                        <?= $category_filter === $category ? "selected" : "" ?>
                    >
                        <?= htmlspecialchars($category) ?>
                    </option>

                <?php endforeach; ?>

            </select>

            <select name="status">

                <option value="">All Statuses</option>

                <option value="pending"
                    <?= $status_filter === "pending" ? "selected" : "" ?>>
                    Pending
                </option>

                <option value="in_progress"
                    <?= $status_filter === "in_progress" ? "selected" : "" ?>>
                    In Progress
                </option>

                <option value="resolved"
                    <?= $status_filter === "resolved" ? "selected" : "" ?>>
                    Resolved
                </option>

            </select>

            <button type="submit">Search</button>

            <a href="complaints.php">Reset</a>

        </form>

    </div>

    <!-- Complaints Table -->

    <div class="table-container">

        <h2>All Complaints</h2>

        <br>

        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>User Details</th>
                    <th>Category</th>
                    <th>Subject</th>
                    <th>Complaint</th>
                    <th>Current Status</th>
                    <th>Date</th>
                    <th>Admin Reply & Update</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($complaints_result->num_rows > 0): ?>

                <?php while ($complaint = $complaints_result->fetch_assoc()): ?>

                    <tr>

                        <td>
                            #<?= (int)$complaint["id"] ?>
                        </td>

                        <td>
                            <strong>
                                <?= htmlspecialchars($complaint["user_name"]) ?>
                            </strong>
                            <br>

                            <small>
                                <?= htmlspecialchars($complaint["user_email"]) ?>
                            </small>
                            <br>

                            <small>
                                Role: <?= htmlspecialchars($complaint["user_role"]) ?>
                            </small>
                        </td>

                        <td>
                            <?= htmlspecialchars($complaint["category"]) ?>
                        </td>

                        <td>
                            <?= htmlspecialchars($complaint["subject"]) ?>
                        </td>

                        <td>
                            <div class="message-text">
                                <?= nl2br(htmlspecialchars($complaint["message"])) ?>
                            </div>
                        </td>

                        <td>
                            <span class="status <?= htmlspecialchars($complaint["status"]) ?>">
                                <?= htmlspecialchars(str_replace("_", " ", $complaint["status"])) ?>
                            </span>
                        </td>

                        <td>
                            <?= htmlspecialchars($complaint["created_at"]) ?>
                        </td>

                        <td>

                            <form method="POST" class="reply-form">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= htmlspecialchars($_SESSION["csrf_token"]) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="complaint_id"
                                    value="<?= (int)$complaint["id"] ?>"
                                >

                                <textarea
                                    name="admin_reply"
                                    placeholder="Write your reply..."
                                ><?= htmlspecialchars($complaint["admin_reply"] ?? "") ?></textarea>

                                <select name="status">

                                    <option value="pending"
                                        <?= $complaint["status"] === "pending" ? "selected" : "" ?>>
                                        Pending
                                    </option>

                                    <option value="in_progress"
                                        <?= $complaint["status"] === "in_progress" ? "selected" : "" ?>>
                                        In Progress
                                    </option>

                                    <option value="resolved"
                                        <?= $complaint["status"] === "resolved" ? "selected" : "" ?>>
                                        Resolved
                                    </option>

                                </select>

                                <button
                                    type="submit"
                                    name="update_complaint"
                                >
                                    Save Reply
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="8" style="text-align:center;">
                        No complaints found.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

</body>
</html>

<?php
$stmt->close();
$conn->close();
?>