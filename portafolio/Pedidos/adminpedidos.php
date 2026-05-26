<?php
session_start();
// Redirige si no hay sesión activa
if (!isset($_SESSION['admin_id'])) { header("Location: loginadminpedidos.php"); exit; }

// Conexión a la base de datos
$conn = new mysqli("localhost", "root", "manchitas16", "SwiftbiteDB", 3306);
if ($conn->connect_error) die("Error de conexión: " . $conn->connect_error);
$conn->set_charset("utf8mb4");

$accion = isset($_GET['accion']) ? $_GET['accion'] : "listar";

// ── AJAX: verificar nuevos pedidos ──
if ($accion === 'check_nuevos_pedidos_ajax') {
    header('Content-Type: application/json; charset=utf-8');
    $res = $conn->query(
        "SELECT COUNT(*) AS total, MAX(id_pedido) AS ultimo_id
         FROM pedidos WHERE estado_pedido = 'Preparando'"
    );
    $row = $res->fetch_assoc();
    echo json_encode(['total' => (int)$row['total'], 'ultimo_id' => (int)$row['ultimo_id']]);
    exit;
}

// ── AJAX: categorías por restaurante ──
if ($accion === 'categorias_por_restaurante_ajax') {
    header('Content-Type: application/json; charset=utf-8');
    $id_rest = intval($_GET['id_rest'] ?? 0);
    if ($id_rest <= 0) { echo json_encode([]); exit; }
    $stmt = $conn->prepare("SELECT id_categoria, nombre FROM categorias WHERE id_restaurante = ? ORDER BY nombre ASC");
    $stmt->bind_param("i", $id_rest);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($r = $res->fetch_assoc()) $out[] = ['id' => (int)$r['id_categoria'], 'nombre' => $r['nombre']];
    $stmt->close();
    echo json_encode($out);
    exit;
}

// ── AJAX: productos por restaurante ──
if ($accion === 'productos_restaurante_ajax') {
    header('Content-Type: application/json; charset=utf-8');
    $id_rest = intval($_GET['id'] ?? 0);
    if ($id_rest <= 0) { echo json_encode([]); exit; }
    $stmt = $conn->prepare(
        "SELECT p.id_producto, p.nombre, p.descripcion, p.precio,
                p.imagen, p.disponible, c.nombre AS categoria
         FROM productos p
         LEFT JOIN categorias c ON p.id_categoria = c.id_categoria
         WHERE p.id_restaurante = ?
         ORDER BY c.nombre ASC, p.nombre ASC"
    );
    $stmt->bind_param("i", $id_rest);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($r = $res->fetch_assoc()) {
        $out[] = [
            'id'          => (int)$r['id_producto'],
            'nombre'      => $r['nombre'],
            'descripcion' => $r['descripcion'],
            'precio'      => (float)$r['precio'],
            'imagen'      => $r['imagen'],
            'disponible'  => (int)$r['disponible'],
            'categoria'   => $r['categoria'] ?? 'Sin categoría'
        ];
    }
    $stmt->close();
    echo json_encode($out);
    exit;
}

