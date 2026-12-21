<?php
// NO "https://" or "mysql://" here — just the plain hostname from Aiven
$host   = "mysql-c4b6f13-sportssim98-2816.g.aivencloud.com";
$port   = "24353"; // Double-check if Aiven changed your port after upgrading!
$dbname = "football_db";
$user   = "avnadmin";
$pass   = "AVNS_s9w_D_bs4m3e3bGzvGe";

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT => false,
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

    // Also export any SQL Views without Aiven's admin DEFINER
    $views = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($views as $view) {
        $createView = $pdo->query("SHOW CREATE VIEW `$view`")->fetch(PDO::FETCH_ASSOC);
        $viewSql = preg_replace('/DEFINER=`[^`]+`@`[^`]+`\s*/i', '', $createView['Create View']);
        $sql .= "DROP VIEW IF EXISTS `$view`;\n" . $viewSql . ";\n\n";
    }

    header('Content-Type: application/sql');
    header("Content-Disposition: attachment; filename=\"{$dbname}_backup.sql\"");
    echo $sql;
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
