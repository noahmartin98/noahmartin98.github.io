<?php
$host     = "YOUR_TIDB_HOST";     // e.g., https://tidbcloud.com
$port     = "4000";
$dbname   = "football_db";
$username = "YOUR_TIDB_USER";     // e.g., 2xYzAbC.root
$password = "YOUR_TIDB_PASSWORD";
$sqlFile  = 'C:\Users\YOUR_NAME\Downloads\football_db_backup.sql'; // Update path to your .sql file

$pdo = new PDO(
    "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
    $username,
    $password,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        Pdo\Mysql::ATTR_SSL_VERIFY_SERVER_CERT => false,
    ]
);

$pdo->exec("SET SESSION sql_mode = 'ANSI_QUOTES';");
$pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

$sql = file_get_contents($sqlFile);
$pdo->exec($sql);

$pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
echo "Import finished successfully!\n";
