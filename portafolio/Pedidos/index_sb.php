<?php
session_start();
$conn = new mysqli("localhost","root","manchitas16","SwiftbiteDB",3306);
if($conn->connect_error) die("Error de conexión");
$conn->set_charset("utf8mb4");

// AJAX: sugerencias de búsqueda global
if(isset($_GET['suggest'])){
    header('Content-Type: application/json; charset=utf-8');
    $q = '%'.trim($_GET['q'] ?? '').'%';
    if(strlen($q) < 3){ echo json_encode([]); exit; }
    $stmt = $conn->prepare("SELECT p.id_producto,p.nombre,p.precio,r.id_restaurante,r.nombre AS restaurante
                            FROM productos p
                            JOIN restaurantes r ON p.id_restaurante=r.id_restaurante
                            WHERE p.nombre LIKE ? AND p.disponible=1 AND r.activo=1
                            ORDER BY p.nombre ASC LIMIT 6");
    $stmt->bind_param("s",$q); $stmt->execute();
    $res = $stmt->get_result(); $out=[];
    while($r=$res->fetch_assoc()) $out[]=$r;
    echo json_encode($out); exit;
}

// Restaurantes activos
$restaurantes = $conn->query("SELECT * FROM restaurantes WHERE activo=1 ORDER BY nombre ASC");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Swiftbite | Pide tu comida favorita</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root{--brand:#e17055;--dark:#2d3436;--bg:#f4f7f6;--blue:#0984e3;--red:#e74c3c;}
        *{box-sizing:border-box;margin:0;padding:0;}
        body{font-family:'Segoe UI',sans-serif;background:var(--bg);padding-top:70px;}

        /* Navbar */
        .navbar{position:fixed;top:0;left:0;right:0;height:70px;background:white;display:flex;align-items:center;justify-content:space-between;padding:0 5%;box-shadow:0 2px 10px rgba(0,0,0,.08);z-index:1000;}
        .navbar .brand{font-size:22px;font-weight:900;color:var(--brand);text-decoration:none;}
        .nav-tools{display:flex;gap:18px;align-items:center;}
        .nav-btn{background:none;border:none;font-size:20px;cursor:pointer;color:var(--dark);text-decoration:none;position:relative;}
        #contadorCarrito{position:absolute;top:-8px;right:-12px;background:var(--red);color:white;font-size:11px;padding:2px 6px;border-radius:50%;}

        /* Hero */
        .hero{background:linear-gradient(135deg,var(--dark) 0%,#636e72 100%);color:white;padding:55px 5%;text-align:center;}
        .hero h1{font-size:32px;margin-bottom:6px;}
        .hero p{font-size:15px;opacity:.8;margin-bottom:22px;}

        /* Buscador */
        .search-box{display:flex;max-width:600px;margin:0 auto;background:white;border-radius:50px;padding:5px;position:relative;}
        .suggest-wrap{flex:1;position:relative;display:flex;}
        .suggest-wrap input{flex:1;border:none;padding:11px 20px;border-radius:50px;outline:none;color:var(--dark);font-size:15px;}
        .search-box button{background:var(--brand);color:white;border:none;padding:0 24px;border-radius:50px;cursor:pointer;font-size:14px;}
        .search-box button:hover{background:#c0392b;}
        .suggest-drop{display:none;position:absolute;top:calc(100% + 6px);left:0;right:0;background:white;border-radius:14px;box-shadow:0 8px 30px rgba(0,0,0,.15);z-index:2000;overflow:hidden;}
        .suggest-drop.open{display:block;}
        .sug-item{display:flex;align-items:center;gap:10px;padding:11px 16px;cursor:pointer;border-bottom:1px solid #f5f5f5;text-decoration:none;color:var(--dark);}
        .sug-item:hover{background:#fff5f2;}
        .sug-item:last-child{border:none;}
        .sug-rest{font-size:11px;color:#aaa;margin-left:auto;}

        /* Banner envío */
        .banner-envio{background:#fff8e1;border-left:4px solid #f39c12;padding:12px 20px;display:flex;align-items:center;gap:10px;font-size:13px;color:#7d5a00;max-width:900px;margin:22px auto 0;border-radius:8px;}
        .banner-envio i{font-size:18px;color:#f39c12;flex-shrink:0;}

        /* Sección restaurantes */
        .container{max-width:1100px;margin:30px auto;padding:0 20px;}
        .section-title{font-size:20px;font-weight:700;color:var(--dark);margin-bottom:18px;display:flex;align-items:center;gap:10px;}
        .rest-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:22px;}
        .rest-card{background:white;border-radius:14px;overflow:hidden;box-shadow:0 3px 12px rgba(0,0,0,.06);transition:.25s;text-decoration:none;color:var(--dark);display:flex;flex-direction:column;}
        .rest-card:hover{transform:translateY(-5px);box-shadow:0 8px 24px rgba(0,0,0,.12);}
        .rest-card img{width:100%;height:170px;object-fit:cover;background:#eee;}
        .rest-info{padding:16px;}
        .rest-info h3{font-size:16px;margin-bottom:4px;}
        .rest-info .desc{font-size:13px;color:#888;margin-bottom:8px;}
        .rest-info .tel{font-size:12px;color:#aaa;}
        .btn-ver{display:block;background:var(--brand);color:white;text-align:center;padding:9px;font-weight:700;font-size:13px;border:none;width:100%;cursor:pointer;transition:.2s;}
        .btn-ver:hover{background:#c0392b;}
        .empty{text-align:center;padding:60px;color:#aaa;font-size:16px;}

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

<!-- Navbar -->
<nav class="navbar">
    <a href="index_sb.php" class="brand">🍔 Swiftbite</a>
    <div class="nav-tools">
        <?php if(isset($_SESSION['id_usuario'])): ?>
            <a href="mis_pedidos_sb.php" class="nav-btn" title="Mis pedidos"><i class="fas fa-box"></i></a>
            <a href="logout_sb.php" class="nav-btn" style="color:var(--red);" title="Cerrar sesión"><i class="fas fa-sign-out-alt"></i></a>
        <?php else: ?>
            <a href="login_sb.php" class="nav-btn" title="Iniciar sesión"><i class="fas fa-user-circle"></i></a>
        <?php endif; ?>
        <button class="nav-btn" onclick="abrirCarrito()" title="Carrito">
            🛒<span id="contadorCarrito">0</span>
        </button>
    </div>
</nav>

<!-- Hero -->
<header class="hero">
    <h1>¿Qué quieres comer hoy?</h1>
    <p>Elige tu restaurante favorito y haz tu pedido en minutos</p>
    <form action="index_sb.php" method="GET" class="search-box" autocomplete="off">
        <div class="suggest-wrap">
            <input type="text" id="inputBuscar" name="buscar" placeholder="Busca un plato o restaurante..."
                   value="<?= htmlspecialchars($_GET['buscar'] ?? '') ?>"
                   oninput="sugerir(this.value)">
            <div class="suggest-drop" id="sugDrop"></div>
        </div>
        <button type="submit"><i class="fas fa-search"></i></button>
    </form>
</header>

<!-- Banner costo de envío -->
<div style="padding:0 20px;">
    <div class="banner-envio">
        <i class="fas fa-motorcycle"></i>
        <span><strong>Envío a domicilio con costo fijo de $1.00</strong> en todos tus pedidos. ¡Sin sorpresas!</span>
    </div>
</div>

<!-- Restaurantes -->
<div class="container">
    <div class="section-title"><i class="fas fa-store" style="color:var(--brand);"></i> Restaurantes disponibles</div>

    <?php if($restaurantes->num_rows === 0): ?>
        <div class="empty"><i class="fas fa-store-slash" style="font-size:40px;display:block;margin-bottom:14px;"></i>No hay restaurantes disponibles por el momento.</div>
    <?php else: ?>
    <div class="rest-grid">
        <?php while($r = $restaurantes->fetch_assoc()): ?>
        <a href="catalogo_sb.php?id_restaurante=<?= $r['id_restaurante'] ?>" class="rest-card">
            <img src="imagenes/<?= htmlspecialchars($r['imagen']) ?>" alt="<?= htmlspecialchars($r['nombre']) ?>" onerror="this.src='imagenes/rest_default.jpg'">
            <div class="rest-info" style="flex:1;">
                <h3><?= htmlspecialchars($r['nombre']) ?></h3>
                <p class="desc"><?= htmlspecialchars($r['descripcion'] ?? '') ?></p>
                <?php if($r['telefono']): ?>
                    <p class="tel"><i class="fas fa-phone"></i> <?= htmlspecialchars($r['telefono']) ?></p>
                <?php endif; ?>
            </div>
            <div class="btn-ver">Ver menú →</div>
        </a>
        <?php endwhile; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Panel carrito lateral -->
<div id="carritoPanel">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;">
        <h2 style="margin:0;font-size:18px;">Mi Carrito</h2>
        <button onclick="cerrarCarrito()" style="background:none;border:none;font-size:24px;cursor:pointer;">&times;</button>
    </div>
    <div id="contenidoCarrito"></div>
</div>

<script>
let _totalItems = 0;

function abrirCarrito(){
    document.getElementById('carritoPanel').classList.add('abierto');
    document.getElementById('overlay').style.display='block';
    cargarCarrito();
}
function cerrarCarrito(){
    document.getElementById('carritoPanel').classList.remove('abierto');
    document.getElementById('overlay').style.display='none';
}
function cargarCarrito(){
    fetch('carrito_sb.php')
        .then(r=>r.json())
        .then(data=>{
            document.getElementById('contenidoCarrito').innerHTML = data.html;
            document.getElementById('contadorCarrito').innerText = data.cantidad;
            _totalItems = data.cantidad;
        });
}
function agregarCarrito(id, btn){
    if(btn){ btn.disabled=true; btn.innerText='...'; }
    fetch('carrito_sb.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'accion=agregar&id='+id})
        .then(r=>r.json())
        .then(()=>{
            cargarCarrito(); abrirCarrito();
            if(btn){ btn.innerText='✓ Agregado'; setTimeout(()=>{btn.innerText='Agregar';btn.disabled=false;},1400); }
        })
        .catch(()=>{ if(btn){btn.disabled=false;btn.innerText='Agregar';} });
}
function cambiarCantidad(id,tipo){
    fetch('carrito_sb.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:`accion=${tipo}&id=${id}`})
        .then(r=>r.json()).then(()=>cargarCarrito());
}
function eliminarProducto(id){
    fetch('carrito_sb.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'accion=eliminar&id='+id})
        .then(r=>r.json()).then(()=>cargarCarrito());
}
function irAPago(){ if(_totalItems>0) window.location.href='pago_sb.php'; }

// Sugerencias de búsqueda
var _st=null;
function sugerir(q){
    clearTimeout(_st);
    var d=document.getElementById('sugDrop');
    if(!q||q.length<2){d.classList.remove('open');return;}
    _st=setTimeout(()=>{
        fetch('index_sb.php?suggest=1&q='+encodeURIComponent(q))
            .then(r=>r.json()).then(data=>{
                d.innerHTML='';
                if(!data.length){d.classList.remove('open');return;}
                data.forEach(p=>{
                    var a=document.createElement('a');
                    a.className='sug-item';
                    a.href='catalogo_sb.php?id_restaurante='+p.id_restaurante+'&buscar='+encodeURIComponent(p.nombre); // FIX: usar id real
                    a.innerHTML='<i class="fas fa-utensils" style="color:var(--brand);font-size:12px;"></i>'
                        +'<span style="font-size:14px;font-weight:600;">'+p.nombre+'</span>'
                        +'<span class="sug-rest">'+p.restaurante+'</span>';
                    d.appendChild(a);
                });
                d.classList.add('open');
            });
    },220);
}
document.addEventListener('click',e=>{ if(!e.target.closest('.search-box')) document.getElementById('sugDrop').classList.remove('open'); });

document.addEventListener('DOMContentLoaded',()=>cargarCarrito());
</script>
</body>
</html>
