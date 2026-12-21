<?php
$host     = "gateway01.us-east-1.prod.aws.tidbcloud.com";     // e.g., https://tidbcloud.com
$port     = "4000";
$dbname   = "football_db";
$username = "49EVDe1b1c8QVRU.root";     // e.g., 2xYzAbC.root
$password = "C0MC1qAbvKJWFthW";
$sqlFile  = "C:\Users\nmartin\Downloads\football_db_backup.sql"; // Update path to your .sql file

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
