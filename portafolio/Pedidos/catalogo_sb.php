<?php
session_start();
$conn = new mysqli("localhost","root","manchitas16","SwiftbiteDB",3306);
if($conn->connect_error) die("Error de conexión");
$conn->set_charset("utf8mb4");

$id_rest = intval($_GET['id_restaurante'] ?? 0);
if($id_rest <= 0){ header("Location: index_sb.php"); exit; }

// Datos del restaurante
$rest = $conn->query("SELECT * FROM restaurantes WHERE id_restaurante=$id_rest AND activo=1")->fetch_assoc();
if(!$rest){ header("Location: index_sb.php"); exit; }

$buscar    = trim($_GET['buscar']   ?? '');
$id_cat    = intval($_GET['categoria'] ?? 0);

// Categorías del restaurante
$cats = $conn->query("SELECT * FROM categorias WHERE id_restaurante=$id_rest ORDER BY nombre ASC");

// Consulta de productos
$sql  = "SELECT * FROM productos WHERE id_restaurante=$id_rest AND disponible=1";
$params=[]; $tipos="";
if($buscar!==''){$sql.=" AND nombre LIKE ?";$tipos.="s";$params[]="%$buscar%";}
if($id_cat>0){ $sql.=" AND id_categoria=?"; $tipos.="i"; $params[]=$id_cat; }
$sql.=" ORDER BY nombre ASC";

