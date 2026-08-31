<?php
require_once 'config/database.php';

try {
    // Add columns if they don't exist
    $pdo->exec("ALTER TABLE products ADD COLUMN tanggal_panen DATE NULL AFTER nama_produk");
    $pdo->exec("ALTER TABLE products ADD COLUMN harga_perkilo DECIMAL(15,2) NULL AFTER satuan");
    echo "SUCCESS: Columns added.";
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
        echo "SUCCESS: Columns already exist.";
    } else {
        echo "ERROR: " . $e->getMessage();
    }
}
?>
