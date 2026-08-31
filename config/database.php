<?php
// Konfigurasi Database (Mendukung Local XAMPP/Laragon dan Cloud Hosting Vercel/Railway/Aiven/TiDB)

// 1. Parsing DATABASE_URL / MYSQL_URL jika tersedia (format standar Vercel / Railway / Supabase)
$dbUrl = getenv('DATABASE_URL') ?: (getenv('MYSQL_URL') ?: ($_ENV['DATABASE_URL'] ?? ($_ENV['MYSQL_URL'] ?? '')));

if (!empty($dbUrl)) {
    $dbParts = parse_url($dbUrl);
    $host = $dbParts['host'] ?? '127.0.0.1';
    $port = (int)($dbParts['port'] ?? 3306);
    $dbname = ltrim($dbParts['path'] ?? 'jodotani', '/');
    $username = $dbParts['user'] ?? 'root';
    $password = $dbParts['pass'] ?? '';
    $ports = [$port];
} else {
    // 2. Menggunakan Environment Variables individual atau Default Local
    $host = getenv('DB_HOST') ?: ($_ENV['DB_HOST'] ?? '127.0.0.1');
    $dbname = getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: ($_ENV['DB_DATABASE'] ?? ($_ENV['DB_NAME'] ?? 'jodotani')));
    $username = getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: ($_ENV['DB_USERNAME'] ?? ($_ENV['DB_USER'] ?? 'root')));
    $password = getenv('DB_PASSWORD') ?: (getenv('DB_PASS') ?: ($_ENV['DB_PASSWORD'] ?? ($_ENV['DB_PASS'] ?? '')));
    $envPort = getenv('DB_PORT') ?: ($_ENV['DB_PORT'] ?? null);
    $ports = $envPort ? [(int)$envPort] : [3306, 3307];
}

$connected = false;
$pdoOptions = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
];

// Dukungan SSL untuk Cloud MySQL (Aiven, TiDB, PlanetScale) jika diaktifkan
if (getenv('DB_SSL') === 'true' || getenv('MYSQL_ATTR_SSL_CA') || (!empty($dbUrl) && strpos($dbUrl, 'ssl=') !== false)) {
    $pdoOptions[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
}

foreach ($ports as $port) {
    try {
        $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $username, $password, $pdoOptions);
        $connected = true;
        break;
    } catch (PDOException $e) {
        continue;
    }
}

if (!$connected) {
    error_log("Connection failed to database $dbname on host $host.");
    die("Koneksi database gagal. Silakan periksa status MySQL server atau konfigurasi Environment Variable Anda.");
}
?>
