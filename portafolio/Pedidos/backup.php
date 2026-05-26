<?php
session_start();
if (!isset($_SESSION['admin_id'])) { header("Location: loginadminpedidos.php"); exit; }

$conn = new mysqli("localhost", "root", "manchitas16", "SwiftbiteDB", 3306);
if ($conn->connect_error) die("Error de conexión: " . $conn->connect_error);
$conn->set_charset("utf8mb4");

// ── Archivo de configuración de respaldos automáticos ──
$config_file = __DIR__ . '/backup_config.json';
function leer_config($file) {
    if (!file_exists($file)) return [
        'activo'      => false,
        'frecuencia'  => 'diario',
        'hora'        => '02:00',
        'directorio'  => '',
        'ultimo_bk'   => null,
        'proximo_bk'  => null,
    ];
    return json_decode(file_get_contents($file), true);
}
function guardar_config($file, $cfg) {
    file_put_contents($file, json_encode($cfg, JSON_PRETTY_PRINT));
}

// ── Generar SQL dump con PHP puro ──
function generarSQLDump($conn, $dbname) {
    $sql  = "-- Respaldo SwiftbiteDB\n";
    $sql .= "-- Generado: " . date('Y-m-d H:i:s') . "\n";
    $sql .= "-- Servidor: " . gethostname() . "\n\n";
    $sql .= "SET FOREIGN_KEY_CHECKS=0;\n\n";

    $tablas = [];
    $res = $conn->query("SHOW TABLES");
    while ($r = $res->fetch_row()) $tablas[] = $r[0];

    foreach ($tablas as $tabla) {
        // Estructura
        $r = $conn->query("SHOW CREATE TABLE `$tabla`")->fetch_row();
        $sql .= "-- Tabla: $tabla\n";
        $sql .= "DROP TABLE IF EXISTS `$tabla`;\n";
        $sql .= $r[1] . ";\n\n";

        // Datos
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

// ── Calcular próximo respaldo ──
function calcular_proximo($frecuencia, $hora) {
    list($h, $m) = explode(':', $hora);
    $ahora = time();
    $hoy_bk = mktime((int)$h, (int)$m, 0);

    switch ($frecuencia) {
        case 'diario':
            $sig = ($ahora < $hoy_bk) ? $hoy_bk : $hoy_bk + 86400;
            break;
        case 'semanal':
            $sig = $hoy_bk;
            while ($sig <= $ahora) $sig += 604800;
            break;
        case 'mensual':
            $sig = $hoy_bk;
            while ($sig <= $ahora) $sig = strtotime('+1 month', $sig);
            break;
        default:
            $sig = $hoy_bk + 86400;
    }
    return $sig;
}

// ── AJAX: realizar respaldo ahora y descargar ──
if (isset($_GET['accion']) && $_GET['accion'] === 'descargar_backup') {
    $dump     = generarSQLDump($conn, 'SwiftbiteDB');
    $filename = 'SwiftbiteDB_backup_' . date('Y-m-d_H-i-s') . '.sql';
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($dump));
    echo $dump;
    exit;
}

// ── Guardar en servidor ──
if (isset($_GET['accion']) && $_GET['accion'] === 'guardar_servidor') {
    header('Content-Type: application/json');
    $directorio = trim($_POST['directorio'] ?? '');
    if (empty($directorio)) {
        echo json_encode(['ok' => false, 'msg' => 'Directorio vacío.']);
        exit;
    }
    if (!is_dir($directorio)) {
        if (!@mkdir($directorio, 0755, true)) {
            echo json_encode(['ok' => false, 'msg' => 'No se pudo crear el directorio: ' . htmlspecialchars($directorio)]);
            exit;
        }
    }
    if (!is_writable($directorio)) {
        echo json_encode(['ok' => false, 'msg' => 'El directorio no tiene permisos de escritura.']);
        exit;
    }
    $dump     = generarSQLDump($conn, 'SwiftbiteDB');
    $filename = rtrim($directorio, '/') . '/SwiftbiteDB_backup_' . date('Y-m-d_H-i-s') . '.sql';
    if (file_put_contents($filename, $dump) === false) {
        echo json_encode(['ok' => false, 'msg' => 'Error al escribir el archivo.']);
        exit;
    }
    // Actualizar último respaldo
    $cfg = leer_config($config_file);
    $cfg['ultimo_bk']  = date('Y-m-d H:i:s');
    $cfg['directorio'] = $directorio;
    if ($cfg['activo']) {
        $cfg['proximo_bk'] = date('Y-m-d H:i:s', calcular_proximo($cfg['frecuencia'], $cfg['hora']));
    }
    guardar_config($config_file, $cfg);
    echo json_encode(['ok' => true, 'msg' => 'Respaldo guardado en: ' . $filename]);
    exit;
}

// ── Guardar configuración de respaldo automático ──
if (isset($_POST['accion']) && $_POST['accion'] === 'guardar_programacion') {
    $cfg = leer_config($config_file);
    $cfg['activo']     = isset($_POST['activo']);
    $cfg['frecuencia'] = $_POST['frecuencia'] ?? 'diario';
    $cfg['hora']       = $_POST['hora']       ?? '02:00';
    $cfg['directorio'] = trim($_POST['directorio'] ?? $cfg['directorio'] ?? '');
    if ($cfg['activo']) {
        $cfg['proximo_bk'] = date('Y-m-d H:i:s', calcular_proximo($cfg['frecuencia'], $cfg['hora']));
    } else {
        $cfg['proximo_bk'] = null;
    }
    guardar_config($config_file, $cfg);
    header("Location: backup.php?guardado=1"); exit;
}

// ── Verificar y ejecutar respaldo automático ──
$cfg = leer_config($config_file);
$msg_auto = '';
if ($cfg['activo'] && !empty($cfg['proximo_bk'])) {
    $proximo_ts = strtotime($cfg['proximo_bk']);
    if (time() >= $proximo_ts) {
        $dir = rtrim($cfg['directorio'] ?? '', '/');
        if (!empty($dir) && (is_dir($dir) || @mkdir($dir, 0755, true)) && is_writable($dir)) {
            $dump     = generarSQLDump($conn, 'SwiftbiteDB');
            $filename = $dir . '/SwiftbiteDB_backup_' . date('Y-m-d_H-i-s') . '.sql';
            if (file_put_contents($filename, $dump) !== false) {
                $cfg['ultimo_bk']  = date('Y-m-d H:i:s');
                $cfg['proximo_bk'] = date('Y-m-d H:i:s', calcular_proximo($cfg['frecuencia'], $cfg['hora']));
                guardar_config($config_file, $cfg);
                $msg_auto = "✅ Respaldo automático ejecutado: " . basename($filename);
            }
        }
    }
}

// Contadores sidebar
$pedidosPend = $conn->query("SELECT COUNT(*) as t FROM pedidos WHERE estado_pedido='Preparando'")->fetch_assoc()['t'];
$ultimoPedidoActual = $conn->query("SELECT COALESCE(MAX(id_pedido),0) AS uid FROM pedidos WHERE estado_pedido='Preparando'")->fetch_assoc()['uid'];
$cfg = leer_config($config_file); // releer tras posible auto-backup
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Respaldos | Swiftbite Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --brand:#e17055; --blue:#0984e3; --dark:#2d3436; --sidebar:#1e272e;
            --bg:#f4f7f6;    --red:#e74c3c;  --green:#27ae60;
        }
        * { box-sizing:border-box; margin:0; padding:0; }
        body { font-family:'Segoe UI',sans-serif; background:var(--bg); display:flex; min-height:100vh; }

        /* ── Sidebar ── */
        .sidebar { width:250px; background:var(--sidebar); height:100vh; position:fixed; color:white; padding:25px 20px; display:flex; flex-direction:column; overflow-y:auto; }
        .sidebar h2 { color:var(--brand); margin-bottom:30px; text-align:center; font-size:20px; }
        .sidebar a { display:block; color:#d2dae2; text-decoration:none; padding:11px 14px; border-radius:8px; margin-bottom:6px; transition:.3s; font-size:14px; }
        .sidebar a:hover, .sidebar a.active { background:var(--brand); color:white; }
        .sidebar a i { margin-right:8px; width:16px; }
        .sidebar .sep { border-top:1px solid rgba(255,255,255,.1); margin:12px 0; }
        .sidebar .admin-info { font-size:12px; color:#aaa; text-align:center; padding:8px 0; }
        .sidebar .spacer { flex:1; }
        .sidebar a.logout { color:#ff7675; }
        .sidebar a.logout:hover { background:var(--red); color:white; }
        .badge-sidebar { background:var(--red); color:white; font-size:10px; font-weight:700; padding:2px 7px; border-radius:10px; margin-left:6px; }

        /* ── Main ── */
        .main { margin-left:250px; padding:30px; flex:1; }
        .page-title { font-size:22px; font-weight:700; color:var(--dark); margin-bottom:24px; display:flex; align-items:center; gap:10px; }
        .page-title i { color:var(--brand); }

        /* ── Cards ── */
        .card { background:white; border-radius:14px; box-shadow:0 2px 12px rgba(0,0,0,.07); padding:26px 28px; margin-bottom:24px; }
        .card-title { font-size:16px; font-weight:700; color:var(--dark); margin-bottom:6px; display:flex; align-items:center; gap:8px; }
        .card-title i { color:var(--brand); }
        .card-sub { font-size:13px; color:#888; margin-bottom:20px; }
        .grid2 { display:grid; grid-template-columns:1fr 1fr; gap:20px; }

        /* ── Formulario ── */
        label { font-size:13px; font-weight:600; color:#555; display:block; margin-bottom:5px; }
        input[type=text], input[type=time], select {
            width:100%; padding:10px 12px; border:1px solid #ddd; border-radius:8px;
            font-size:14px; font-family:inherit; margin-bottom:16px;
        }
        input:focus, select:focus { outline:none; border-color:var(--brand); box-shadow:0 0 0 3px rgba(225,112,85,.15); }

        /* ── Botones ── */
        .btn { display:inline-flex; align-items:center; gap:8px; padding:10px 20px; border:none; border-radius:8px; font-size:14px; font-weight:600; cursor:pointer; font-family:inherit; transition:.2s; text-decoration:none; }
        .btn-primary { background:var(--brand); color:white; }
        .btn-primary:hover { background:#c0392b; }
        .btn-green { background:var(--green); color:white; }
        .btn-green:hover { background:#1e8449; }
        .btn-blue { background:var(--blue); color:white; }
        .btn-blue:hover { background:#075fb3; }
        .btn-secondary { background:#f0f0f0; color:#555; }
        .btn-secondary:hover { background:#e0e0e0; }

        /* ── Toggle switch ── */
        .switch-row { display:flex; align-items:center; gap:14px; margin-bottom:18px; }
        .switch { position:relative; width:46px; height:26px; }
        .switch input { opacity:0; width:0; height:0; }
        .slider { position:absolute; top:0; left:0; right:0; bottom:0; background:#ccc; border-radius:26px; transition:.3s; cursor:pointer; }
        .slider:before { content:''; position:absolute; width:20px; height:20px; left:3px; bottom:3px; background:white; border-radius:50%; transition:.3s; }
        input:checked + .slider { background:var(--green); }
        input:checked + .slider:before { transform:translateX(20px); }
        .switch-label { font-size:14px; font-weight:600; color:#444; }

        /* ── Info boxes ── */
        .info-box { border-radius:10px; padding:14px 18px; font-size:13px; margin-bottom:16px; display:flex; align-items:flex-start; gap:10px; }
        .info-box i { font-size:16px; margin-top:1px; flex-shrink:0; }
        .info-green { background:#e8f8f0; color:#1a7a40; border:1px solid #b7e4c7; }
        .info-blue  { background:#e8f4fd; color:#0a558c; border:1px solid #b3d7f0; }
        .info-yellow { background:#fef9e7; color:#7d6608; border:1px solid #f9e79f; }
        .info-red   { background:#fdecea; color:#a93226; border:1px solid #f1948a; }

        /* ── Status row ── */
        .status-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:14px; margin-bottom:4px; }
        .status-item { background:#f8f9fa; border-radius:10px; padding:14px 18px; }
        .status-item .si-label { font-size:11px; text-transform:uppercase; letter-spacing:.5px; color:#888; margin-bottom:4px; }
        .status-item .si-val { font-size:15px; font-weight:700; color:var(--dark); }

        /* ── Historial ── */
        .hist-list { list-style:none; }
        .hist-list li { display:flex; align-items:center; gap:10px; padding:10px 0; border-bottom:1px solid #f0f0f0; font-size:13px; color:#555; }
        .hist-list li:last-child { border-bottom:none; }
        .hist-list li i { color:var(--green); }

        /* ── Loader ── */
        #loader { display:none; position:fixed; inset:0; background:rgba(255,255,255,.7); z-index:999; justify-content:center; align-items:center; }
        #loader.show { display:flex; }
        .spinner { width:44px; height:44px; border:4px solid #eee; border-top-color:var(--brand); border-radius:50%; animation:spin .8s linear infinite; }
        @keyframes spin { to { transform:rotate(360deg); } }

        /* ── Toast ── */
        #toast { position:fixed; bottom:28px; right:28px; background:#2d3436; color:white; padding:14px 22px; border-radius:10px; font-size:14px; font-weight:500; display:none; z-index:1000; box-shadow:0 4px 20px rgba(0,0,0,.25); max-width:380px; }
        #toast.show { display:block; animation:fadein .3s; }
        @keyframes fadein { from { opacity:0; transform:translateY(10px); } to { opacity:1; transform:translateY(0); } }
    </style>
</head>
<body>

<div id="loader"><div class="spinner"></div></div>
<div id="toast"></div>

<!-- SIDEBAR -->
<div class="sidebar">
    <h2><i class="fas fa-motorcycle"></i> Swiftbite</h2>
    <div class="admin-info"><i class="fas fa-user-shield"></i> <?= htmlspecialchars($_SESSION['admin_nombre'] ?? 'Admin') ?></div>
    <div class="sep"></div>

    <a href="adminpedidos.php"><i class="fas fa-box-open"></i> Productos</a>
    <a href="adminpedidos.php?accion=crear_producto"><i class="fas fa-plus-circle"></i> Nuevo Producto</a>

    <div class="sep"></div>

    <a href="adminpedidos.php?accion=restaurantes"><i class="fas fa-store"></i> Restaurantes</a>
    <a href="adminpedidos.php?accion=crear_restaurante"><i class="fas fa-plus"></i> Nuevo Restaurante</a>

    <div class="sep"></div>

    <a href="adminpedidos.php?accion=pedidos" id="linkPedidos">
        <i class="fas fa-receipt"></i> Pedidos
        <?php if ($pedidosPend > 0): ?>
            <span class="badge-sidebar" id="badgePendientes"><?= $pedidosPend ?></span>
        <?php endif; ?>
    </a>

    <div class="sep"></div>

    <a href="adminpedidos.php?accion=usuarios"><i class="fas fa-users"></i> Usuarios</a>

    <div class="sep"></div>

    <a href="backup.php" class="active"><i class="fas fa-database"></i> Respaldos</a>

    <div class="sep"></div>

    <a href="loginRepart.php" target="_blank"><i class="fas fa-motorcycle"></i> Portal Repartidores</a>

    <div class="spacer"></div>
    <div class="sep"></div>
    <a href="adminpedidos.php?accion=logout" class="logout"><i class="fas fa-sign-out-alt"></i> Cerrar sesión</a>
</div>

<!-- MAIN -->
<div class="main">

    <div class="page-title">
        <i class="fas fa-database"></i> Gestión de Respaldos
    </div>

    <?php if (!empty($msg_auto)): ?>
    <div class="info-box info-green"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($msg_auto) ?></div>
    <?php endif; ?>

    <?php if (isset($_GET['guardado'])): ?>
    <div class="info-box info-green"><i class="fas fa-check-circle"></i> Configuración de respaldo automático guardada correctamente.</div>
    <?php endif; ?>

    <!-- ── Respaldo manual ── -->
    <div class="card">
        <div class="card-title"><i class="fas fa-download"></i> Respaldo Manual</div>
        <div class="card-sub">Genera un respaldo completo de la base de datos ahora mismo. El nombre del archivo incluirá la fecha y hora automáticamente.</div>

        <div class="grid2">
            <!-- Descargar en el equipo -->
            <div style="background:#f8f9fa;border-radius:10px;padding:20px;">
                <div style="font-weight:700;font-size:14px;margin-bottom:6px;"><i class="fas fa-laptop" style="color:var(--blue);margin-right:6px;"></i> Descargar en este equipo</div>
                <div style="font-size:13px;color:#888;margin-bottom:16px;">El archivo se descargará directamente a tu computadora. El nombre incluirá la fecha y hora del respaldo.</div>
                <div class="info-box info-blue" style="margin-bottom:16px;font-size:12px;">
                    <i class="fas fa-info-circle"></i>
                    <span>Ejemplo: <b>SwiftbiteDB_backup_<?= date('Y-m-d_H-i-s') ?>.sql</b></span>
                </div>
                <a href="backup.php?accion=descargar_backup" class="btn btn-blue" id="btnDescargar" onclick="mostrarLoader()">
                    <i class="fas fa-download"></i> Descargar Respaldo
                </a>
            </div>

            <!-- Guardar en servidor -->
            <div style="background:#f8f9fa;border-radius:10px;padding:20px;">
                <div style="font-weight:700;font-size:14px;margin-bottom:6px;"><i class="fas fa-server" style="color:var(--green);margin-right:6px;"></i> Guardar en el servidor</div>
                <div style="font-size:13px;color:#888;margin-bottom:14px;">Especifica una ruta en el servidor donde se guardará el respaldo. El nombre incluirá fecha y hora.</div>
                <label>Directorio en el servidor</label>
                <input type="text" id="dirServidor" placeholder="Ej: /var/backups/swiftbite o C:\backups\swiftbite"
                       value="<?= htmlspecialchars($cfg['directorio'] ?? '') ?>">
                <button class="btn btn-green" onclick="guardarEnServidor()">
                    <i class="fas fa-save"></i> Guardar en Servidor
                </button>
            </div>
        </div>
    </div>

    <!-- ── Estado del último respaldo ── -->
    <div class="card">
        <div class="card-title"><i class="fas fa-info-circle"></i> Estado del Respaldo</div>
        <div class="status-grid">
            <div class="status-item">
                <div class="si-label">Último respaldo</div>
                <div class="si-val" id="siUltimo">
                    <?= $cfg['ultimo_bk'] ? date('d/m/Y H:i', strtotime($cfg['ultimo_bk'])) : 'Nunca' ?>
                </div>
            </div>
            <div class="status-item">
                <div class="si-label">Próximo automático</div>
                <div class="si-val">
                    <?= ($cfg['activo'] && $cfg['proximo_bk'])
                        ? date('d/m/Y H:i', strtotime($cfg['proximo_bk']))
                        : '— No programado —' ?>
                </div>
            </div>
            <div class="status-item">
                <div class="si-label">Frecuencia</div>
                <div class="si-val">
                    <?= $cfg['activo']
                        ? ucfirst($cfg['frecuencia'])
                        : 'Desactivado' ?>
                </div>
            </div>
            <div class="status-item">
                <div class="si-label">Directorio configurado</div>
                <div class="si-val" style="font-size:12px;word-break:break-all;">
                    <?= !empty($cfg['directorio']) ? htmlspecialchars($cfg['directorio']) : '— Sin configurar —' ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ── Respaldo automático ── -->
    <div class="card">
        <div class="card-title"><i class="fas fa-clock"></i> Respaldo Automático Programado</div>
        <div class="card-sub">
            Configura respaldos automáticos que se ejecutarán cada vez que el administrador acceda al panel.
            Se requiere un directorio en el servidor donde se guardarán los archivos.
        </div>

        <div class="info-box info-yellow" style="margin-bottom:20px;">
            <i class="fas fa-exclamation-triangle"></i>
            <span>Los respaldos automáticos se disparan cuando el administrador visita cualquier página del panel y ya pasó la hora programada. Para mayor confiabilidad en producción, considere complementar con un cron job del servidor.</span>
        </div>

        <form method="POST">
            <input type="hidden" name="accion" value="guardar_programacion">

            <div class="switch-row">
                <label class="switch">
                    <input type="checkbox" name="activo" id="chkActivo"
                           <?= $cfg['activo'] ? 'checked' : '' ?>
                           onchange="toggleProgramacion()">
                    <span class="slider"></span>
                </label>
                <span class="switch-label">Activar respaldos automáticos</span>
            </div>

            <div id="panelProgramacion" style="<?= $cfg['activo'] ? '' : 'display:none;' ?>">
                <div class="grid2">
                    <div>
                        <label>Frecuencia</label>
                        <select name="frecuencia" id="selFrecuencia">
                            <option value="diario"   <?= ($cfg['frecuencia']=='diario')  ?'selected':'' ?>>Diario</option>
                            <option value="semanal"  <?= ($cfg['frecuencia']=='semanal') ?'selected':'' ?>>Semanal</option>
                            <option value="mensual"  <?= ($cfg['frecuencia']=='mensual') ?'selected':'' ?>>Mensual</option>
                        </select>
                    </div>
                    <div>
                        <label>Hora del respaldo</label>
                        <input type="time" name="hora" value="<?= htmlspecialchars($cfg['hora']) ?>">
                    </div>
                </div>

                <label>Directorio de destino en el servidor</label>
                <input type="text" name="directorio"
                       value="<?= htmlspecialchars($cfg['directorio'] ?? '') ?>"
                       placeholder="Ej: /var/backups/swiftbite">

                <div class="info-box info-blue" style="margin-bottom:20px;">
                    <i class="fas fa-folder-open"></i>
                    <span>Los archivos se guardarán con nombres como: <b>SwiftbiteDB_backup_YYYY-MM-DD_HH-mm-ss.sql</b></span>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">
                <i class="fas fa-save"></i> Guardar Configuración
            </button>
        </form>
    </div>

    <!-- ── Cron job info ── -->
    <div class="card">
        <div class="card-title"><i class="fas fa-terminal"></i> Configuración Avanzada — Cron Job</div>
        <div class="card-sub">Para respaldos automáticos totalmente independientes del acceso al panel, configure un cron job en el servidor:</div>

        <div style="background:#1e272e;color:#dfe6e9;border-radius:10px;padding:18px 20px;font-family:'Courier New',monospace;font-size:13px;margin-bottom:14px;overflow-x:auto;">
            <div style="color:#74b9ff;margin-bottom:6px;"># Respaldo diario a las 2:00 AM</div>
            0 2 * * * php <?= htmlspecialchars(__DIR__) ?>/backup_cron.php<br><br>
            <div style="color:#74b9ff;margin-bottom:6px;"># Respaldo semanal (lunes 2:00 AM)</div>
            0 2 * * 1 php <?= htmlspecialchars(__DIR__) ?>/backup_cron.php<br><br>
            <div style="color:#74b9ff;margin-bottom:6px;"># Respaldo mensual (día 1, 2:00 AM)</div>
            0 2 1 * * php <?= htmlspecialchars(__DIR__) ?>/backup_cron.php
        </div>

        <div class="info-box info-blue">
            <i class="fas fa-info-circle"></i>
            <span>El archivo <b>backup_cron.php</b> se genera automáticamente al guardar la configuración de respaldo automático.</span>
        </div>
    </div>

</div><!-- /main -->

<script>
function mostrarLoader() {
    document.getElementById('loader').classList.add('show');
    setTimeout(function() { document.getElementById('loader').classList.remove('show'); }, 3000);
}

function mostrarToast(msg, exito) {
    var t = document.getElementById('toast');
    t.textContent = msg;
    t.style.background = exito ? '#27ae60' : '#e74c3c';
    t.classList.add('show');
    setTimeout(function() { t.classList.remove('show'); }, 4000);
}

function guardarEnServidor() {
    var dir = document.getElementById('dirServidor').value.trim();
    if (!dir) { mostrarToast('Por favor ingresa un directorio.', false); return; }
    document.getElementById('loader').classList.add('show');

    var fd = new FormData();
    fd.append('directorio', dir);

    fetch('backup.php?accion=guardar_servidor', { method:'POST', body:fd })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        document.getElementById('loader').classList.remove('show');
        mostrarToast(data.msg, data.ok);
        if (data.ok) {
            document.getElementById('siUltimo').textContent = '<?= date('d/m/Y H:i') ?>';
        }
    })
    .catch(function() {
        document.getElementById('loader').classList.remove('show');
        mostrarToast('Error de conexión.', false);
    });
}

function toggleProgramacion() {
    var activo = document.getElementById('chkActivo').checked;
    document.getElementById('panelProgramacion').style.display = activo ? '' : 'none';
}

// Polling pedidos (mismo que adminpedidos)
var _ultimoId  = <?= (int)$ultimoPedidoActual ?>;
function checkNuevosPedidos() {
    fetch('adminpedidos.php?accion=check_nuevos_pedidos_ajax')
    .then(function(r){ return r.json(); })
    .then(function(data){
        var nuevoUltimo = data.ultimo_id || 0;
        var nuevoTotal  = data.total     || 0;
        if (nuevoUltimo > _ultimoId && nuevoTotal > 0) {
            var badge = document.getElementById('badgePendientes');
            if (badge) badge.textContent = nuevoTotal;
            _ultimoId = nuevoUltimo;
        }
    }).catch(function(){});
}
setInterval(checkNuevosPedidos, 30000);
</script>
</body>
</html>
