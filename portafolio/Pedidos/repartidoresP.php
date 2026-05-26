<?php
session_start();
// ✅ CORRECTO
if(!isset($_SESSION['id_repartidor'])) { header("Location: loginRepart.php"); exit; } // FIX: nombre correcto del archivo; exit; }

$conn = new mysqli("localhost","root","manchitas16","SwiftbiteDB",3306);
if($conn->connect_error) die("Error de conexión");
$conn->set_charset("utf8mb4");

$id_rep = $_SESSION['id_repartidor'];

// ── Lógica de estados ──
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_ped = intval($_POST['id_pedido']);

    if (isset($_POST['tomar'])) {
        // Solo tomar si el pedido sigue disponible (sin repartidor asignado y en estado Preparando)
        $conn->query("UPDATE pedidos SET id_repartidor = $id_rep, estado_pedido = 'En camino' WHERE id_pedido = $id_ped AND id_repartidor IS NULL AND estado_pedido = 'Preparando'");
    } 
    elseif (isset($_POST['rechazar'])) {
        // Devuelve el pedido a la bolsa (solo si lo tiene este repartidor)
        $conn->query("UPDATE pedidos SET id_repartidor = NULL, estado_pedido = 'Preparando' WHERE id_pedido = $id_ped AND id_repartidor = $id_rep AND estado_pedido = 'En camino'");
    } 
    elseif (isset($_POST['entregar'])) {
        // Marca como entregado
        $conn->query("UPDATE pedidos SET estado_pedido = 'Entregado' WHERE id_pedido = $id_ped AND id_repartidor = $id_rep AND estado_pedido = 'En camino'");
    }
    header("Location: repartidoresP.php"); exit;
}

