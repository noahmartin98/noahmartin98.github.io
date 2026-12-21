<?php
$host     = "gateway01.us-east-1.prod.aws.tidbcloud.com";
$port     = "4000";
$dbname   = "football-db";
$username = "49EVDe1b1c8QVRU.root";
$password = "C0MC1qAbvKJWFthW";

$dsn = "mysql:host=$host;port=$port;dbname=$dbname";

$options = [
    PDO::ATTR_ERRMODE      => PDO::ERRMODE_EXCEPTION,
    PDO::MYSQL_ATTR_SSL_CA => "/etc/ssl/certs/ca-certificates.crt",
];

try {
    $conn = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    echo "Connection failed: " . $e->getMessage();
}
?>
