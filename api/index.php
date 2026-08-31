<?php
// Set working directory ke root proyek agar include relative seperti "require 'config/database.php'" tetap berfungsi
chdir(__DIR__ . '/../');

// Ambil path yang diminta oleh user
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Hapus prefix /jodohtani jika ada (karena routing lokal)
$uri = preg_replace('#^/jodohtani#', '', $uri);

// Default ke index.php
if ($uri === '/' || $uri === '') {
    $uri = '/index.php';
}

$file = __DIR__ . '/..' . $uri;

// Jika user mengakses folder, otomatis arahkan ke index.php di dalamnya
if (is_dir($file)) {
    $uri = rtrim($uri, '/') . '/index.php';
    $file = __DIR__ . '/..' . $uri;
}

// Coba eksekusi file
if (file_exists($file) && is_file($file)) {
    if (pathinfo($file, PATHINFO_EXTENSION) === 'php') {
        chdir(dirname($file)); // Sesuaikan working directory dengan folder file target
        require $file;
    } else {
        // Fallback untuk file statis jika lolos dari routes Vercel
        $mime = mime_content_type($file);
        if ($mime) header("Content-Type: $mime");
        readfile($file);
    }
} else {
    // Coba tambahkan .php untuk mendukung Clean URLs (misal /login jadi /login.php)
    $filePhp = $file . '.php';
    if (file_exists($filePhp) && is_file($filePhp)) {
        chdir(dirname($filePhp)); // Sesuaikan working directory
        require $filePhp;
    } else {
        http_response_code(404);
        echo "404 Not Found - File tidak ditemukan di server Vercel.";
    }
}
