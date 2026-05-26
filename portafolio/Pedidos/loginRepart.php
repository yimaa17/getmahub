<?php
session_start();
if(isset($_SESSION['id_repartidor'])) { header("Location: repartidoresP.php"); exit; }

$conn = new mysqli("localhost","root","manchitas16","SwiftbiteDB",3306);
if($conn->connect_error) die("Error de conexión");
$conn->set_charset("utf8mb4");

$error = "";

// REGISTRO DE REPARTIDOR
if(isset($_POST['registrar'])){
    $nombre   = trim($_POST['nombre'] ?? '');
    $correo   = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';
    $telefono = trim($_POST['telefono'] ?? '');

    if($nombre === '' || $correo === '' || $password === ''){
        $error = "Nombre, correo y contraseña son obligatorios.";
    } elseif(strlen($password) < 6){
        $error = "La contraseña debe tener al menos 6 caracteres.";
    } else {
        $chk = $conn->prepare("SELECT id_repartidor FROM repartidores WHERE correo=? LIMIT 1");
        $chk->bind_param("s", $correo); $chk->execute();
        if($chk->get_result()->num_rows > 0){
            $error = "Ese correo ya está registrado para un repartidor.";
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $stmt = $conn->prepare("INSERT INTO repartidores(nombre,correo,contraseña,telefono) VALUES(?,?,?,?)");
            $stmt->bind_param("ssss", $nombre, $correo, $hash, $telefono);
            if($stmt->execute()){
                $_SESSION['id_repartidor'] = $conn->insert_id;
                $_SESSION['rep_nombre']    = $nombre;
                header("Location: repartidoresP.php"); exit;
            } else {
                $error = "Error al registrar repartidor.";
            }
            $stmt->close();
        }
        $chk->close();
    }
}

// LOGIN DE REPARTIDOR
if(isset($_POST['login'])){
    $correo   = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';

    if($correo === '' || $password === ''){
        $error = "Completa todos los campos.";
    } else {
        $stmt = $conn->prepare("SELECT id_repartidor, nombre, contraseña AS clave FROM repartidores WHERE correo=? LIMIT 1");
        $stmt->bind_param("s", $correo); $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if($user && password_verify($password, $user['clave'])){
            $_SESSION['id_repartidor'] = $user['id_repartidor'];
            $_SESSION['rep_nombre']    = $user['nombre'];
            header("Location: repartidoresP.php"); exit;
        } else {
            $error = "Correo o contraseña incorrectos.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Acceso Repartidores | Swiftbite</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root{--brand:#0984e3;--dark:#1a1a1a;--bg:#f4f7f6;--border:#ddd;}
        *{box-sizing:border-box;margin:0;padding:0;}
        body{font-family:'Segoe UI',sans-serif;background:var(--bg);display:flex;justify-content:center;align-items:center;min-height:100vh;padding:20px;}
        .card{background:white;width:100%;max-width:420px;padding:40px;border-radius:14px;box-shadow:0 6px 24px rgba(0,0,0,.08);}
        .logo{text-align:center;font-size:26px;font-weight:900;color:var(--brand);margin-bottom:6px;}
        .sub{text-align:center;font-size:13px;color:#888;margin-bottom:24px;}
        .tabs{display:flex;margin-bottom:22px;border-bottom:2px solid #eee;}
        .tab{flex:1;padding:10px;cursor:pointer;color:#888;font-weight:600;text-align:center;transition:.2s;}
        .tab.active{color:var(--dark);border-bottom:2px solid var(--dark);}
        .fg{margin-bottom:14px;}
        .fg label{display:block;font-size:13px;font-weight:600;color:#555;margin-bottom:4px;}
        .fg input{width:100%;padding:10px 12px;border:1px solid var(--border);border-radius:6px;font-size:14px;font-family:inherit;}
        .fg input:focus{outline:none;border-color:var(--brand);}
        .btn{width:100%;padding:12px;background:var(--dark);color:white;border:none;border-radius:6px;font-size:15px;font-weight:700;cursor:pointer;font-family:inherit;margin-top:6px;}
        .btn:hover{background:#333;}
        .err{background:#fff5f5;color:#c0392b;padding:10px 14px;border-radius:6px;font-size:13px;margin-bottom:16px;border:1px solid #fde;}
        #formRegistro{display:none;}
    </style>
</head>
<body>
<div class="card">
    <div class="logo"><i class="fas fa-motorcycle"></i> Conductores</div>
    <div class="sub">Portal de repartidores</div>

    <div class="tabs">
        <div class="tab active" id="tabLogin" onclick="toggle('login')">Ingresar</div>
        <div class="tab" id="tabReg"   onclick="toggle('registro')">Registrarse</div>
    </div>

    <?php if($error !== ''): ?>
        <div class="err"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form id="formLogin" method="POST">
        <div class="fg"><label>Correo electrónico</label>
            <input type="email" name="correo" placeholder="ejemplo@correo.com" required></div>
        <div class="fg"><label>Contraseña</label>
            <input type="password" name="password" placeholder="••••••••" required></div>
        <button type="submit" name="login" class="btn">Entrar a la ruta</button>
    </form>

    <form id="formRegistro" method="POST">
        <div class="fg"><label>Nombre completo *</label>
            <input type="text" name="nombre" placeholder="Tu nombre" required></div>
        <div class="fg"><label>Correo *</label>
            <input type="email" name="correo" placeholder="correo@ejemplo.com" required></div>
        <div class="fg"><label>Teléfono</label>
            <input type="tel" name="telefono" placeholder="7777-7777"></div>
        <div class="fg"><label>Contraseña * <small style="color:#aaa;">(min. 6 caracteres)</small></label>
            <input type="password" name="password" placeholder="Crea una clave" required minlength="6"></div>
        <button type="submit" name="registrar" class="btn">Registrarme</button>
    </form>
</div>
<script>
function toggle(t){
    document.getElementById('formLogin').style.display   = t==='login'   ?'block':'none';
    document.getElementById('formRegistro').style.display= t==='registro'?'block':'none';
    document.getElementById('tabLogin').classList.toggle('active', t==='login');
    document.getElementById('tabReg').classList.toggle('active',   t==='registro');
}
<?php if($error && isset($_POST['registrar'])): ?>toggle('registro');<?php endif; ?>
</script>
<script>
    // Función para "congelar" el historial
    function bloquearRetroceso() {
        window.history.pushState(null, "", window.location.href);
        window.onpopstate = function () {
            window.history.pushState(null, "", window.location.href);
            // Opcional: Podés tirar una alerta
            alert("No se puede realizar esta accion");
        }
    }

    // Ejecutar al cargar la página
    bloquearRetroceso();
</script>
</body>
</html>