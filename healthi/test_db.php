<?php

require_once "config/db.php";

echo "<h1>Health.i Database Connection</h1>";

echo "<p style='color:green; font-weight:bold;'>Database Connected Successfully!</p>";

echo "<p>Database Name: healthi_db</p>";

echo "<p>Server: localhost</p>";


require_once "config/db.php";

$sql = "SHOW TABLES";

$result = $conn->query($sql);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Health.i Database Tables</title>
</head>

<body>

    <h1>Health.i Database Tables</h1>

    <?php if ($result && $result->num_rows > 0): ?>

        <h3 style="color:green;">Tables Found Successfully!</h3>

        <ol>

            <?php while ($row = $result->fetch_array()): ?>

                <li>
                    <?php echo htmlspecialchars($row[0]); ?>
                </li>

            <?php endwhile; ?>

        </ol>

    <?php else: ?>

        <p style="color:red;">No tables found.</p>

    <?php endif; ?>

</body>
</html>

?>