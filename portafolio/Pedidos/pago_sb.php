<?php
session_start();
if(!isset($_SESSION['id_usuario'])){ header("Location: login_sb.php"); exit; }

$conn = new mysqli("localhost","root","manchitas16","SwiftbiteDB",3306);
if($conn->connect_error) die("Error de conexión");
$id_u = $_SESSION['id_usuario'];

// Datos del usuario
$user = $conn->query("SELECT * FROM usuarios WHERE id_usuario=$id_u")->fetch_assoc();

// Carrito
$carro = $conn->query("SELECT id_carrito FROM carrito WHERE id_usuario=$id_u")->fetch_assoc();
if(!$carro){ echo "<script>alert('Tu carrito está vacío.');window.location='index_sb.php';</script>"; exit; }
$id_c = $carro['id_carrito'];

// Ítems del carrito
$res = $conn->query("SELECT p.id_producto,p.nombre,p.precio,p.imagen,ic.cantidad
                     FROM item_carro ic
                     JOIN productos p ON p.id_producto=ic.id_producto
                     WHERE ic.id_carrito=$id_c");

if($res->num_rows === 0){ header("Location: index_sb.php"); exit; }

$COSTO_ENVIO = 1.00;
$items = []; $subtotal = 0;
while($r=$res->fetch_assoc()){
    $r['sub'] = $r['precio']*$r['cantidad'];
    $subtotal += $r['sub'];
    $items[] = $r;
}
$totalFinal = $subtotal + $COSTO_ENVIO;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Confirmar Pedido | Swiftbite</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root{--brand:#e17055;--dark:#1a1a1a;--bg:#f4f7f6;--green:#27ae60;}
        *{box-sizing:border-box;margin:0;padding:0;}
        body{font-family:'Segoe UI',sans-serif;background:var(--bg);padding:40px 20px;}
        .wrap{max-width:880px;margin:0 auto;display:grid;grid-template-columns:1fr 340px;gap:28px;}
        .card{background:white;padding:26px;border-radius:14px;box-shadow:0 4px 16px rgba(0,0,0,.05);}
        h2{font-size:18px;color:var(--dark);border-bottom:2px solid var(--bg);padding-bottom:10px;margin-bottom:18px;}
        .fg{margin-bottom:14px;}
        .fg label{display:block;font-size:13px;font-weight:600;color:#555;margin-bottom:4px;}
        .fg input{width:100%;padding:10px 12px;border:1px solid #ddd;border-radius:6px;font-size:14px;font-family:inherit;}
        .fg input:focus{outline:none;border-color:var(--brand);}
        .grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
        .btn-confirmar{width:100%;background:var(--brand);color:white;border:none;padding:14px;border-radius:8px;font-weight:bold;font-size:16px;cursor:pointer;font-family:inherit;transition:.2s;margin-top:6px;}
        .btn-confirmar:hover{background:#c0392b;}
        .row-sum{display:flex;justify-content:space-between;font-size:14px;margin-bottom:8px;}
        .row-total{display:flex;justify-content:space-between;font-size:17px;font-weight:800;border-top:2px solid var(--bg);padding-top:12px;margin-top:8px;}
        .row-total span:last-child{color:var(--brand);}
        .envio-tag{background:#fff8e1;color:#7d5a00;border:1px solid #f3d06e;border-radius:6px;padding:8px 12px;font-size:13px;display:flex;align-items:center;gap:8px;margin-bottom:14px;}
        .metodo-box{background:#f0faf4;border:1px solid #a8d8b9;border-radius:8px;padding:14px 16px;display:flex;align-items:center;gap:12px;margin-top:10px;}
        .metodo-box i{font-size:22px;color:var(--green);}
        .metodo-box p{font-size:13px;color:#2c5f3e;font-weight:600;margin:0;}
        .metodo-box small{color:#555;font-size:12px;}
        .back{display:inline-block;margin-bottom:20px;color:var(--brand);text-decoration:none;font-weight:600;font-size:13px;}
    </style>
</head>
<body>

<div style="max-width:880px;margin:0 auto 14px;">
    <a href="index_sb.php" class="back">← Volver al inicio</a>
</div>

<div class="wrap">
    <div class="card">
        <h2><i class="fas fa-map-marker-alt"></i> Datos de Entrega</h2>
        <form method="POST" id="formPago">
            <div class="fg">
                <label>Dirección exacta *</label>
                <input name="direccion" required value="<?= htmlspecialchars($user['direccion'] ?? '') ?>" placeholder="Calle, pasaje, # de casa">
            </div>
            <div class="fg">
                <label>Punto de referencia *</label>
                <input name="referencia" required placeholder="Ej: frente al parque">
            </div>
            <div class="grid2">
                <div class="fg"><label>Municipio *</label><input name="municipio" required></div>
                <div class="fg"><label>Departamento *</label><input name="departamento" required></div>
            </div>
            <div class="fg">
                <label>Teléfono de contacto *</label>
                <input name="telefono" required value="<?= htmlspecialchars($user['telefono'] ?? '') ?>" placeholder="7777-7777">
            </div>

            <h2 style="margin-top:22px;"><i class="fas fa-money-bill-wave"></i> Método de Pago</h2>
            <div class="metodo-box">
                <i class="fas fa-hand-holding-usd"></i>
                <div>
                    <p>Efectivo / Contra entrega</p>
                    <small>Pagas en efectivo cuando llegue tu pedido.</small>
                </div>
            </div>

            <button type="submit" name="confirmar" class="btn-confirmar" style="margin-top:24px;">
                <i class="fas fa-check-circle"></i> CONFIRMAR PEDIDO
            </button>
        </form>
    </div>

    <div class="card" style="height:fit-content;">
        <h2>Resumen del pedido</h2>
        <div class="envio-tag">
            <i class="fas fa-motorcycle"></i>
            <span>Costo de envío fijo: <strong>$<?= number_format($COSTO_ENVIO,2) ?></strong></span>
        </div>
        <?php foreach($items as $it): ?>
        <div class="row-sum">
            <span><?= $it['cantidad'] ?>x <?= htmlspecialchars($it['nombre']) ?></span>
            <span>$<?= number_format($it['sub'],2) ?></span>
        </div>
        <?php endforeach; ?>
        <div class="row-sum" style="color:#888;">
            <span>Subtotal</span><span>$<?= number_format($subtotal,2) ?></span>
        </div>
        <div class="row-sum" style="color:#888;">
            <span>Envío</span><span>$<?= number_format($COSTO_ENVIO,2) ?></span>
        </div>
        <div class="row-total">
            <span>Total</span><span>$<?= number_format($totalFinal,2) ?></span>
        </div>
        <p style="font-size:11px;color:#aaa;text-align:center;margin-top:14px;">Al confirmar aceptas los términos de servicio de Swiftbite.</p>
    </div>
</div>

<?php
if(isset($_POST['confirmar'])){
    $dir    = trim($_POST['direccion']   ?? '');
    $ref    = trim($_POST['referencia']  ?? '');
    $tel    = trim($_POST['telefono']    ?? '');
    $mun    = trim($_POST['municipio']   ?? '');
    $dep    = trim($_POST['departamento']?? '');

    if($dir===''||$ref===''||$tel===''||$mun===''||$dep===''){
        echo "<script>alert('Por favor completa todos los campos.');</script>";
    } else {
        $dirCompleta = "Dir: $dir | Ref: $ref | Mun: $mun | Dep: $dep | Tel: $tel";
        $conn->begin_transaction();
        try{
            // 1. Insertar pedido (sin el id_restaurante que fue eliminado)
            $sp = $conn->prepare("INSERT INTO pedidos(total,direccionEnvio,id_usuario,estado_pedido,tipo_venta,cliente_tipo) VALUES(?,?,?,'Preparando','domicilio','registrado')");
            $sp->bind_param("dsi",$totalFinal,$dirCompleta,$id_u); // FIX: estado/tipo explícitos
            $sp->execute();
            $id_ped = $conn->insert_id;

            // 2. Detalle del pedido
            $sd = $conn->prepare("INSERT INTO detalle_pedidos(cantidad,precioUnitario,subtotal,id_pedido,id_producto) VALUES(?,?,?,?,?)");
            foreach($items as $it){
                $sub = $it['precio']*$it['cantidad'];
                $sd->bind_param("iddii",$it['cantidad'],$it['precio'],$sub,$id_ped,$it['id_producto']);
                $sd->execute();
            }

            // 3. Registro de pago
            $metodo = "Contra entrega";
            $spago = $conn->prepare("INSERT INTO pagos(monto,metodo_pago,estado_pago,id_pedido) VALUES(?,?,'Pendiente',?)");
            $spago->bind_param("dsi",$totalFinal,$metodo,$id_ped);
            $spago->execute();

            // 4. Vaciar carrito
            $conn->query("DELETE FROM item_carro WHERE id_carrito=$id_c");

            $conn->commit();
            echo "<script>alert('¡Pedido #$id_ped realizado con éxito!\\n\\nTe esperamos para la entrega. Recuerda tener el efectivo listo.\\n\\n¡Gracias por usar Swiftbite!');window.location='index_sb.php';</script>";
        } catch(Exception $e){
            $conn->rollback();
            echo "<script>alert('Error al procesar: ".addslashes($e->getMessage())."');</script>";
        }
    }
}
?>
</body>
</html>