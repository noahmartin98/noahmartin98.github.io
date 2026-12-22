<?php
require 'databaseConnect.php';
require 'navbar.php';

$message = "";
$results = [];
$columns = [];
$queryText = $_POST['sql_query'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['passcode'] ?? '') !== 'madden98') {
        $message = "<p style='color:red;'><strong>Invalid passcode.</strong></p>";
    } elseif (trim($queryText) === '') {
        $message = "<p style='color:red;'><strong>Please enter a SQL query.</strong></p>";
    } else {
        try {
            $stmt = $conn->prepare($queryText);
            $stmt->execute();

            // Check if the query returned rows (e.g. SELECT, SHOW, DESCRIBE)
            if ($stmt->columnCount() > 0) {
                $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($results)) {
                    $columns = array_keys($results[0]);
                }
                $message = "<p style='color:green;'><strong>Success!</strong> Returned " . count($results) . " row(s).</p>";
            } else {
                // UPDATE, DELETE, INSERT, etc.
                $affected = $stmt->rowCount();
                $message = "<p style='color:green;'><strong>Success!</strong> Query executed. Rows affected: {$affected}.</p>";
            }
        } catch (PDOException $e) {
            $message = "<p style='color:red;'><strong>SQL Error:</strong> " . htmlspecialchars($e->getMessage()) . "</p>";
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <link rel="stylesheet" href="../mystyle.css">
    <title>SQL Runner</title>
</head>
<body>

<div class="flex-row" style="justify-content: space-between; max-width: 900px; margin-bottom: 12px;">
    <h1 style="margin: 0;">Run SQL Query</h1>
    <a href="/api/exportPlayers.php" style="background:#f1f8e9; border:1px solid #a5d6a7; color:#1b5e20; padding:8px 12px; border-radius:6px; font-weight:bold; text-decoration:none;">
        Export Season Players →
    </a>
</div>

<?php echo $message; ?>

<form method="post">
    <p>
        <label><strong>Passcode:</strong></label><br>
        <input type="password" name="passcode" value="<?php echo htmlspecialchars($_POST['passcode'] ?? ''); ?>" required>
    </p>

    <p class="margin-top-small">
        <label><strong>SQL Query:</strong></label><br>
        <textarea name="sql_query" rows="6" style="width: 100%; max-width: 900px; box-sizing: border-box; font-family: monospace;" placeholder="SELECT * FROM player ORDER BY Player_ID DESC LIMIT 10;" required><?php echo htmlspecialchars($queryText); ?></textarea>
    </p>

    <button type="submit">Execute Query</button>
</form>

<?php if (!empty($results)): ?>
    <h3 class="margin-top-small">Results</h3>
    <table>
        <thead>
            <tr>
                <?php foreach ($columns as $col): ?>
                    <th><?php echo htmlspecialchars($col); ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($results as $row): ?>
                <tr>
                    <?php foreach ($row as $val): ?>
                        <td><?php echo htmlspecialchars((string)$val); ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<?php $conn = null; ?>
</body>
</html>
