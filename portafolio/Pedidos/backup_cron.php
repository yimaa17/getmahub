<?php
/**
 * backup_cron.php — Script para cron job de respaldo automático
 * Uso en crontab: 0 2 * * * php /ruta/al/proyecto/backup_cron.php
 */

$conn = new mysqli("localhost", "root", "manchitas16", "SwiftbiteDB", 3306);
if ($conn->connect_error) {
    echo "[ERROR] Conexión DB: " . $conn->connect_error . "\n";
    exit(1);
}
$conn->set_charset("utf8mb4");

$config_file = __DIR__ . '/backup_config.json';
if (!file_exists($config_file)) {
    echo "[AVISO] No existe backup_config.json. Configure el respaldo desde el panel admin.\n";
    exit(0);
}

$cfg = json_decode(file_get_contents($config_file), true);
$dir = rtrim($cfg['directorio'] ?? '', '/');

if (empty($dir)) {
    echo "[ERROR] No hay directorio configurado. Configure desde el panel admin.\n";
    exit(1);
}

if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
    echo "[ERROR] No se pudo crear el directorio: $dir\n";
    exit(1);
}

// Generar dump
function generarSQLDump($conn) {
    $sql  = "-- Respaldo SwiftbiteDB\n";
    $sql .= "-- Generado: " . date('Y-m-d H:i:s') . " (cron)\n\n";
    $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
    $tablas = [];
    $res = $conn->query("SHOW TABLES");
    while ($r = $res->fetch_row()) $tablas[] = $r[0];
    foreach ($tablas as $tabla) {
        $r = $conn->query("SHOW CREATE TABLE `$tabla`")->fetch_row();
        $sql .= "DROP TABLE IF EXISTS `$tabla`;\n" . $r[1] . ";\n\n";
        $res2 = $conn->query("SELECT * FROM `$tabla`");
        if ($res2 && $res2->num_rows > 0) {
            while ($row = $res2->fetch_assoc()) {
                $vals = array_map(function($v) use ($conn) {
                    return is_null($v) ? 'NULL' : "'" . $conn->real_escape_string($v) . "'";
                }, array_values($row));
                $sql .= "INSERT INTO `$tabla` VALUES (" . implode(', ', $vals) . ");\n";
            }
            $sql .= "\n";
        }
    }
    $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";
    return $sql;
}

$dump     = generarSQLDump($conn);
$filename = $dir . '/SwiftbiteDB_backup_' . date('Y-m-d_H-i-s') . '.sql';

if (file_put_contents($filename, $dump) === false) {
    echo "[ERROR] No se pudo escribir: $filename\n";
    exit(1);
}

// Actualizar config
$cfg['ultimo_bk'] = date('Y-m-d H:i:s');
file_put_contents($config_file, json_encode($cfg, JSON_PRETTY_PRINT));

echo "[OK] Respaldo guardado: $filename (" . round(strlen($dump)/1024, 1) . " KB)\n";
$conn->close();
