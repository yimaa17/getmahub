<?php
session_start();
if(!isset($_SESSION['id_usuario'])){ header("Location: login_sb.php"); exit; }

$conn = new mysqli("localhost","root","manchitas16","SwiftbiteDB",3306);
if($conn->connect_error) die("Error de conexión");

$id_u = intval($_SESSION['id_usuario']);

// Pedidos extrayendo los restaurantes concatenados
$stmt = $conn->prepare("
    SELECT pe.id_pedido,
           DATE_FORMAT(pe.fecha_pedido,'%d/%m/%Y %H:%i') AS fecha,
           pe.total, pe.estado_pedido, pe.direccionEnvio,
           (SELECT GROUP_CONCAT(DISTINCT r.nombre SEPARATOR ', ')
            FROM detalle_pedidos dp
            JOIN productos p ON dp.id_producto = p.id_producto
            JOIN restaurantes r ON p.id_restaurante = r.id_restaurante
            WHERE dp.id_pedido = pe.id_pedido) AS restaurante,
           pa.metodo_pago
    FROM pedidos pe
    LEFT JOIN pagos pa ON pe.id_pedido = pa.id_pedido
    WHERE pe.id_usuario = ?
    ORDER BY pe.fecha_pedido DESC
");
$stmt->bind_param("i",$id_u);
$stmt->execute();
$pedidos = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Mis Pedidos | Swiftbite</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root{--brand:#e17055;--dark:#2d3436;--bg:#f4f7f6;--green:#27ae60;--orange:#f39c12;--red:#e74c3c;}
        *{box-sizing:border-box;margin:0;padding:0;}
        body{font-family:'Segoe UI',sans-serif;background:var(--bg);padding:30px 20px;}
        .wrap{max-width:820px;margin:0 auto;}
        .back{color:var(--brand);text-decoration:none;font-weight:600;font-size:13px;display:inline-block;margin-bottom:18px;}
        h2{font-size:22px;color:var(--dark);margin-bottom:22px;}
        .pedido{background:white;border-radius:12px;margin-bottom:20px;overflow:hidden;box-shadow:0 3px 12px rgba(0,0,0,.06);}
        .ped-head{background:var(--dark);color:white;padding:14px 18px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;}
        .ped-head .info small{font-size:11px;opacity:.7;display:block;margin-top:2px;}
        .badge{padding:5px 12px;border-radius:20px;font-size:11px;font-weight:700;color:white;}
        .Preparando{background:var(--orange);}
        .En\ camino{background:#0984e3;}
        .Entregado{background:var(--green);}
        .Cancelado{background:var(--red);}
        .total{font-weight:700;font-size:15px;}
        .rest-tag{font-size:11px;opacity:.7;}
        .ped-body{padding:16px 18px;}
        .item-row{display:flex;justify-content:space-between;padding:7px 0;border-bottom:1px dashed #eee;font-size:14px;}
        .item-row:last-child{border:none;}
        .dir{font-size:12px;color:#888;margin-top:10px;}
        .empty{text-align:center;padding:60px;background:white;border-radius:12px;color:#aaa;font-size:16px;}
        .empty i{font-size:40px;display:block;margin-bottom:14px;color:#ddd;}
    </style>
</head>
<body>
<div class="wrap">
    <a href="index_sb.php" class="back">← Volver al inicio</a>
    <h2><i class="fas fa-box" style="color:var(--brand);"></i> Mis Pedidos</h2>

    <?php if($pedidos->num_rows === 0): ?>
        <div class="empty"><i class="fas fa-shopping-bag"></i>No tienes pedidos registrados aún.</div>
    <?php else: ?>
        <?php while($ped=$pedidos->fetch_assoc()): ?>
        <div class="pedido">
            <div class="ped-head">
                <div class="info">
                    <strong>Pedido #<?= $ped['id_pedido'] ?></strong>
                    <small><?= $ped['fecha'] ?></small>
                    <small class="rest-tag"><i class="fas fa-store"></i> <?= htmlspecialchars($ped['restaurante'] ?? 'Varios') ?></small>
                </div>
                <span class="badge <?= htmlspecialchars($ped['estado_pedido']) ?>">
                    <?= htmlspecialchars($ped['estado_pedido']) ?>
                </span>
                <div class="total">$<?= number_format($ped['total'],2) ?></div>
            </div>
            <div class="ped-body">
                <?php
                $sd=$conn->prepare("SELECT dp.cantidad,dp.subtotal,p.nombre FROM detalle_pedidos dp JOIN productos p ON dp.id_producto=p.id_producto WHERE dp.id_pedido=?");
                $idp=$ped['id_pedido'];
                $sd->bind_param("i",$idp); $sd->execute();
                $det=$sd->get_result();
                if($det->num_rows===0): ?>
                    <p style="color:#aaa;font-size:13px;">Sin detalle de productos.</p>
                <?php else: while($d=$det->fetch_assoc()): ?>
                    <div class="item-row">
                        <span><?= $d['cantidad'] ?>x <?= htmlspecialchars($d['nombre']) ?></span>
                        <span>$<?= number_format($d['subtotal'],2) ?></span>
                    </div>
                <?php endwhile; endif; ?>
                <?php if(!empty($ped['direccionEnvio'])): ?>
                    <p class="dir"><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($ped['direccionEnvio']) ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php endwhile; ?>
    <?php endif; ?>
</div>
</body>
</html>