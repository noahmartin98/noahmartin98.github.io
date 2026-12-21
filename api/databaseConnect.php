<?php
$host     = "gateway01.us-east-1.prod.aws.tidbcloud.com";
$port     = "4000";
$dbname   = "football-db";
$username = "49EVDe1b1c8QVRU.root";
$password = "C0MC1qAbvKJWFthW";

$ssl_ca = file_exists('/etc/ssl/certs/ca-certificates.crt')
    ? '/etc/ssl/certs/ca-certificates.crt'
    : __DIR__ . '/isrgrootx1.pem';

$dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    Pdo\Mysql::ATTR_SSL_CA       => $ssl_ca,
];

try {
    $conn = new PDO($dsn, $username, $password, $options);
} catch (PDOException $e) {
    echo "Connection failed: " . $e->getMessage();
}
?>
