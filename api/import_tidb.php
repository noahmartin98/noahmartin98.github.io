<?php
$host     = "gateway01.us-east-1.prod.aws.tidbcloud.com";     // e.g., https://tidbcloud.com
$port     = "4000";
$dbname   = "football_db";
$username = "49EVDe1b1c8QVRU.root";     // e.g., 2xYzAbC.root
$password = "C0MC1qAbvKJWFthW";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['sql_file'])) {
    try {
        $$pdo = new PDO(
            "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE              => PDO::ERRMODE_EXCEPTION,
                Pdo\Mysql::ATTR_SSL_CA         => "/etc/ssl/certs/ca-certificates.crt",
            ]
        );

        $pdo->exec("DROP DATABASE IF EXISTS `$dbname`; CREATE DATABASE `$dbname`; USE `$dbname`;");
        $pdo->exec("SET SESSION sql_mode = 'ANSI_QUOTES';");
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

        $sql = file_get_contents($_FILES['sql_file']['tmp_name']);
        $pdo->exec($sql);

        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
        echo "<h2 style='color:green'>Done! All tables and data imported into $dbname.</h2>";
    } catch (Exception $e) {
        echo "<h2 style='color:red'>Error: " . htmlspecialchars($e->getMessage()) . "</h2>";
    }
    exit;
}
?>
<form method="POST" enctype="multipart/form-data" style="font-family:sans-serif; margin:40px;">
    <h2>Upload SQL File to TiDB (<?= htmlspecialchars($dbname) ?>)</h2>
    <input type="file" name="sql_file" accept=".sql" required><br><br>
    <button type="submit" style="padding:10px 20px; font-size:16px;">Import Now</button>
</form>