// Verifica si el repartidor tiene un pedido activo (en curso)
$q_activo = $conn->query("
    SELECT pe.*,
           (SELECT GROUP_CONCAT(DISTINCT r.nombre SEPARATOR ', ')
            FROM detalle_pedidos dp
            JOIN productos p ON dp.id_producto = p.id_producto
            JOIN restaurantes r ON p.id_restaurante = r.id_restaurante
            WHERE dp.id_pedido = pe.id_pedido) AS restaurante
    FROM pedidos pe
    WHERE pe.id_repartidor = $id_rep AND pe.estado_pedido IN ('En camino', 'Preparando')
    LIMIT 1
");
$pedido_activo = $q_activo->fetch_assoc();

// Lista de pedidos disponibles si no tiene ninguno activo
$pendientes = null;
if (!$pedido_activo) {
    $pendientes = $conn->query("
        SELECT pe.*,
               (SELECT GROUP_CONCAT(DISTINCT r.nombre SEPARATOR ', ')
                FROM detalle_pedidos dp
                JOIN productos p ON dp.id_producto = p.id_producto
                JOIN restaurantes r ON p.id_restaurante = r.id_restaurante
                WHERE dp.id_pedido = pe.id_pedido) AS restaurante
        FROM pedidos pe
        WHERE pe.estado_pedido = 'Preparando' AND pe.id_repartidor IS NULL AND pe.tipo_venta = 'domicilio'
        ORDER BY pe.fecha_pedido ASC
    ");
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Panel de Repartidor</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root{--brand:#0984e3;--dark:#2d3436;--bg:#f4f7f6;--green:#27ae60;--orange:#f39c12;--red:#e74c3c;}
        *{box-sizing:border-box;margin:0;padding:0;}
        body{font-family:'Segoe UI',sans-serif;background:var(--bg);padding:20px;}
        .wrap{max-width:700px;margin:0 auto;}
        .header{display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;}
        .header h2{color:var(--dark);font-size:20px;}
        .btn-logout{background:var(--red);color:white;padding:8px 12px;text-decoration:none;border-radius:6px;font-size:13px;font-weight:600;}
        
        .card{background:white;border-radius:12px;margin-bottom:20px;overflow:hidden;box-shadow:0 3px 12px rgba(0,0,0,.06);padding:20px;}
        .card h3{margin-bottom:10px;font-size:18px;color:var(--dark);border-bottom:2px solid #eee;padding-bottom:10px;}
        
        .row{display:flex;justify-content:space-between;margin-bottom:8px;font-size:14px;color:#555;}
        .row strong{color:var(--dark);}
        
        .btn{width:100%;padding:12px;color:white;border:none;border-radius:6px;font-size:15px;font-weight:700;cursor:pointer;margin-top:10px;}
        .btn-green{background:var(--green);} .btn-green:hover{background:#219653;}
        .btn-blue{background:var(--brand);} .btn-blue:hover{background:#076bbd;}
        .btn-red{background:white;color:var(--red);border:2px solid var(--red);} .btn-red:hover{background:#fdecea;}

        .empty{text-align:center;padding:50px;color:#aaa;font-size:16px;}
        .empty i{font-size:40px;display:block;margin-bottom:14px;color:#ddd;}
        .badge{padding:4px 8px;border-radius:10px;font-size:11px;font-weight:bold;color:white;}
    </style>
</head>
<body>
<div class="wrap">
    <div class="header">
        <h2><i class="fas fa-motorcycle" style="color:var(--brand);"></i> ¡Hola, <?= htmlspecialchars($_SESSION['rep_nombre']) ?>!</h2>
        <a href="logoutRepart.php" class="btn-logout"><i class="fas fa-sign-out-alt"></i> Salir</a>
    </div>

    <?php if ($pedido_activo): ?>
        <div class="card" style="border:2px solid var(--brand);">
            <h3 style="color:var(--brand);"><i class="fas fa-route"></i> Tienes un pedido en curso</h3>
            <div class="row"><strong>N° Pedido:</strong> <span>#<?= $pedido_activo['id_pedido'] ?></span></div>
            <div class="row"><strong>Cliente:</strong> <span><?= htmlspecialchars($pedido_activo['nombre_cliente'] ?? 'Cliente Registrado') ?></span></div>
            <div class="row"><strong>Teléfono:</strong> <span><?= htmlspecialchars($pedido_activo['telefono_cliente'] ?? 'No registrado') ?></span></div>
            <div class="row"><strong>Cobro Total:</strong> <span style="color:var(--green);font-weight:bold;">$<?= number_format($pedido_activo['total'],2) ?></span></div>
            <div class="row"><strong>Restaurantes:</strong> <span><?= htmlspecialchars($pedido_activo['restaurante'] ?? 'Varios') ?></span></div>
            
            <div style="background:#f9f9f9;padding:12px;border-radius:8px;margin-top:14px;border:1px solid #eee;">
                <strong><i class="fas fa-map-marker-alt" style="color:var(--red);"></i> Dirección de entrega:</strong><br>
                <span style="font-size:14px;color:#555;"><?= htmlspecialchars($pedido_activo['direccionEnvio']) ?></span>
            </div>

            <form method="POST" style="margin-top:20px;display:flex;gap:10px;flex-direction:column;">
                <input type="hidden" name="id_pedido" value="<?= $pedido_activo['id_pedido'] ?>">
                <button type="submit" name="entregar" class="btn btn-green"><i class="fas fa-check-circle"></i> Marcar como Entregado</button>
                <button type="submit" name="rechazar" class="btn btn-red"><i class="fas fa-times"></i> Rechazar (Devolver a bolsa)</button>
            </form>
        </div>
    <?php else: ?>
        <div class="card">
            <h3><i class="fas fa-clipboard-list"></i> Pedidos disponibles</h3>
            <?php if ($pendientes && $pendientes->num_rows === 0): ?>
                <div class="empty">
                    <i class="fas fa-mug-hot"></i>
                    No hay pedidos disponibles ahora mismo.<br><small>Espera a que ingresen nuevas órdenes.</small>
                </div>
            <?php else: ?>
                <?php while ($p = $pendientes->fetch_assoc()): ?>
                    <div style="border:1px solid #eee;padding:15px;border-radius:8px;margin-bottom:15px;">
                        <div class="row"><strong>Pedido #<?= $p['id_pedido'] ?></strong> <span class="badge" style="background:var(--orange);">Preparando</span></div>
                        <div class="row"><strong>Total a cobrar:</strong> <span style="font-weight:bold;">$<?= number_format($p['total'],2) ?></span></div>
                        <div class="row"><strong>Restaurantes:</strong> <span><?= htmlspecialchars($p['restaurante'] ?? 'Varios') ?></span></div>
                        <div style="font-size:13px;color:#666;margin-top:8px;">
                            <i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($p['direccionEnvio']) ?>
                        </div>
                        <form method="POST">
                            <input type="hidden" name="id_pedido" value="<?= $p['id_pedido'] ?>">
                            <button type="submit" name="tomar" class="btn btn-blue"><i class="fas fa-hand-holding-usd"></i> Tomar este pedido</button>
                        </form>
                    </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<script>
    // Función para "congelar" el historial
    function bloquearRetroceso() {
        window.history.pushState(null, "", window.location.href);
        window.onpopstate = function () {
            window.history.pushState(null, "", window.location.href);
            // Opcional: Podés tirar una alerta
            alert("No se puede realizar esta accion");
        };
    }

    // Ejecutar al cargar la página
    bloquearRetroceso();
</script>
</body>
</html>