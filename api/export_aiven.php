<?php
// Fill in your CURRENT Aiven credentials from the Aiven Overview page
$host   = "https://aivencloud.com";
$port   = "24353";
$dbname = "football_db"; // Run once for football_db, then change for dad's db if needed
$user   = "avnadmin";
$pass   = "YOUR_AIVEN_PASSWORD";

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => false,
        ]
    );

    $sql = "CREATE DATABASE IF NOT EXISTS `$dbname`;\nUSE `$dbname`;\n\n";
    $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tables as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
        $sql .= "DROP TABLE IF EXISTS `$table`;\n" . $create['Create Table'] . ";\n\n";

        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $cols = implode("`, `", array_keys($row));
            $vals = implode(", ", array_map(fn($v) => $v === null ? "NULL" : $pdo->quote($v), array_values($row)));
            $sql .= "INSERT INTO `$table` (`$cols`) VALUES ($vals);\n";
        }
        $sql .= "\n";
    }

    header('Content-Type: application/sql');
    header("Content-Disposition: attachment; filename=\"{$dbname}_backup.sql\"");
    echo $sql;
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