$stmt=$conn->prepare($sql);
if($tipos) $stmt->bind_param($tipos,...$params);
$stmt->execute();
$productos=$stmt->get_result();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= htmlspecialchars($rest['nombre']) ?> | Swiftbite</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root{--brand:#e17055;--dark:#2d3436;--bg:#f4f7f6;--red:#e74c3c;}
        *{box-sizing:border-box;margin:0;padding:0;}
        body{font-family:'Segoe UI',sans-serif;background:var(--bg);padding-top:70px;}
        .navbar{position:fixed;top:0;left:0;right:0;height:70px;background:white;display:flex;align-items:center;justify-content:space-between;padding:0 5%;box-shadow:0 2px 10px rgba(0,0,0,.08);z-index:1000;}
        .brand{font-size:22px;font-weight:900;color:var(--brand);text-decoration:none;}
        .nav-tools{display:flex;gap:18px;align-items:center;}
        .nav-btn{background:none;border:none;font-size:20px;cursor:pointer;color:var(--dark);text-decoration:none;position:relative;}
        #contadorCarrito{position:absolute;top:-8px;right:-12px;background:var(--red);color:white;font-size:11px;padding:2px 6px;border-radius:50%;}

        /* Cabecera restaurante */
        .rest-header{background:var(--dark);color:white;padding:30px 5%;display:flex;align-items:center;gap:20px;}
        .rest-header img{width:80px;height:80px;object-fit:cover;border-radius:12px;border:3px solid rgba(255,255,255,.2);}
        .rest-header h1{font-size:24px;margin-bottom:4px;}
        .rest-header p{font-size:14px;opacity:.8;}

        /* Filtros */
        .filtros{max-width:1100px;margin:22px auto 0;padding:0 20px;display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;}
        .filtros form{display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;}
        .filtros input,.filtros select{padding:9px 12px;border:1px solid #ddd;border-radius:7px;font-size:14px;outline:none;}
        .filtros input:focus,.filtros select:focus{border-color:var(--brand);}
        .btn-f{padding:9px 16px;background:var(--brand);color:white;border:none;border-radius:7px;cursor:pointer;font-size:14px;}
        .btn-f:hover{background:#c0392b;}
        .btn-clear{padding:9px 14px;background:#eee;color:#555;border:none;border-radius:7px;cursor:pointer;font-size:13px;text-decoration:none;}

        /* Grid productos */
        .container{max-width:1100px;margin:22px auto 40px;padding:0 20px;}
        .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:20px;}
        .card{background:white;border-radius:12px;overflow:hidden;box-shadow:0 3px 10px rgba(0,0,0,.06);display:flex;flex-direction:column;}
        .card img{width:100%;height:190px;object-fit:contain;padding:10px;background:#fafafa;}
        .card-body{padding:14px;flex:1;display:flex;flex-direction:column;justify-content:space-between;text-align:center;}
        .card-body h3{font-size:15px;margin-bottom:6px;}
        .card-body .desc{font-size:12px;color:#888;margin-bottom:10px;}
        .card-body .precio{font-size:18px;font-weight:700;color:var(--brand);margin-bottom:12px;}
        .btn-add{background:var(--dark);color:white;border:none;padding:10px;cursor:pointer;font-weight:600;width:100%;font-size:13px;transition:.2s;}
        .btn-add:hover{background:var(--brand);}
        .btn-add.ok{background:#27ae60;}
        .sin-prod{text-align:center;padding:60px;color:#aaa;font-size:16px;background:white;border-radius:12px;}

        /* Panel carrito */
        #carritoPanel{position:fixed;top:0;right:-400px;width:380px;height:100%;background:white;box-shadow:-5px 0 20px rgba(0,0,0,.15);transition:.35s;z-index:2000;padding:25px;overflow-y:auto;}
        #carritoPanel.abierto{right:0;}
        .overlay{position:fixed;inset:0;background:rgba(0,0,0,.45);display:none;z-index:1500;}
        .itemCarrito{display:flex;align-items:center;gap:14px;padding:12px 0;border-bottom:1px solid #eee;}
        .img-carrito{width:65px;height:65px;object-fit:contain;border-radius:8px;background:#f9f9f9;flex-shrink:0;}
        .controles-cantidad{display:flex;align-items:center;gap:8px;margin-top:6px;}
        .controles-cantidad button{width:28px;height:28px;border-radius:50%;border:1px solid #ddd;background:white;cursor:pointer;font-size:16px;}
        .btn-pago{width:100%;padding:13px;background:var(--brand);color:white;border:none;border-radius:8px;font-weight:bold;cursor:pointer;margin-top:18px;font-size:15px;}
        .btn-pago:disabled{background:#ccc;cursor:not-allowed;}
    </style>
</head>
<body>

<div class="overlay" id="overlay" onclick="cerrarCarrito()"></div>

<nav class="navbar">
    <a href="index_sb.php" class="brand">🍔 Swiftbite</a>
    <div class="nav-tools">
        <?php if(isset($_SESSION['id_usuario'])): ?>
            <a href="mis_pedidos_sb.php" class="nav-btn"><i class="fas fa-box"></i></a>
            <a href="logout_sb.php" class="nav-btn" style="color:var(--red);"><i class="fas fa-sign-out-alt"></i></a>
        <?php else: ?>
            <a href="login_sb.php" class="nav-btn"><i class="fas fa-user-circle"></i></a>
        <?php endif; ?>
        <button class="nav-btn" onclick="abrirCarrito()">🛒<span id="contadorCarrito">0</span></button>
    </div>
</nav>

<!-- Cabecera del restaurante -->
<div class="rest-header">
    <img src="imagenes/<?= htmlspecialchars($rest['imagen']) ?>" onerror="this.src='imagenes/rest_default.jpg'" alt="">
    <div>
        <h1><?= htmlspecialchars($rest['nombre']) ?></h1>
        <p><?= htmlspecialchars($rest['descripcion'] ?? '') ?></p>
        <?php if($rest['telefono']): ?>
            <p style="font-size:13px;margin-top:4px;opacity:.7;"><i class="fas fa-phone"></i> <?= htmlspecialchars($rest['telefono']) ?></p>
        <?php endif; ?>
    </div>
</div>

<!-- Filtros -->
<div class="filtros">
    <form method="GET">
        <input type="hidden" name="id_restaurante" value="<?= $id_rest ?>">
        <?php if($cats->num_rows > 0): ?>
        <select name="categoria">
            <option value="0">Todas las categorías</option>
            <?php while($c=$cats->fetch_assoc()): ?>
                <option value="<?= $c['id_categoria'] ?>" <?= $id_cat==$c['id_categoria']?'selected':'' ?>>
                    <?= htmlspecialchars($c['nombre']) ?>
                </option>
            <?php endwhile; ?>
        </select>
        <?php endif; ?>
        <input type="text" name="buscar" placeholder="Buscar plato..." value="<?= htmlspecialchars($buscar) ?>">
        <button type="submit" class="btn-f"><i class="fas fa-search"></i> Buscar</button>
        <?php if($buscar||$id_cat): ?>
            <a href="catalogo_sb.php?id_restaurante=<?= $id_rest ?>" class="btn-clear">Limpiar</a>
        <?php endif; ?>
    </form>
    <a href="index_sb.php" style="font-size:13px;color:var(--brand);text-decoration:none;margin-left:auto;">← Restaurantes</a>
</div>

<!-- Productos -->
<div class="container">
    <?php if($productos->num_rows === 0): ?>
        <div class="sin-prod"><i class="fas fa-search" style="font-size:36px;display:block;margin-bottom:14px;"></i>No hay productos disponibles.</div>
    <?php else: ?>
    <div class="grid">
        <?php while($p=$productos->fetch_assoc()): ?>
        <div class="card">
            <img src="imagenes/<?= htmlspecialchars($p['imagen']) ?>" onerror="this.src='imagenes/default.jpg'" alt="<?= htmlspecialchars($p['nombre']) ?>">
            <div class="card-body">
                <div>
                    <h3><?= htmlspecialchars($p['nombre']) ?></h3>
                    <p class="desc"><?= htmlspecialchars($p['descripcion'] ?? '') ?></p>
                    <p class="precio">$<?= number_format($p['precio'],2) ?></p>
                </div>
                <button class="btn-add" onclick="agregarCarrito(<?= $p['id_producto'] ?>, this)">Agregar</button>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Panel carrito -->
<div id="carritoPanel">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;">
        <h2 style="margin:0;font-size:18px;">Mi Carrito</h2>
        <button onclick="cerrarCarrito()" style="background:none;border:none;font-size:24px;cursor:pointer;">&times;</button>
    </div>
    <div id="contenidoCarrito"></div>
</div>

<script>
let _totalItems=0;
function abrirCarrito(){document.getElementById('carritoPanel').classList.add('abierto');document.getElementById('overlay').style.display='block';cargarCarrito();}
function cerrarCarrito(){document.getElementById('carritoPanel').classList.remove('abierto');document.getElementById('overlay').style.display='none';}
function cargarCarrito(){
    fetch('carrito_sb.php').then(r=>r.json()).then(data=>{
        document.getElementById('contenidoCarrito').innerHTML=data.html;
        document.getElementById('contadorCarrito').innerText=data.cantidad;
        _totalItems=data.cantidad;
    });
}
function agregarCarrito(id,btn){
    if(btn){btn.disabled=true;btn.innerText='...';}
    fetch('carrito_sb.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'accion=agregar&id='+id})
        .then(r=>r.json()).then(()=>{
            cargarCarrito();abrirCarrito();
            if(btn){btn.classList.add('ok');btn.innerText='✓ Agregado';setTimeout(()=>{btn.classList.remove('ok');btn.innerText='Agregar';btn.disabled=false;},1400);}
        }).catch(()=>{if(btn){btn.disabled=false;btn.innerText='Agregar';}});
}
function cambiarCantidad(id,tipo){
    fetch('carrito_sb.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:`accion=${tipo}&id=${id}`})
        .then(r=>r.json()).then(()=>cargarCarrito());
}
function eliminarProducto(id){
    fetch('carrito_sb.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'accion=eliminar&id='+id})
        .then(r=>r.json()).then(()=>cargarCarrito());
}
function irAPago(){if(_totalItems>0)window.location.href='pago_sb.php';}
document.addEventListener('DOMContentLoaded',()=>cargarCarrito());
</script>
</body>
</html>