// ── Imprimir recibo ──
if ($accion === 'imprimir_recibo' && isset($_GET['id'])) {
    $id_venta = intval($_GET['id']);
    $stmt = $conn->prepare(
        "SELECT dp.cantidad, dp.precioUnitario, dp.subtotal, p.nombre
         FROM detalle_pedidos dp
         INNER JOIN productos p ON dp.id_producto = p.id_producto
         WHERE dp.id_pedido = ?"
    );
    $stmt->bind_param("i", $id_venta);
    $stmt->execute();
    $detalles = $stmt->get_result();
    $stmt2 = $conn->prepare(
        "SELECT DATE_FORMAT(pe.fecha_pedido,'%d/%m/%Y %H:%i') AS fecha,
                pe.total, pe.estado_pedido, pe.tipo_venta, pe.direccionEnvio,
                pe.cliente_tipo, pe.nombre_cliente, pe.telefono_cliente,
                COALESCE(u.nombre,'')   AS u_nombre,
                COALESCE(u.telefono,'') AS u_tel,
                COALESCE(pa.metodo_pago,'No especificado') AS metodo_pago,
                (SELECT GROUP_CONCAT(DISTINCT r.nombre SEPARATOR ', ')
                 FROM detalle_pedidos dp
                 JOIN productos p ON dp.id_producto = p.id_producto
                 JOIN restaurantes r ON p.id_restaurante = r.id_restaurante
                 WHERE dp.id_pedido = pe.id_pedido) AS restaurante
         FROM pedidos pe
         LEFT JOIN usuarios u     ON pe.id_usuario     = u.id_usuario
         LEFT JOIN pagos pa       ON pe.id_pedido       = pa.id_pedido
         WHERE pe.id_pedido = ?"
    );
    $stmt2->bind_param("i", $id_venta);
    $stmt2->execute();
    $cab = $stmt2->get_result()->fetch_assoc();
    $cli_nombre = ($cab['cliente_tipo']==='manual') ? $cab['nombre_cliente'] : $cab['u_nombre'];
    $cli_tel    = ($cab['cliente_tipo']==='manual') ? $cab['telefono_cliente'] : $cab['u_tel'];
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Recibo #<?= $id_venta ?> — Swiftbite</title>
    <style>
        @media print { .no-print{display:none!important;} body{margin:0;} }
        *{box-sizing:border-box;}
        body{font-family:'Courier New',monospace;background:#f5f5f5;display:flex;justify-content:center;padding:30px 10px;}
        .ticket{background:white;width:360px;padding:28px 24px;border:1px dashed #ccc;border-radius:4px;}
        .ticket .logo{text-align:center;font-size:22px;font-weight:900;letter-spacing:2px;margin-bottom:4px;color:#e17055;}
        .ticket .sub{text-align:center;font-size:11px;color:#777;margin-bottom:16px;}
        .sep{border:none;border-top:1px dashed #ccc;margin:12px 0;}
        .row{display:flex;justify-content:space-between;font-size:13px;margin-bottom:4px;}
        .label{color:#666;font-size:11px;text-transform:uppercase;letter-spacing:.5px;}
        .items{width:100%;border-collapse:collapse;}
        .items thead th{font-size:11px;color:#888;text-transform:uppercase;padding:5px 0;}
        .items td{font-size:12px;padding:4px 0;vertical-align:top;}
        .items td:last-child{text-align:right;}
        .total-row{display:flex;justify-content:space-between;font-size:17px;font-weight:900;padding-top:8px;}
        .footer{text-align:center;font-size:11px;color:#999;margin-top:16px;}
        .btn-print{display:block;width:100%;padding:12px;background:#e17055;color:white;border:none;border-radius:6px;font-size:15px;font-weight:bold;cursor:pointer;margin-top:20px;font-family:inherit;}
    </style>
</head>
<body>
<div class="ticket">
    <div class="logo">🍔 Swiftbite</div>
    <div class="sub">Plataforma de pedidos · El Salvador</div>
    <hr class="sep">
    <p class="label">Recibo de pedido</p>
    <div class="row"><span>N° Pedido:</span><span><b>#<?= $id_venta ?></b></span></div>
    <div class="row"><span>Restaurante:</span><span><?= htmlspecialchars($cab['restaurante'] ?? 'Varios') ?></span></div>
    <div class="row"><span>Fecha:</span><span><?= htmlspecialchars($cab['fecha']) ?></span></div>
    <div class="row"><span>Estado:</span><span><?= htmlspecialchars($cab['estado_pedido']) ?></span></div>
    <div class="row"><span>Método de pago:</span><span><?= htmlspecialchars($cab['metodo_pago']) ?></span></div>
    <div class="row"><span>Tipo:</span><span><?= $cab['tipo_venta']==='local'?'Recoger en local':'Envío a domicilio' ?></span></div>
    <?php if (!empty($cab['direccionEnvio'])): ?>
    <div class="row"><span>Dirección:</span><span style="max-width:200px;text-align:right;"><?= htmlspecialchars($cab['direccionEnvio']) ?></span></div>
    <?php endif; ?>
    <hr class="sep">
    <p class="label">Cliente</p>
    <div class="row"><span>Nombre:</span><span><?= htmlspecialchars($cli_nombre ?: '—') ?></span></div>
    <?php if ($cli_tel): ?>
    <div class="row"><span>Teléfono:</span><span><?= htmlspecialchars($cli_tel) ?></span></div>
    <?php endif; ?>
    <hr class="sep">
    <p class="label">Productos</p>
    <table class="items">
        <thead><tr><th style="text-align:left;">Producto</th><th>Cant.</th><th>P.Unit</th><th>Sub.</th></tr></thead>
        <tbody>
            <?php while ($d = $detalles->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($d['nombre']) ?></td>
                <td style="text-align:center;"><?= $d['cantidad'] ?></td>
                <td style="text-align:right;">$<?= number_format($d['precioUnitario'],2) ?></td>
                <td>$<?= number_format($d['subtotal'],2) ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>
    <hr class="sep">
    <div class="total-row"><span>TOTAL:</span><span>$<?= number_format($cab['total'],2) ?></span></div>
    <hr class="sep">
    <div class="footer">¡Gracias por tu pedido!<br>Swiftbite — <?= date('Y') ?></div>
    <button class="btn-print no-print" onclick="window.print()">🖨️ Imprimir recibo</button>
</div>
<script>window.addEventListener('load',function(){setTimeout(function(){window.print();},400);});</script>
</body>
</html>
    <?php
    $stmt->close(); $stmt2->close();
    exit;
}

// ── Logout ──
if ($accion == "logout") {
    session_destroy();
    header("Location: loginadminpedidos.php");
    exit;
}

// ── Eliminar producto (Soft Delete si está en un pedido) ──
if ($accion == "eliminar_producto" && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $rest_id_back = intval($_GET['rest_id'] ?? 0);
    // Validar si está en algún pedido
    $chk = $conn->query("SELECT COUNT(*) as c FROM detalle_pedidos WHERE id_producto = $id")->fetch_assoc()['c'];
    
    if ($chk > 0) {
        // Soft delete para no perder el registro en los pedidos
        $conn->query("UPDATE productos SET disponible = 0 WHERE id_producto = $id");
    } else {
        // Primero limpiar item_carro para evitar FK (CASCADE lo haría pero por seguridad)
        $conn->query("DELETE FROM item_carro WHERE id_producto = $id");
        $stmt = $conn->prepare("DELETE FROM productos WHERE id_producto = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
    }
    $dest = $rest_id_back > 0 ? "adminpedidos.php?accion=listar&rest_id=$rest_id_back" : "adminpedidos.php";
    header("Location: $dest"); exit;
}

// ── Eliminar restaurante ──
if ($accion == "eliminar_restaurante" && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    // Validar si tiene pedidos
    $check = $conn->prepare("SELECT COUNT(*) AS t FROM detalle_pedidos dp JOIN productos p ON dp.id_producto = p.id_producto WHERE p.id_restaurante = ?");
    $check->bind_param("i", $id); $check->execute();
    $tiene_pedidos = $check->get_result()->fetch_assoc()['t']; $check->close();
    if ($tiene_pedidos == 0) {
        $sc = $conn->prepare("DELETE FROM categorias WHERE id_restaurante = ?");
        $sc->bind_param("i", $id); $sc->execute(); $sc->close();
        $stmt = $conn->prepare("DELETE FROM restaurantes WHERE id_restaurante = ?");
        $stmt->bind_param("i", $id); $stmt->execute(); $stmt->close();
    } else {
        $_SESSION['error_restaurante'] = "No se puede eliminar: el restaurante tiene pedidos registrados en el historial.";
    }
    header("Location: adminpedidos.php?accion=restaurantes"); exit;
}

// ── Eliminar categoría ──
if ($accion == "eliminar_categoria" && isset($_GET['id']) && isset($_GET['rest_id'])) {
    $id_cat  = intval($_GET['id']);
    $id_rest = intval($_GET['rest_id']);
    $check = $conn->prepare("SELECT COUNT(*) AS t FROM productos WHERE id_categoria = ?");
    $check->bind_param("i", $id_cat); $check->execute();
    $tiene_prod = $check->get_result()->fetch_assoc()['t']; $check->close();
    if ($tiene_prod == 0) {
        $stmt = $conn->prepare("DELETE FROM categorias WHERE id_categoria = ? AND id_restaurante = ?");
        $stmt->bind_param("ii", $id_cat, $id_rest); $stmt->execute(); $stmt->close();
    } else {
        $_SESSION['error_categoria'] = "No se puede eliminar: la categoría tiene productos asignados.";
    }
    header("Location: adminpedidos.php?accion=categorias_restaurante&id=$id_rest"); exit;
}

// ── Guardar / editar restaurante ──
if (isset($_POST['guardar_restaurante'])) {
    $id_r   = intval($_POST['id_restaurante']);
    $nom_r  = trim($_POST['nombre_r']);
    $desc_r = trim($_POST['descripcion_r'] ?? '');
    $dir_r  = trim($_POST['direccion_r']   ?? '');
    $tel_r  = trim($_POST['telefono_r']    ?? '');
    $activo = isset($_POST['activo_r']) ? 1 : 0;

    if ($nom_r === '') {
        $_SESSION['error_restaurante'] = "El nombre del restaurante es obligatorio.";
        $dest = ($id_r > 0) ? "adminpedidos.php?accion=editar_restaurante&id=$id_r" : "adminpedidos.php?accion=crear_restaurante";
        header("Location: $dest"); exit;
    }
    $img_r = $_POST['imagen_actual_r'] ?? 'rest_default.jpg';
    if (isset($_FILES['imagen_r']) && $_FILES['imagen_r']['error'] === UPLOAD_ERR_OK && $_FILES['imagen_r']['name'] !== '') {
        $infoImg = getimagesize($_FILES['imagen_r']['tmp_name']);
        if ($infoImg !== false) {
            $tipos_ok = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
            if (isset($tipos_ok[$infoImg['mime']])) {
                $carpeta = __DIR__ . DIRECTORY_SEPARATOR . "imagenes" . DIRECTORY_SEPARATOR;
                if (!is_dir($carpeta)) mkdir($carpeta, 0755, true);
                $img_r = time() . '_' . bin2hex(random_bytes(4)) . '.' . $tipos_ok[$infoImg['mime']];
                move_uploaded_file($_FILES['imagen_r']['tmp_name'], $carpeta . $img_r);
            }
        }
    }
    if ($id_r > 0) {
        $stmt = $conn->prepare("UPDATE restaurantes SET nombre=?,descripcion=?,direccion=?,telefono=?,imagen=?,activo=? WHERE id_restaurante=?");
        $stmt->bind_param("sssssii", $nom_r,$desc_r,$dir_r,$tel_r,$img_r,$activo,$id_r);
    } else {
        $stmt = $conn->prepare("INSERT INTO restaurantes (nombre,descripcion,direccion,telefono,imagen,activo) VALUES (?,?,?,?,?,?)");
        $stmt->bind_param("sssssi", $nom_r,$desc_r,$dir_r,$tel_r,$img_r,$activo);
    }
    if (!$stmt->execute()) $_SESSION['error_restaurante'] = "Error al guardar: " . $stmt->error;
    $stmt->close();
    header("Location: adminpedidos.php?accion=restaurantes"); exit;
}

// ── Guardar categoría ──
if (isset($_POST['guardar_categoria'])) {
    $nombre_cat  = trim($_POST['nombre_cat']);
    $desc_cat    = trim($_POST['descripcion_cat'] ?? '');
    $id_rest_cat = intval($_POST['id_restaurante_cat'] ?? 0);
    if ($nombre_cat !== '' && $id_rest_cat > 0) {
        $stmt = $conn->prepare("INSERT INTO categorias (nombre, descripcion, id_restaurante) VALUES (?, ?, ?)");
        $stmt->bind_param("ssi", $nombre_cat, $desc_cat, $id_rest_cat);
        $stmt->execute(); $stmt->close();
    }
    header("Location: adminpedidos.php?accion=categorias_restaurante&id=$id_rest_cat"); exit;
}

// ── Guardar / editar producto ──
if (isset($_POST['guardar_producto'])) {
    $id          = intval($_POST['id_producto']);
    $nombre      = trim($_POST['nombre']);
    $descripcion = trim($_POST['descripcion'] ?? '');
    $precio      = floatval($_POST['precio']);
    $categoria   = intval($_POST['categoria']);
    if ($categoria <= 0) $categoria = null; // ← FIX: evita FK constraint con id=0
    $id_rest     = intval($_POST['id_restaurante_prod']);
    $disponible  = isset($_POST['disponible']) ? 1 : 0;

    if ($nombre === '' || $precio <= 0 || $id_rest <= 0) {
        $_SESSION['error_producto'] = "Nombre, precio y restaurante son obligatorios.";
        $dest = ($id > 0) ? "adminpedidos.php?accion=editar_producto&id=$id" : "adminpedidos.php?accion=crear_producto";
        header("Location: $dest"); exit;
    }
    $nombre_img = $_POST['imagen_actual'] ?? "default.jpg";
    if (isset($_FILES['imagen']) && $_FILES['imagen']['error'] === UPLOAD_ERR_OK && $_FILES['imagen']['name'] !== '') {
        $infoImg = getimagesize($_FILES['imagen']['tmp_name']);
        if ($infoImg === false) {
            $_SESSION['error_producto'] = "El archivo no es una imagen válida.";
            header("Location: ".($id>0?"adminpedidos.php?accion=editar_producto&id=$id":"adminpedidos.php?accion=crear_producto")); exit;
        }
        $tipos_ok = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
        if (!isset($tipos_ok[$infoImg['mime']])) {
            $_SESSION['error_producto'] = "Tipo no permitido. Usa JPG, PNG, WEBP o GIF.";
            header("Location: ".($id>0?"adminpedidos.php?accion=editar_producto&id=$id":"adminpedidos.php?accion=crear_producto")); exit;
        }
        $carpeta = __DIR__ . DIRECTORY_SEPARATOR . "imagenes" . DIRECTORY_SEPARATOR;
        if (!is_dir($carpeta)) mkdir($carpeta, 0755, true);
        $nombre_img = time() . '_' . bin2hex(random_bytes(6)) . '.' . $tipos_ok[$infoImg['mime']];
        if (!move_uploaded_file($_FILES['imagen']['tmp_name'], $carpeta . $nombre_img)) {
            $_SESSION['error_producto'] = "No se pudo guardar la imagen.";
            header("Location: ".($id>0?"adminpedidos.php?accion=editar_producto&id=$id":"adminpedidos.php?accion=crear_producto")); exit;
        }
    }
    if ($id > 0) {
        $stmt = $conn->prepare("UPDATE productos SET nombre=?,descripcion=?,precio=?,imagen=?,id_categoria=?,id_restaurante=?,disponible=? WHERE id_producto=?");
        $stmt->bind_param("ssdsiiii", $nombre,$descripcion,$precio,$nombre_img,$categoria,$id_rest,$disponible,$id);
    } else {
        $stmt = $conn->prepare("INSERT INTO productos (nombre,descripcion,precio,imagen,id_categoria,id_restaurante,disponible) VALUES (?,?,?,?,?,?,?)");
        $stmt->bind_param("ssdsiii", $nombre,$descripcion,$precio,$nombre_img,$categoria,$id_rest,$disponible);
    }
    if (!$stmt->execute()) {
        $_SESSION['error_producto'] = "Error en BD: " . $stmt->error;
        $stmt->close();
        header("Location: ".($id>0?"adminpedidos.php?accion=editar_producto&id=$id":"adminpedidos.php?accion=crear_producto")); exit;
    }
    $stmt->close();
    header("Location: adminpedidos.php?accion=listar&rest_id=$id_rest"); exit;
}

// ── Actualizar estado de pedido ──
if (isset($_POST['actualizar_estado'])) {
    $id_p         = intval($_POST['id_pedido']);
    $nuevo_estado = trim($_POST['estado']);
    $estados_ok   = ['Preparando','En camino','Entregado','Cancelado'];
    
    // Si lo rechaza el admin, liberamos al repartidor para que quede de nuevo libre
    if ($nuevo_estado == 'Cancelado') {
        $stmt = $conn->prepare("UPDATE pedidos SET estado_pedido=?, id_repartidor=NULL WHERE id_pedido=?");
        $stmt->bind_param("si", $nuevo_estado, $id_p);
    } else {
        $stmt = $conn->prepare("UPDATE pedidos SET estado_pedido=? WHERE id_pedido=?");
        $stmt->bind_param("si", $nuevo_estado, $id_p);
    }
    
    if (in_array($nuevo_estado, $estados_ok)) {
        $stmt->execute(); $stmt->close();
    }
    $qs = http_build_query([
        'accion'         => 'pedidos',
        'buscar_cliente' => $_POST['buscar_cliente'] ?? '',
        'fecha_desde'    => $_POST['fecha_desde']   ?? '',
        'fecha_hasta'    => $_POST['fecha_hasta']   ?? '',
        'filtro_estado'  => $_POST['filtro_estado'] ?? '',
        'filtro_rest'    => $_POST['filtro_rest']   ?? '',
    ]);
    header("Location: adminpedidos.php?$qs"); exit;
}

// ── Contadores del dashboard ──
$totalRest   = $conn->query("SELECT COUNT(*) as t FROM restaurantes")->fetch_assoc()['t'];
$totalProd   = $conn->query("SELECT COUNT(*) as t FROM productos")->fetch_assoc()['t'];
$pedidosPend = $conn->query("SELECT COUNT(*) as t FROM pedidos WHERE estado_pedido='Preparando'")->fetch_assoc()['t'];
$totalUsers  = $conn->query("SELECT COUNT(*) as t FROM usuarios")->fetch_assoc()['t'];

// Último pedido preparando para polling
$ultimoPedidoActual = $conn->query(
    "SELECT COALESCE(MAX(id_pedido),0) AS uid FROM pedidos WHERE estado_pedido='Preparando'"
)->fetch_assoc()['uid'];

// Leer errores de sesión
$err_prod = $err_rest = $err_cat = '';
foreach ([
    'error_producto'    => &$err_prod,
    'error_restaurante' => &$err_rest,
    'error_categoria'   => &$err_cat,
] as $k => &$v) {
    if (isset($_SESSION[$k])) { $v = $_SESSION[$k]; unset($_SESSION[$k]); }
}
unset($v);

// Cargar restaurantes para filtros y selects
$rests_all = [];
$rr = $conn->query("SELECT id_restaurante, nombre FROM restaurantes ORDER BY nombre ASC");
while ($rr2 = $rr->fetch_assoc()) $rests_all[] = $rr2;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Panel de Control | Swiftbite</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --blue:#0984e3; --dark:#2d3436; --sidebar:#1e272e;
            --bg:#f4f7f6;   --red:#e74c3c;  --green:#27ae60;
            --orange:#f39c12; --brand:#e17055;
        }
        * { box-sizing:border-box; }
        body { font-family:'Segoe UI',sans-serif; margin:0; display:flex; background:var(--bg); min-height:100vh; }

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

        /* ── Main ── */
        .main { margin-left:250px; flex:1; padding:40px; }
        .stats-row { display:grid; grid-template-columns:repeat(4,1fr); gap:20px; margin-bottom:25px; }
        .card-stat { background:white; padding:22px; border-radius:15px; display:flex; align-items:center; box-shadow:0 4px 12px rgba(0,0,0,.05); }
        .card-stat i { font-size:24px; color:var(--brand); margin-right:18px; background:#fff2ee; padding:16px; border-radius:12px; }
        .card-stat b { font-size:20px; display:block; }
        .card-stat span { font-size:12px; color:#888; }
        .glass-card { background:white; padding:30px; border-radius:15px; box-shadow:0 4px 20px rgba(0,0,0,.05); margin-bottom:25px; }

        /* ── Tablas ── */
        table { width:100%; border-collapse:collapse; }
        th { text-align:left; padding:12px 15px; border-bottom:2px solid #f0f0f0; color:#555; font-size:11px; text-transform:uppercase; letter-spacing:.5px; }
        td { padding:12px 15px; border-bottom:1px solid #f9f9f9; font-size:14px; vertical-align:middle; }
        tbody tr:hover td { background:#fafcff; }

        /* ── Botones ── */
        .btn-primary   { background:var(--brand); color:white; border:none; padding:8px 14px; border-radius:6px; cursor:pointer; text-decoration:none; font-size:13px; display:inline-block; font-family:inherit; }
        .btn-primary:hover  { background:#c0392b; }
        .btn-secondary { background:#f0f0f0; color:#333; border:none; padding:8px 14px; border-radius:6px; cursor:pointer; text-decoration:none; font-size:13px; display:inline-block; font-family:inherit; }
        .btn-danger    { background:var(--red); color:white; border:none; padding:8px 14px; border-radius:6px; cursor:pointer; font-size:13px; display:inline-block; font-family:inherit; }
        .btn-success   { background:var(--green); color:white; border:none; padding:8px 14px; border-radius:6px; cursor:pointer; text-decoration:none; font-size:13px; display:inline-block; font-family:inherit; }
        .btn-print     { background:#6c5ce7; color:white; border:none; padding:8px 14px; border-radius:6px; cursor:pointer; font-size:13px; display:inline-block; font-family:inherit; text-decoration:none; }
        .btn-print:hover { background:#5a4bd1; }

        /* ── Badges / estados ── */
        .badge { padding:5px 11px; border-radius:20px; font-size:11px; font-weight:bold; color:white; }
        .estado-preparando { background:var(--orange); }
        .estado-encamino   { background:var(--blue); }
        .estado-entregado  { background:var(--green); }
        .estado-cancelado  { background:var(--red); }
        .pago-tag { padding:3px 9px; border-radius:12px; font-size:11px; font-weight:600; }
        .pago-transferencia { background:#e8f4fd; color:#1a6fa0; }
        .pago-entrega       { background:#fff8e1; color:#b58100; }
        .pago-efectivo      { background:#e8f8f0; color:#1a7a40; }
        .pago-otro          { background:#f0f0f0; color:#555; }

        /* ── Alertas ── */
        .alert-info    { background:#e8f4fd; color:#1a6fa0; padding:14px 18px; border-radius:10px; margin-bottom:18px; border-left:4px solid var(--blue); }
        .alert-warning { background:#fff8e1; color:#b58100; padding:14px 18px; border-radius:10px; margin-bottom:18px; border-left:4px solid var(--orange); }
        .alert-danger  { background:#fdecea; color:#a93226; padding:14px 18px; border-radius:10px; margin-bottom:18px; border-left:4px solid var(--red); }

        /* ── Formularios ── */
        .form-input { width:100%; padding:9px 12px; border:1px solid #ddd; border-radius:6px; font-size:14px; margin-top:4px; font-family:inherit; }
        .form-input:focus { outline:none; border-color:var(--brand); box-shadow:0 0 0 3px rgba(225,112,85,.15); }
        .form-group { margin-bottom:15px; }
        .form-group label { font-size:13px; font-weight:600; color:#555; }

        /* ── Modal ── */
        .modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:1000; align-items:center; justify-content:center; }
        .modal-overlay.show { display:flex; }
        .modal-box { background:white; border-radius:14px; padding:35px 40px; max-width:420px; width:90%; text-align:center; box-shadow:0 20px 60px rgba(0,0,0,.2); animation:popIn .2s ease; }
        @keyframes popIn { from{transform:scale(.85);opacity:0} to{transform:scale(1);opacity:1} }
        .modal-box .modal-icon { font-size:50px; color:var(--red); margin-bottom:15px; }
        .modal-box h3 { margin:0 0 10px; font-size:20px; }
        .modal-box p  { color:#666; margin-bottom:25px; font-size:14px; }
        .modal-btns   { display:flex; gap:12px; justify-content:center; }

        /* ── Preview imagen ── */
        #preview-img, #preview-img-r { display:none; width:80px; height:80px; object-fit:cover; border-radius:8px; margin-top:10px; border:2px solid #ddd; }
        #preview-img.visible, #preview-img-r.visible { display:block; }

        /* ── Paginación ── */
        .paginacion { display:flex; gap:6px; margin-top:20px; justify-content:flex-end; flex-wrap:wrap; }
        .paginacion a, .paginacion span { padding:7px 13px; border-radius:6px; font-size:13px; text-decoration:none; border:1px solid #ddd; color:#333; }
        .paginacion a:hover { background:var(--brand); color:white; border-color:var(--brand); }
        .paginacion .activa { background:var(--brand); color:white; border-color:var(--brand); font-weight:bold; pointer-events:none; }

        /* ── Tarjetas restaurante ── */
        .rest-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(230px,1fr)); gap:20px; margin-top:10px; }
        .rest-card { background:var(--bg); border-radius:12px; padding:18px; display:flex; flex-direction:column; gap:8px; border:2px solid #eee; transition:.2s; }
        .rest-card:hover { border-color:var(--brand); box-shadow:0 4px 16px rgba(225,112,85,.15); }
        .rest-card img { width:100%; height:120px; object-fit:cover; border-radius:8px; border:1px solid #eee; }
        .rest-card .rest-nombre { font-size:15px; font-weight:700; color:var(--dark); }
        .rest-card .rest-desc   { font-size:12px; color:#888; }
        .rest-card .rest-tel    { font-size:12px; color:#666; }
        .rest-card .rest-btns   { display:flex; gap:6px; margin-top:6px; flex-wrap:wrap; }
        .badge-activo   { background:#e8f8f0; color:#1a7a40; font-size:10px; font-weight:700; padding:2px 8px; border-radius:10px; }
        .badge-inactivo { background:#fdecea; color:#a93226; font-size:10px; font-weight:700; padding:2px 8px; border-radius:10px; }

        /* ── Aviso de selección de filtro en productos ── */
        .aviso-filtro { text-align:center; padding:50px 20px; color:#aaa; }
        .aviso-filtro i { font-size:40px; margin-bottom:12px; display:block; }
        .aviso-filtro p { font-size:15px; margin:0; }

        /* ── Etiqueta de label sobre inputs inline ── */
        .filter-label { font-size:11px; font-weight:600; color:#666; display:block; margin-bottom:3px; }

        /* ── Radio group ── */
        .radio-group { display:flex; border:1px solid #ddd; border-radius:6px; overflow:hidden; margin-top:6px; }
        .radio-group input[type="radio"] { display:none; }
        .radio-group label { flex:1; text-align:center; padding:9px 12px; font-size:13px; cursor:pointer; font-weight:500; color:#555; transition:.2s; border-right:1px solid #ddd; }
        .radio-group label:last-of-type { border-right:none; }
        .radio-group input[type="radio"]:checked + label { background:var(--brand); color:white; font-weight:600; }

        /* ── Notificación flotante ── */
        #notifNuevoPedido {
            display:none; position:fixed; top:20px; right:20px;
            background:var(--brand); color:white;
            padding:14px 20px; border-radius:12px;
            box-shadow:0 6px 20px rgba(0,0,0,.2); z-index:9999;
            font-size:14px; font-weight:600; animation:slideInRight .4s ease;
            max-width:300px; cursor:pointer;
        }
        @keyframes slideInRight { from{transform:translateX(120%);opacity:0} to{transform:translateX(0);opacity:1} }
        .badge-sidebar { background:var(--red); color:white; font-size:10px; font-weight:700; padding:2px 7px; border-radius:10px; margin-left:6px; vertical-align:middle; }
    </style>
</head>
<body>

<div id="notifNuevoPedido" onclick="irAPedidos()">
    <i class="fas fa-bell"></i>
    <span id="notifTexto">¡Nuevo pedido recibido!</span>
    <button onclick="cerrarNotif(event)" style="background:none;border:none;color:white;font-size:16px;cursor:pointer;margin-left:10px;float:right;">×</button>
</div>

<div class="modal-overlay" id="modalEliminar">
    <div class="modal-box">
        <div class="modal-icon"><i class="fas fa-exclamation-triangle"></i></div>
        <h3 id="modalTitulo">Confirmar eliminación</h3>
        <p id="modalMensaje">Esta acción no se puede deshacer.</p>
        <div class="modal-btns">
            <button class="btn-secondary" onclick="cerrarModal()"><i class="fas fa-times"></i> Cancelar</button>
            <a id="btnConfirmar" href="#" class="btn-danger"><i class="fas fa-trash"></i> Sí, eliminar</a>
        </div>
    </div>
</div>

<div class="sidebar">
    <h2><i class="fas fa-motorcycle"></i> Swiftbite</h2>
    <div class="admin-info"><i class="fas fa-user-shield"></i> <?= htmlspecialchars($_SESSION['admin_nombre'] ?? 'Admin') ?></div>
    <div class="sep"></div>

    <a href="adminpedidos.php"
       class="<?= $accion=='listar'?'active':'' ?>">
       <i class="fas fa-box-open"></i> Productos
    </a>
    <a href="adminpedidos.php?accion=crear_producto"
       class="<?= $accion=='crear_producto'?'active':'' ?>">
       <i class="fas fa-plus-circle"></i> Nuevo Producto
    </a>

    <div class="sep"></div>

    <a href="adminpedidos.php?accion=restaurantes"
       class="<?= in_array($accion,['restaurantes','crear_restaurante','editar_restaurante','categorias_restaurante'])?'active':'' ?>">
       <i class="fas fa-store"></i> Restaurantes
    </a>
    <a href="adminpedidos.php?accion=crear_restaurante"
       class="<?= $accion=='crear_restaurante'?'active':'' ?>">
       <i class="fas fa-plus"></i> Nuevo Restaurante
    </a>

    <div class="sep"></div>

    <a href="adminpedidos.php?accion=pedidos" id="linkPedidos"
       class="<?= in_array($accion,['pedidos','ver_pedido'])?'active':'' ?>">
       <i class="fas fa-receipt"></i> Pedidos
       <?php if ($pedidosPend > 0): ?>
           <span class="badge-sidebar" id="badgePendientes"><?= $pedidosPend ?></span>
       <?php endif; ?>
    </a>

    <div class="sep"></div>

    <a href="adminpedidos.php?accion=usuarios"
       class="<?= $accion=='usuarios'?'active':'' ?>">
       <i class="fas fa-users"></i> Usuarios
    </a>

    <div class="sep"></div>

    <a href="loginRepart.php" target="_blank">
       <i class="fas fa-motorcycle"></i> Portal Repartidores
    </a>

    <div class="spacer"></div>
    <div class="sep"></div>
    <a href="adminpedidos.php?accion=logout" class="logout">
        <i class="fas fa-sign-out-alt"></i> Cerrar sesión
    </a>
</div>

<div class="main">

    <div class="stats-row">
        <div class="card-stat"><i class="fas fa-store"></i><div><b><?= $totalRest ?></b><span>Restaurantes</span></div></div>
        <div class="card-stat"><i class="fas fa-hamburger"></i><div><b><?= $totalProd ?></b><span>Productos</span></div></div>
        <div class="card-stat"><i class="fas fa-fire"></i><div><b><?= $pedidosPend ?></b><span>Preparando</span></div></div>
        <div class="card-stat"><i class="fas fa-users"></i><div><b><?= $totalUsers ?></b><span>Usuarios</span></div></div>
    </div>

    <div class="glass-card">

    <?php /* ══ PRODUCTOS ══ */
    if ($accion == "listar"):
        $buscar_admin = trim($_GET['buscar']   ?? '');
        $rest_filtro  = intval($_GET['rest_id'] ?? 0);
        $cat_filtro   = intval($_GET['cat_id']  ?? 0);
        $por_pagina   = 10;
        $pagina_actual= max(1, intval($_GET['pagina'] ?? 1));
        $offset       = ($pagina_actual - 1) * $por_pagina;
        $hay_filtro   = ($rest_filtro > 0 || $buscar_admin !== '');

        // Categorías del restaurante elegido
        $cats_rest = [];
        if ($rest_filtro > 0) {
            $rc = $conn->prepare("SELECT id_categoria, nombre FROM categorias WHERE id_restaurante=? ORDER BY nombre ASC");
            $rc->bind_param("i", $rest_filtro); $rc->execute();
            $rcr = $rc->get_result();
            while ($cc = $rcr->fetch_assoc()) $cats_rest[] = $cc;
            $rc->close();
        }
    ?>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px;">
            <h3 style="margin:0;">Catálogo de Productos</h3>
            <a href="adminpedidos.php?accion=crear_producto" class="btn-primary"><i class="fas fa-plus"></i> Nuevo Producto</a>
        </div>

        <form method="GET" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;margin-bottom:16px;padding:16px;background:var(--bg);border-radius:10px;">
            <input type="hidden" name="accion" value="listar">

            <div>
                <span class="filter-label">Restaurante</span>
                <select name="rest_id" class="form-input" style="width:210px;margin-top:0;" onchange="this.form.submit()">
                    <option value="0">— Selecciona un restaurante —</option>
                    <?php foreach ($rests_all as $ra): ?>
                        <option value="<?= $ra['id_restaurante'] ?>" <?= $rest_filtro==$ra['id_restaurante']?'selected':'' ?>>
                            <?= htmlspecialchars($ra['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($rest_filtro > 0): ?>
            <div>
                <span class="filter-label">Categoría</span>
                <select name="cat_id" class="form-input" style="width:170px;margin-top:0;">
                    <option value="0">Todas</option>
                    <?php foreach ($cats_rest as $ca): ?>
                        <option value="<?= $ca['id_categoria'] ?>" <?= $cat_filtro==$ca['id_categoria']?'selected':'' ?>>
                            <?= htmlspecialchars($ca['nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <span class="filter-label">Buscar nombre</span>
                <input type="text" name="buscar" placeholder="Nombre del producto..." value="<?= htmlspecialchars($buscar_admin) ?>" class="form-input" style="width:200px;margin-top:0;">
            </div>
            <div>
                <button type="submit" class="btn-primary" style="height:38px;"><i class="fas fa-search"></i> Buscar</button>
            </div>
            <?php if ($cat_filtro || $buscar_admin !== ''): ?>
                <div><a href="adminpedidos.php?accion=listar&rest_id=<?= $rest_filtro ?>" class="btn-secondary" style="height:38px;display:flex;align-items:center;">Limpiar</a></div>
            <?php endif; ?>
            <?php endif; ?>
        </form>

        <?php if (!$hay_filtro): ?>
        <div class="aviso-filtro">
            <i class="fas fa-store"></i>
            <p><b>Selecciona un restaurante</b> para ver sus productos,<br>
               o escribe el nombre de un producto en el campo de búsqueda.</p>
        </div>

        <?php else:
            $where   = "WHERE 1=1"; $tipos_c = ""; $params_c = [];
            if ($rest_filtro > 0) { $where .= " AND p.id_restaurante=?"; $tipos_c .= "i"; $params_c[] = $rest_filtro; }
            if ($buscar_admin)    { $where .= " AND p.nombre LIKE ?";    $tipos_c .= "s"; $params_c[] = "%$buscar_admin%"; }
            if ($cat_filtro > 0)  { $where .= " AND p.id_categoria=?";   $tipos_c .= "i"; $params_c[] = $cat_filtro; }

            $base = "FROM productos p
                     LEFT JOIN categorias c    ON p.id_categoria   = c.id_categoria
                     LEFT JOIN restaurantes r  ON p.id_restaurante = r.id_restaurante
                     $where";
            $cnt = $conn->prepare("SELECT COUNT(*) as t $base");
            if ($tipos_c) $cnt->bind_param($tipos_c, ...$params_c);
            $cnt->execute(); $total_filas = $cnt->get_result()->fetch_assoc()['t']; $cnt->close();
            $total_pags = max(1, ceil($total_filas / $por_pagina));

            $params_pag = array_merge($params_c, [$por_pagina, $offset]);
            $stmt_list  = $conn->prepare("SELECT p.*, c.nombre AS cat_nombre, r.nombre AS rest_nombre $base ORDER BY p.id_producto DESC LIMIT ? OFFSET ?");
            $stmt_list->bind_param($tipos_c."ii", ...$params_pag);
            $stmt_list->execute(); $res = $stmt_list->get_result();
        ?>
        <p style="font-size:13px;color:#888;margin:0 0 14px;"><?= $total_filas ?> producto(s) encontrado(s)</p>

        <table>
            <thead>
                <tr><th>Imagen</th><th>Nombre</th><th>Restaurante</th><th>Categoría</th><th>Precio</th><th>Disponible</th><th>Acciones</th></tr>
            </thead>
            <tbody>
                <?php if ($res->num_rows === 0): ?>
                <tr><td colspan="7" style="text-align:center;color:#aaa;padding:30px;">No se encontraron productos con ese filtro.</td></tr>
                <?php else: while ($row = $res->fetch_assoc()): ?>
                <tr>
                    <td><img src="imagenes/<?= htmlspecialchars($row['imagen']) ?>" width="45" height="45" style="object-fit:cover;border-radius:6px;border:1px solid #eee;" onerror="this.src='imagenes/default.jpg'"></td>
                    <td><b><?= htmlspecialchars($row['nombre']) ?></b></td>
                    <td><?= htmlspecialchars($row['rest_nombre'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($row['cat_nombre'] ?? 'Sin categoría') ?></td>
                    <td>$<?= number_format($row['precio'],2) ?></td>
                    <td>
                        <?php if ($row['disponible']): ?>
                            <span class="badge" style="background:var(--green);">Disponible</span>
                        <?php else: ?>
                            <span class="badge" style="background:#aaa;">No disponible</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="adminpedidos.php?accion=editar_producto&id=<?= $row['id_producto'] ?>" class="btn-secondary" style="padding:6px 10px;"><i class="fas fa-edit"></i></a>
                        <button class="btn-danger" style="padding:6px 10px;margin-left:5px;"
                            onclick="abrirModal('adminpedidos.php?accion=eliminar_producto&id=<?= $row['id_producto'] ?>&rest_id=<?= $rest_filtro ?>','Eliminar producto','El producto será ocultado si está en un pedido para no romper historiales.')">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>
                <?php endwhile; endif; ?>
            </tbody>
        </table>

        <?php if ($total_pags > 1):
            $base_url = "adminpedidos.php?accion=listar&rest_id=$rest_filtro&cat_id=$cat_filtro&buscar=".urlencode($buscar_admin);
        ?>
        <div class="paginacion">
            <?php if ($pagina_actual>1): ?><a href="<?= $base_url ?>&pagina=<?= $pagina_actual-1 ?>"><i class="fas fa-chevron-left"></i></a><?php endif; ?>
            <?php for ($i=1;$i<=$total_pags;$i++): ?>
                <?php if ($i==1||$i==$total_pags||abs($i-$pagina_actual)<=2): ?>
                    <a href="<?= $base_url ?>&pagina=<?= $i ?>" class="<?= $i==$pagina_actual?'activa':'' ?>"><?= $i ?></a>
                <?php elseif (abs($i-$pagina_actual)==3): ?><span>...</span><?php endif; ?>
            <?php endfor; ?>
            <?php if ($pagina_actual<$total_pags): ?><a href="<?= $base_url ?>&pagina=<?= $pagina_actual+1 ?>"><i class="fas fa-chevron-right"></i></a><?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endif; // fin $hay_filtro ?>


    <?php /* ══ RESTAURANTES ══ */
    elseif ($accion == "restaurantes"):
        $res_list = $conn->query(
            "SELECT r.*,
                    (SELECT COUNT(*) FROM productos  p WHERE p.id_restaurante=r.id_restaurante) AS total_prods,
                    (SELECT COUNT(*) FROM categorias c WHERE c.id_restaurante=r.id_restaurante) AS total_cats
             FROM restaurantes r ORDER BY r.nombre ASC"
        );
        if ($err_rest): ?><div class="alert-danger"><i class="fas fa-times-circle"></i> <?= htmlspecialchars($err_rest) ?></div><?php endif; ?>
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
            <h3 style="margin:0;">Restaurantes</h3>
            <a href="adminpedidos.php?accion=crear_restaurante" class="btn-primary"><i class="fas fa-plus"></i> Nuevo Restaurante</a>
        </div>
        <div class="rest-grid">
        <?php while ($r = $res_list->fetch_assoc()): ?>
            <div class="rest-card">
                <img src="imagenes/<?= htmlspecialchars($r['imagen']) ?>" onerror="this.src='imagenes/rest_default.jpg'">
                <div class="rest-nombre"><?= htmlspecialchars($r['nombre']) ?></div>
                <div class="rest-desc"><?= htmlspecialchars($r['descripcion'] ?? '') ?></div>
                <?php if ($r['telefono']): ?>
                <div class="rest-tel"><i class="fas fa-phone" style="color:var(--brand);"></i> <?= htmlspecialchars($r['telefono']) ?></div>
                <?php endif; ?>
                <div style="font-size:12px;color:#888;">
                    <i class="fas fa-box" style="color:var(--brand);"></i> <?= $r['total_prods'] ?> productos
                    &nbsp;·&nbsp;
                    <i class="fas fa-folder" style="color:var(--brand);"></i> <?= $r['total_cats'] ?> categorías
                </div>
                <span class="<?= $r['activo']?'badge-activo':'badge-inactivo' ?>" style="width:fit-content;">
                    <?= $r['activo']?'● Activo':'● Inactivo' ?>
                </span>
                <div class="rest-btns">
                    <button class="btn-primary" style="padding:5px 10px;font-size:12px;"
                        onclick="verCatalogo(<?= $r['id_restaurante'] ?>,'<?= addslashes(htmlspecialchars($r['nombre'])) ?>')">
                        <i class="fas fa-th-list"></i> Catálogo
                    </button>
                    <a href="adminpedidos.php?accion=categorias_restaurante&id=<?= $r['id_restaurante'] ?>" class="btn-success" style="padding:5px 10px;font-size:12px;">
                        <i class="fas fa-folder"></i> Categorías
                    </a>
                    <a href="adminpedidos.php?accion=editar_restaurante&id=<?= $r['id_restaurante'] ?>" class="btn-secondary" style="padding:5px 10px;font-size:12px;"><i class="fas fa-edit"></i></a>
                    <button class="btn-danger" style="padding:5px 10px;font-size:12px;"
                        onclick="abrirModal('adminpedidos.php?accion=eliminar_restaurante&id=<?= $r['id_restaurante'] ?>','Eliminar restaurante','Solo se puede eliminar si no tiene pedidos.')">
                        <i class="fas fa-trash"></i>
                    </button>
                </div>
            </div>
        <?php endwhile; ?>
        </div>

        <div class="modal-overlay" id="modalCatalogo">
            <div class="modal-box" style="max-width:700px;width:95%;text-align:left;padding:30px;">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;">
                    <h3 style="margin:0;" id="tituloCatalogo">Catálogo</h3>
                    <button onclick="cerrarCatalogo()" style="background:none;border:none;font-size:22px;cursor:pointer;color:#888;">×</button>
                </div>
                <div id="catalogoContenido"><p style="color:#aaa;">Cargando...</p></div>
            </div>
        </div>


    <?php /* ══ CATEGORÍAS POR RESTAURANTE ══ */
    elseif ($accion == "categorias_restaurante" && isset($_GET['id'])):
        $id_rest_cat = intval($_GET['id']);
        $rest_data   = $conn->query("SELECT * FROM restaurantes WHERE id_restaurante=$id_rest_cat")->fetch_assoc();
        if (!$rest_data) { header("Location: adminpedidos.php?accion=restaurantes"); exit; }

        $cats_lista = $conn->prepare(
            "SELECT c.*, (SELECT COUNT(*) FROM productos p WHERE p.id_categoria=c.id_categoria) AS total_prod
             FROM categorias c WHERE c.id_restaurante=? ORDER BY c.nombre ASC"
        );
        $cats_lista->bind_param("i", $id_rest_cat); $cats_lista->execute();
        $cats_result = $cats_lista->get_result();
    ?>
        <?php if ($err_cat): ?><div class="alert-danger"><i class="fas fa-times-circle"></i> <?= htmlspecialchars($err_cat) ?></div><?php endif; ?>

        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;flex-wrap:wrap;gap:10px;">
            <div>
                <h3 style="margin:0;">Categorías de: <span style="color:var(--brand);"><?= htmlspecialchars($rest_data['nombre']) ?></span></h3>
                <small style="color:#888;">Las categorías son exclusivas de este restaurante.</small>
            </div>
            <a href="adminpedidos.php?accion=restaurantes" class="btn-secondary"><i class="fas fa-arrow-left"></i> Volver</a>
        </div>

        <div style="background:var(--bg);border-radius:10px;padding:18px;margin:18px 0;">
            <b style="font-size:13px;color:#555;display:block;margin-bottom:12px;"><i class="fas fa-folder-plus"></i> Agregar nueva categoría</b>
            <form method="POST" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
                <input type="hidden" name="id_restaurante_cat" value="<?= $id_rest_cat ?>">
                <div style="flex:1;min-width:160px;">
                    <label style="font-size:12px;font-weight:600;color:#555;">Nombre *</label>
                    <input type="text" name="nombre_cat" class="form-input" placeholder="Ej: Pizzas, Bebidas, Combos..." required style="margin-top:4px;">
                </div>
                <div style="flex:2;min-width:200px;">
                    <label style="font-size:12px;font-weight:600;color:#555;">Descripción</label>
                    <input type="text" name="descripcion_cat" class="form-input" placeholder="Descripción opcional..." style="margin-top:4px;">
                </div>
                <button type="submit" name="guardar_categoria" class="btn-primary" style="height:38px;"><i class="fas fa-plus"></i> Agregar</button>
            </form>
        </div>

        <?php if ($cats_result->num_rows === 0): ?>
        <div class="alert-info"><i class="fas fa-info-circle"></i> Este restaurante aún no tiene categorías. Agrega una arriba.</div>
        <?php else: ?>
        <table>
            <thead><tr><th>Nombre</th><th>Descripción</th><th>Productos</th><th>Acción</th></tr></thead>
            <tbody>
                <?php while ($cat = $cats_result->fetch_assoc()): ?>
                <tr>
                    <td><b><?= htmlspecialchars($cat['nombre']) ?></b></td>
                    <td><?= htmlspecialchars($cat['descripcion'] ?? '—') ?></td>
                    <td><?= $cat['total_prod'] ?> producto(s)</td>
                    <td>
                        <?php if ($cat['total_prod'] == 0): ?>
                        <button class="btn-danger" style="padding:5px 10px;font-size:12px;"
                            onclick="abrirModal('adminpedidos.php?accion=eliminar_categoria&id=<?= $cat['id_categoria'] ?>&rest_id=<?= $id_rest_cat ?>','Eliminar categoría','Solo se puede eliminar si no tiene productos.')">
                            <i class="fas fa-trash"></i>
                        </button>
                        <?php else: ?>
                        <span style="font-size:12px;color:#aaa;">Tiene productos</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php endif; ?>


    <?php /* ══ CREAR / EDITAR RESTAURANTE ══ */
    elseif ($accion == "crear_restaurante" || $accion == "editar_restaurante"):
        $id_r   = isset($_GET['id']) ? intval($_GET['id']) : 0;
        $r_data = ($id_r > 0) ? $conn->query("SELECT * FROM restaurantes WHERE id_restaurante=$id_r")->fetch_assoc() : null;
        if ($id_r > 0 && $r_data === null) { header("Location: adminpedidos.php?accion=restaurantes"); exit; }
    ?>
        <h3><?= $id_r>0?'Editar':'Nuevo' ?> Restaurante</h3>
        <?php if ($err_rest): ?><div class="alert-danger"><i class="fas fa-times-circle"></i> <?= htmlspecialchars($err_rest) ?></div><?php endif; ?>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="id_restaurante"  value="<?= $id_r ?>">
            <input type="hidden" name="imagen_actual_r" value="<?= htmlspecialchars($r_data['imagen'] ?? 'rest_default.jpg') ?>">
            <div class="form-group">
                <label>Nombre del restaurante *</label>
                <input name="nombre_r" class="form-input" value="<?= htmlspecialchars($r_data['nombre'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label>Descripción</label>
                <textarea name="descripcion_r" class="form-input" style="height:70px;resize:vertical;"><?= htmlspecialchars($r_data['descripcion'] ?? '') ?></textarea>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px;">
                <div class="form-group">
                    <label>Dirección</label>
                    <input name="direccion_r" class="form-input" value="<?= htmlspecialchars($r_data['direccion'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Teléfono</label>
                    <input name="telefono_r" class="form-input" value="<?= htmlspecialchars($r_data['telefono'] ?? '') ?>">
                </div>
            </div>
            <div class="form-group">
                <label>Imagen del restaurante <small style="color:#aaa;">(JPG, PNG, WEBP)</small></label>
                <img id="preview-img-r" src="<?= !empty($r_data['imagen'])?'imagenes/'.htmlspecialchars($r_data['imagen']):'' ?>" class="<?= !empty($r_data['imagen'])?'visible':'' ?>" onerror="this.style.display='none'"><br>
                <input type="file" name="imagen_r" accept="image/jpeg,image/png,image/webp" style="margin-top:8px;" onchange="previewImagenR(this)">
            </div>
            <div class="form-group">
                <label>
                    <input type="checkbox" name="activo_r" value="1" <?= ($r_data['activo'] ?? 1)?'checked':'' ?>>
                    Restaurante activo
                </label>
            </div>
            <div style="display:flex;gap:10px;margin-top:8px;">
                <button type="submit" name="guardar_restaurante" class="btn-primary"><i class="fas fa-save"></i> Guardar</button>
                <a href="adminpedidos.php?accion=restaurantes" class="btn-secondary">Cancelar</a>
            </div>
        </form>


    <?php /* ══ PEDIDOS ══ */
    elseif ($accion == "pedidos"):
        $bc          = trim($_GET['buscar_cliente'] ?? '');
        $fecha_desde = trim($_GET['fecha_desde']   ?? '');
        $fecha_hasta = trim($_GET['fecha_hasta']   ?? '');
        $filtro_est  = trim($_GET['filtro_estado'] ?? '');
        $filtro_rst  = intval($_GET['filtro_rest'] ?? 0);

        $sql_v = "SELECT pe.id_pedido, pe.total, pe.estado_pedido, pe.tipo_venta,
                         pe.cliente_tipo, pe.direccionEnvio,
                         DATE_FORMAT(pe.fecha_pedido,'%d/%m/%Y %H:%i') AS fecha_fmt,
                         COALESCE(pe.nombre_cliente, u.nombre, 'Cliente eliminado') AS cliente,
                         COALESCE(pa.metodo_pago,'No especificado') AS metodo_pago,
                         (SELECT GROUP_CONCAT(DISTINCT r.nombre SEPARATOR ', ')
                          FROM detalle_pedidos dp
                          JOIN productos p ON dp.id_producto = p.id_producto
                          JOIN restaurantes r ON p.id_restaurante = r.id_restaurante
                          WHERE dp.id_pedido = pe.id_pedido) AS restaurante,
                         rep.nombre AS repartidor_nombre
                  FROM pedidos pe
                  LEFT JOIN usuarios u      ON pe.id_usuario     = u.id_usuario
                  LEFT JOIN pagos pa        ON pe.id_pedido      = pa.id_pedido
                  LEFT JOIN repartidores rep ON pe.id_repartidor = rep.id_repartidor
                  WHERE 1=1";
        $tp = ""; $pp = [];
        if ($bc)          { $sql_v .= " AND COALESCE(pe.nombre_cliente,u.nombre,'') LIKE ?"; $tp .= "s"; $pp[] = "%$bc%"; }
        if ($fecha_desde) { $sql_v .= " AND DATE(pe.fecha_pedido) >= ?";                     $tp .= "s"; $pp[] = $fecha_desde; }
        if ($fecha_hasta) { $sql_v .= " AND DATE(pe.fecha_pedido) <= ?";                     $tp .= "s"; $pp[] = $fecha_hasta; }
        if ($filtro_est)  { $sql_v .= " AND pe.estado_pedido = ?";                           $tp .= "s"; $pp[] = $filtro_est; }
        if ($filtro_rst)  { 
            $sql_v .= " AND pe.id_pedido IN (SELECT dp.id_pedido FROM detalle_pedidos dp JOIN productos p ON dp.id_producto = p.id_producto WHERE p.id_restaurante = ?)"; 
            $tp .= "i"; $pp[] = $filtro_rst; 
        }
        $sql_v .= " ORDER BY pe.id_pedido DESC";

        $sv = $conn->prepare($sql_v);
        if ($tp) $sv->bind_param($tp, ...$pp);
        $sv->execute(); $pedidos = $sv->get_result();
    ?>
        <h3 style="margin:0 0 18px;">Gestión de Pedidos</h3>

        <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:20px;padding:16px;background:var(--bg);border-radius:10px;align-items:flex-end;">
            <input type="hidden" name="accion" value="pedidos">

            <div>
                <span class="filter-label">Cliente</span>
                <input type="text" name="buscar_cliente" placeholder="Buscar cliente..." value="<?= htmlspecialchars($bc) ?>" class="form-input" style="width:160px;margin-top:0;">
            </div>
            <div>
                <span class="filter-label">Desde</span>
                <input type="date" name="fecha_desde" value="<?= htmlspecialchars($fecha_desde) ?>" class="form-input" style="width:145px;margin-top:0;">
            </div>
            <div>
                <span class="filter-label">Hasta</span>
                <input type="date" name="fecha_hasta" value="<?= htmlspecialchars($fecha_hasta) ?>" class="form-input" style="width:145px;margin-top:0;">
            </div>
            <div>
                <span class="filter-label">Estado</span>
                <select name="filtro_estado" class="form-input" style="width:145px;margin-top:0;">
                    <option value="">Todos</option>
                    <?php foreach(['Preparando','En camino','Entregado','Cancelado'] as $est): ?>
                        <option value="<?= $est ?>" <?= $filtro_est===$est?'selected':'' ?>><?= $est ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <span class="filter-label">Restaurante</span>
                <select name="filtro_rest" class="form-input" style="width:165px;margin-top:0;">
                    <option value="0">Todos</option>
                    <?php foreach ($rests_all as $ra): ?>
                        <option value="<?= $ra['id_restaurante'] ?>" <?= $filtro_rst==$ra['id_restaurante']?'selected':'' ?>><?= htmlspecialchars($ra['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:flex;gap:6px;">
                <button type="submit" class="btn-primary"><i class="fas fa-search"></i> Filtrar</button>
                <?php if ($bc||$fecha_desde||$fecha_hasta||$filtro_est||$filtro_rst): ?>
                    <a href="adminpedidos.php?accion=pedidos" class="btn-secondary">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>

        <?php if ($pedidos->num_rows===0): ?>
            <div class="alert-info"><i class="fas fa-info-circle"></i> No se encontraron pedidos con esos filtros.</div>
        <?php else: ?>
        <table>
            <thead>
                <tr><th>ID</th><th>Cliente</th><th>Restaurantes</th><th>Repartidor</th><th>Fecha</th><th>Total</th><th>Estado</th><th>Acciones</th></tr>
            </thead>
            <tbody>
                <?php while ($row = $pedidos->fetch_assoc()):
                    $ec = 'estado-preparando';
                    if ($row['estado_pedido']=='En camino') $ec='estado-encamino';
                    if ($row['estado_pedido']=='Entregado') $ec='estado-entregado';
                    if ($row['estado_pedido']=='Cancelado') $ec='estado-cancelado';
                ?>
                <tr>
                    <td><b>#<?= $row['id_pedido'] ?></b></td>
                    <td><?= htmlspecialchars($row['cliente']) ?></td>
                    <td><small><i class="fas fa-store" style="color:var(--brand);"></i> <?= htmlspecialchars($row['restaurante'] ?? 'Varios') ?></small></td>
                    <td><small><i class="fas fa-motorcycle" style="color:#888;"></i> <?= htmlspecialchars($row['repartidor_nombre'] ?? 'Sin asignar') ?></small></td>
                    <td><?= $row['fecha_fmt'] ?></td>
                    <td><b>$<?= number_format($row['total'],2) ?></b></td>
                    <td><span class="badge <?= $ec ?>"><?= htmlspecialchars($row['estado_pedido']) ?></span></td>
                    <td style="white-space:nowrap;">
                        <form method="POST" style="display:inline-flex;gap:5px;align-items:center;">
                            <input type="hidden" name="id_pedido"       value="<?= $row['id_pedido'] ?>">
                            <input type="hidden" name="buscar_cliente"  value="<?= htmlspecialchars($bc) ?>">
                            <input type="hidden" name="fecha_desde"     value="<?= htmlspecialchars($fecha_desde) ?>">
                            <input type="hidden" name="fecha_hasta"     value="<?= htmlspecialchars($fecha_hasta) ?>">
                            <input type="hidden" name="filtro_estado"   value="<?= htmlspecialchars($filtro_est) ?>">
                            <input type="hidden" name="filtro_rest"     value="<?= $filtro_rst ?>">
                            <select name="estado" class="form-input" style="width:auto;padding:5px 8px;margin:0;">
                                <?php foreach(['Preparando','En camino','Entregado','Cancelado'] as $est): ?>
                                    <option <?= $row['estado_pedido']===$est?'selected':'' ?>><?= $est ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button name="actualizar_estado" class="btn-success" style="padding:5px 10px;">OK</button>
                        </form>
                        <a href="adminpedidos.php?accion=ver_pedido&id=<?= $row['id_pedido'] ?>" class="btn-secondary" style="margin-left:4px;padding:6px 10px;"><i class="fas fa-eye"></i></a>
                        <a href="adminpedidos.php?accion=imprimir_recibo&id=<?= $row['id_pedido'] ?>" target="_blank" class="btn-print" style="margin-left:4px;padding:6px 10px;"><i class="fas fa-print"></i></a>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php endif; ?>


    <?php /* ══ VER DETALLE DE PEDIDO ══ */
    elseif ($accion == "ver_pedido" && isset($_GET['id'])):
        $id_ped = intval($_GET['id']);
        $stmt  = $conn->prepare("SELECT dp.cantidad,dp.precioUnitario,dp.subtotal,p.nombre,p.imagen FROM detalle_pedidos dp INNER JOIN productos p ON dp.id_producto=p.id_producto WHERE dp.id_pedido=?");
        $stmt->bind_param("i",$id_ped); $stmt->execute(); $detalles=$stmt->get_result();
        $stmt2 = $conn->prepare(
            "SELECT DATE_FORMAT(pe.fecha_pedido,'%d/%m/%Y %H:%i') AS fecha,
                    pe.total, pe.estado_pedido, pe.tipo_venta, pe.direccionEnvio,
                    pe.cliente_tipo, pe.nombre_cliente, pe.telefono_cliente,
                    COALESCE(u.nombre,'')   AS u_nombre,
                    COALESCE(u.telefono,'') AS u_tel,
                    COALESCE(pa.metodo_pago,'No especificado') AS metodo_pago,
                    rep.nombre AS repartidor_nombre,
                    (SELECT GROUP_CONCAT(DISTINCT r.nombre SEPARATOR ', ')
                     FROM detalle_pedidos dp
                     JOIN productos p ON dp.id_producto = p.id_producto
                     JOIN restaurantes r ON p.id_restaurante = r.id_restaurante
                     WHERE dp.id_pedido = pe.id_pedido) AS restaurante
             FROM pedidos pe
             LEFT JOIN usuarios u     ON pe.id_usuario     = u.id_usuario
             LEFT JOIN pagos pa       ON pe.id_pedido      = pa.id_pedido
             LEFT JOIN repartidores rep ON pe.id_repartidor = rep.id_repartidor
             WHERE pe.id_pedido=?"
        );
        $stmt2->bind_param("i",$id_ped); $stmt2->execute(); $cab=$stmt2->get_result()->fetch_assoc();
        $cli_nombre = ($cab['cliente_tipo']==='manual')?$cab['nombre_cliente']:$cab['u_nombre'];
        $cli_tel    = ($cab['cliente_tipo']==='manual')?$cab['telefono_cliente']:$cab['u_tel'];
        $ec = 'estado-preparando';
        if ($cab['estado_pedido']=='En camino') $ec='estado-encamino';
        if ($cab['estado_pedido']=='Entregado') $ec='estado-entregado';
        if ($cab['estado_pedido']=='Cancelado') $ec='estado-cancelado';
    ?>
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:20px;flex-wrap:wrap;gap:10px;">
            <div>
                <h3 style="margin:0 0 6px;">Pedido #<?= $id_ped ?></h3>
                <small style="color:#888;line-height:2.2;">
                    <i class="fas fa-store" style="color:var(--brand);"></i> <b><?= htmlspecialchars($cab['restaurante'] ?? 'Varios') ?></b>
                    &mdash; <i class="fas fa-user"></i> <?= htmlspecialchars($cli_nombre) ?>
                    <?php if ($cli_tel): ?>&mdash; Tel: <?= htmlspecialchars($cli_tel) ?><?php endif; ?>
                    &mdash; <i class="fas fa-calendar"></i> <?= $cab['fecha'] ?>
                    &mdash; Pago: <b><?= htmlspecialchars($cab['metodo_pago']) ?></b>
                    &mdash; <?= $cab['tipo_venta']==='local'?'🏪 Recoger en local':'🛵 Envío a domicilio' ?>
                    &mdash; <i class="fas fa-motorcycle"></i> Repartidor: <b><?= htmlspecialchars($cab['repartidor_nombre'] ?? 'Sin asignar') ?></b>
                </small>
                <?php if (!empty($cab['direccionEnvio'])): ?>
                <br><small style="color:#888;"><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($cab['direccionEnvio']) ?></small>
                <?php endif; ?>
                <br><span class="badge <?= $ec ?>" style="margin-top:8px;display:inline-block;"><?= htmlspecialchars($cab['estado_pedido']) ?></span>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <a href="adminpedidos.php?accion=imprimir_recibo&id=<?= $id_ped ?>" target="_blank" class="btn-print"><i class="fas fa-print"></i> Imprimir</a>
                <a href="adminpedidos.php?accion=pedidos" class="btn-secondary"><i class="fas fa-arrow-left"></i> Volver</a>
            </div>
        </div>
        <?php if ($detalles->num_rows===0): ?>
            <div class="alert-info">Sin productos registrados.</div>
        <?php else: ?>
        <table>
            <thead><tr><th>Imagen</th><th>Producto</th><th>Cant.</th><th>P. Unitario</th><th>Subtotal</th></tr></thead>
            <tbody>
                <?php while ($d=$detalles->fetch_assoc()): ?>
                <tr>
                    <td><img src="imagenes/<?= htmlspecialchars($d['imagen']) ?>" width="45" height="45" style="object-fit:cover;border-radius:6px;border:1px solid #eee;" onerror="this.src='imagenes/default.jpg'"></td>
                    <td><?= htmlspecialchars($d['nombre']) ?></td>
                    <td><?= $d['cantidad'] ?></td>
                    <td>$<?= number_format($d['precioUnitario'],2) ?></td>
                    <td>$<?= number_format($d['subtotal'],2) ?></td>
                </tr>
                <?php endwhile; ?>
            </tbody>
            <tfoot>
                <tr style="background:#f9f9f9;"><td colspan="4" style="text-align:right;font-weight:bold;padding:15px;">Total:</td><td style="font-weight:bold;padding:15px;color:var(--brand);">$<?= number_format($cab['total'],2) ?></td></tr>
            </tfoot>
        </table>
        <?php endif; ?>


    <?php /* ══ CREAR / EDITAR PRODUCTO ══ */
    elseif ($accion == "crear_producto" || $accion == "editar_producto"):
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        $p  = ($id>0) ? $conn->query("SELECT * FROM productos WHERE id_producto=$id")->fetch_assoc() : null;
        if ($id>0 && $p===null) { header("Location: adminpedidos.php"); exit; }

        // Categorías del restaurante en edición
        $cats_edit    = [];
        $id_rest_edit = (int)($p['id_restaurante'] ?? 0);
        if ($id_rest_edit > 0) {
            $ce = $conn->prepare("SELECT id_categoria, nombre FROM categorias WHERE id_restaurante=? ORDER BY nombre ASC");
            $ce->bind_param("i", $id_rest_edit); $ce->execute();
            $cer = $ce->get_result();
            while ($cc = $cer->fetch_assoc()) $cats_edit[] = $cc;
            $ce->close();
        }
    ?>
        <h3><?= $id>0?'Editar':'Nuevo' ?> Producto</h3>
        <?php if ($err_prod): ?><div class="alert-danger"><i class="fas fa-times-circle"></i> <?= htmlspecialchars($err_prod) ?></div><?php endif; ?>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="id_producto"   value="<?= $id ?>">
            <input type="hidden" name="imagen_actual" value="<?= htmlspecialchars($p['imagen']??'default.jpg') ?>">

            <div class="form-group">
                <label>Nombre *</label>
                <input name="nombre" class="form-input" value="<?= htmlspecialchars($p['nombre']??'') ?>" required>
            </div>
            <div class="form-group">
                <label>Descripción</label>
                <textarea name="descripcion" class="form-input" style="height:80px;resize:vertical;"><?= htmlspecialchars($p['descripcion']??'') ?></textarea>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:15px;">
                <div class="form-group">
                    <label>Precio * ($)</label>
                    <input type="number" step="0.01" min="0.01" name="precio" class="form-input" value="<?= $p['precio']??'' ?>" required>
                </div>
                <div class="form-group">
                    <label>Restaurante *</label>
                    <select name="id_restaurante_prod" id="selectRestProd" class="form-input" required onchange="cargarCategorias(this.value)">
                        <option value="">— Selecciona —</option>
                        <?php foreach ($rests_all as $ra): ?>
                            <option value="<?= $ra['id_restaurante'] ?>" <?= ($p['id_restaurante']??0)==$ra['id_restaurante']?'selected':'' ?>>
                                <?= htmlspecialchars($ra['nombre']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label>Categoría <small style="color:#aaa;font-weight:400;">(categorías del restaurante seleccionado)</small></label>
                <select name="categoria" id="selectCategoriaProd" class="form-input">
                    <option value="0">Sin categoría</option>
                    <?php foreach ($cats_edit as $ca): ?>
                        <option value="<?= $ca['id_categoria'] ?>" <?= ($p['id_categoria']??0)==$ca['id_categoria']?'selected':'' ?>><?= htmlspecialchars($ca['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($id_rest_edit > 0 && empty($cats_edit)): ?>
                <small style="color:var(--brand);">Este restaurante no tiene categorías.
                    <a href="adminpedidos.php?accion=categorias_restaurante&id=<?= $id_rest_edit ?>" target="_blank">Crear categorías</a>
                </small>
                <?php elseif ($id_rest_edit == 0): ?>
                <small style="color:#aaa;">Selecciona un restaurante para ver sus categorías.</small>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label>Imagen del producto <small style="color:#aaa;">(JPG, PNG, WEBP o GIF)</small></label>
                <img id="preview-img" src="<?= !empty($p['imagen'])?'imagenes/'.htmlspecialchars($p['imagen']):'' ?>" class="<?= !empty($p['imagen'])?'visible':'' ?>" onerror="this.style.display='none'"><br>
                <input type="file" name="imagen" accept="image/jpeg,image/png,image/webp,image/gif" style="margin-top:8px;" onchange="previewImagen(this)">
                <small style="color:#aaa;display:block;margin-top:4px;"><?= $id>0?'Deja vacío para conservar la imagen actual.':'Sube una imagen del producto.' ?></small>
            </div>
            <div class="form-group">
                <label>
                    <input type="checkbox" name="disponible" value="1" <?= ($p['disponible']??1)?'checked':'' ?>>
                    Producto disponible (visible para pedidos)
                </label>
            </div>
            <div style="display:flex;gap:10px;margin-top:8px;">
                <button type="submit" name="guardar_producto" class="btn-primary"><i class="fas fa-save"></i> Guardar</button>
                <a href="adminpedidos.php" class="btn-secondary">Cancelar</a>
            </div>
        </form>


    <?php /* ══ USUARIOS ══ */
    elseif ($accion == "usuarios"):
        $bu = trim($_GET['buscar_u'] ?? '');
        if ($bu) {
            $stu = $conn->prepare("SELECT * FROM usuarios WHERE nombre LIKE ? OR correo LIKE ? ORDER BY id_usuario DESC");
            $pu  = "%$bu%"; $stu->bind_param("ss",$pu,$pu);
        } else {
            $stu = $conn->prepare("SELECT * FROM usuarios ORDER BY id_usuario DESC");
        }
        $stu->execute(); $usuarios = $stu->get_result();
    ?>
        <h3 style="margin:0 0 18px;">Usuarios registrados</h3>
        <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
            <input type="hidden" name="accion" value="usuarios">
            <input type="text" name="buscar_u" placeholder="Buscar por nombre o correo..." value="<?= htmlspecialchars($bu) ?>" class="form-input" style="width:280px;margin-top:0;">
            <button type="submit" class="btn-primary"><i class="fas fa-search"></i> Buscar</button>
            <?php if ($bu): ?><a href="adminpedidos.php?accion=usuarios" class="btn-secondary">Limpiar</a><?php endif; ?>
        </form>
        <?php if ($usuarios->num_rows===0): ?>
            <div class="alert-info">No hay usuarios registrados.</div>
        <?php else: ?>
        <table>
            <thead><tr><th>ID</th><th>Nombre</th><th>Correo</th><th>Teléfono</th><th>Dirección</th></tr></thead>
            <tbody>
                <?php while ($u = $usuarios->fetch_assoc()): ?>
                <tr>
                    <td><b>#<?= $u['id_usuario'] ?></b></td>
                    <td><?= htmlspecialchars($u['nombre']) ?></td>
                    <td><?= htmlspecialchars($u['correo'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($u['telefono'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($u['direccion'] ?? '—') ?></td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
        <?php endif; ?>

    <?php endif; ?>
    </div></div><script>
// ── Modal eliminar ──
function abrirModal(url, titulo, mensaje) {
    document.getElementById('btnConfirmar').href = url;
    document.getElementById('modalTitulo').textContent  = titulo  || 'Confirmar';
    document.getElementById('modalMensaje').textContent = mensaje || 'Esta acción no se puede deshacer.';
    document.getElementById('modalEliminar').classList.add('show');
}
function cerrarModal() { document.getElementById('modalEliminar').classList.remove('show'); }
document.getElementById('modalEliminar').addEventListener('click', function(e) {
    if (e.target === this) cerrarModal();
});

// ── Preview imagen producto ──
function previewImagen(input) {
    var img = document.getElementById('preview-img');
    if (!img || !input.files || !input.files[0]) return;
    var r = new FileReader();
    r.onload = function(e) { img.src=e.target.result; img.style.display='block'; img.classList.add('visible'); };
    r.readAsDataURL(input.files[0]);
}

// ── Preview imagen restaurante ──
function previewImagenR(input) {
    var img = document.getElementById('preview-img-r');
    if (!img || !input.files || !input.files[0]) return;
    var r = new FileReader();
    r.onload = function(e) { img.src=e.target.result; img.style.display='block'; img.classList.add('visible'); };
    r.readAsDataURL(input.files[0]);
}

// ── Cargar categorías del restaurante por AJAX ──
function cargarCategorias(id_rest) {
    var sel = document.getElementById('selectCategoriaProd');
    if (!sel) return;
    sel.innerHTML = '<option value="0">Cargando...</option>';
    if (!id_rest || id_rest == 0) { sel.innerHTML = '<option value="0">Sin categoría</option>'; return; }
    fetch('adminpedidos.php?accion=categorias_por_restaurante_ajax&id_rest=' + id_rest)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        sel.innerHTML = '<option value="0">Sin categoría</option>';
        if (data.length === 0) {
            sel.innerHTML += '<option disabled>— Sin categorías para este restaurante —</option>';
        } else {
            data.forEach(function(c) {
                var opt = document.createElement('option');
                opt.value = c.id; opt.textContent = c.nombre;
                sel.appendChild(opt);
            });
        }
    }).catch(function() { sel.innerHTML = '<option value="0">Error al cargar</option>'; });
}

// ── Modal catálogo del restaurante ──
function verCatalogo(id, nombre) {
    document.getElementById('tituloCatalogo').textContent = '📋 ' + nombre;
    document.getElementById('catalogoContenido').innerHTML = '<p style="color:#aaa;"><i class="fas fa-spinner fa-spin"></i> Cargando...</p>';
    document.getElementById('modalCatalogo').classList.add('show');
    fetch('adminpedidos.php?accion=productos_restaurante_ajax&id=' + id)
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data.length === 0) {
            document.getElementById('catalogoContenido').innerHTML = '<p style="color:#aaa;">Este restaurante no tiene productos aún.</p>';
            return;
        }
        var grupos = {};
        data.forEach(function(p) {
            if (!grupos[p.categoria]) grupos[p.categoria] = [];
            grupos[p.categoria].push(p);
        });
        var html = '';
        for (var cat in grupos) {
            html += '<h4 style="margin:16px 0 8px;color:var(--brand);font-size:13px;text-transform:uppercase;letter-spacing:.5px;">' + cat + '</h4>';
            html += '<table style="width:100%;border-collapse:collapse;"><thead><tr>'
                  + '<th style="font-size:11px;color:#888;padding:6px 8px;border-bottom:1px solid #eee;">Producto</th>'
                  + '<th style="font-size:11px;color:#888;padding:6px 8px;border-bottom:1px solid #eee;">Precio</th>'
                  + '<th style="font-size:11px;color:#888;padding:6px 8px;border-bottom:1px solid #eee;">Estado</th>'
                  + '</tr></thead><tbody>';
            grupos[cat].forEach(function(p) {
                var est = p.disponible
                    ? '<span style="background:#e8f8f0;color:#1a7a40;font-size:10px;font-weight:700;padding:2px 8px;border-radius:10px;">Disponible</span>'
                    : '<span style="background:#f0f0f0;color:#888;font-size:10px;font-weight:700;padding:2px 8px;border-radius:10px;">No disponible</span>';
                html += '<tr>'
                      + '<td style="padding:7px 8px;border-bottom:1px solid #f5f5f5;font-size:13px;"><b>' + p.nombre + '</b><br><small style="color:#888;">' + (p.descripcion||'') + '</small></td>'
                      + '<td style="padding:7px 8px;border-bottom:1px solid #f5f5f5;color:var(--brand);font-weight:600;">$' + p.precio.toFixed(2) + '</td>'
                      + '<td style="padding:7px 8px;border-bottom:1px solid #f5f5f5;">' + est + '</td></tr>';
            });
            html += '</tbody></table>';
        }
        document.getElementById('catalogoContenido').innerHTML = html;
    }).catch(function() {
        document.getElementById('catalogoContenido').innerHTML = '<p style="color:red;">Error al cargar el catálogo.</p>';
    });
}
function cerrarCatalogo() { document.getElementById('modalCatalogo').classList.remove('show'); }
var mc = document.getElementById('modalCatalogo');
if (mc) mc.addEventListener('click', function(e) { if (e.target===this) cerrarCatalogo(); });

// ── Polling: notificar nuevos pedidos cada 30s ──
var _ultimoId  = <?= (int)$ultimoPedidoActual ?>;
var _totalPend = <?= (int)$pedidosPend ?>;

function irAPedidos()  { window.location.href='adminpedidos.php?accion=pedidos'; }
function cerrarNotif(e){ e.stopPropagation(); document.getElementById('notifNuevoPedido').style.display='none'; }

function checkNuevosPedidos() {
    fetch('adminpedidos.php?accion=check_nuevos_pedidos_ajax')
    .then(function(r){ return r.json(); })
    .then(function(data){
        var nuevoUltimo = data.ultimo_id || 0;
        var nuevoTotal  = data.total     || 0;
        if (nuevoUltimo > _ultimoId && nuevoTotal > 0) {
            var notif = document.getElementById('notifNuevoPedido');
            document.getElementById('notifTexto').textContent = nuevoTotal===1
                ? '¡Nuevo pedido! (#'+nuevoUltimo+')'
                : '¡Tienes '+nuevoTotal+' pedidos preparando!';
            notif.style.display = 'block';
            var badge = document.getElementById('badgePendientes');
            if (badge) { badge.textContent = nuevoTotal; }
            else {
                var link = document.getElementById('linkPedidos');
                if (link) {
                    var nb = document.createElement('span');
                    nb.id='badgePendientes'; nb.className='badge-sidebar'; nb.textContent=nuevoTotal;
                    link.appendChild(nb);
                }
            }
            setTimeout(function(){ notif.style.display='none'; }, 8000);
            _ultimoId = nuevoUltimo;
        }
        _totalPend = nuevoTotal;
    }).catch(function(){});
}
setInterval(checkNuevosPedidos, 30000);
</script>
</body>
</html>