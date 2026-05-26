<?php
session_start();
// Redirige al panel si ya hay sesión activa
if (isset($_SESSION['admin_id'])) { header("Location: adminpedidos.php"); exit; }

$conn = new mysqli("localhost", "root", "manchitas16", "SwiftbiteDB", 3306);
if ($conn->connect_error) die("Error de conexión: " . $conn->connect_error);
$conn->set_charset("utf8mb4");

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre'] ?? '');
    $pass   = trim($_POST['contrasena'] ?? '');

    if ($nombre === '' || $pass === '') {
        $error = "Por favor completa todos los campos.";
    } else {
        $stmt = $conn->prepare("SELECT id_admin, nombre FROM administradores WHERE nombre=? AND contraseña=?");
        $stmt->bind_param("ss", $nombre, $pass);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows === 1) {
            $admin = $res->fetch_assoc();
            $_SESSION['admin_id']     = $admin['id_admin'];
            $_SESSION['admin_nombre'] = $admin['nombre'];
            $stmt->close();
            header("Location: adminpedidos.php"); exit;
        } else {
            $error = "Nombre o contraseña incorrectos.";
        }
        $stmt->close();
    }
}
$conn->close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Iniciar Sesión | Swiftbite Admin</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root { --brand:#e17055; --dark:#2d3436; --bg:#f4f7f6; }
        * { box-sizing:border-box; margin:0; padding:0; }
        body { font-family:'Segoe UI',sans-serif; background:var(--bg); display:flex; justify-content:center; align-items:center; min-height:100vh; }
        .card { background:white; padding:40px 36px; border-radius:16px; box-shadow:0 8px 32px rgba(0,0,0,.10); width:100%; max-width:380px; }
        .logo { text-align:center; font-size:26px; font-weight:900; color:var(--brand); letter-spacing:1px; margin-bottom:6px; }
        .sub { text-align:center; font-size:13px; color:#888; margin-bottom:28px; }
        label { font-size:13px; font-weight:600; color:#555; display:block; margin-bottom:4px; }
        input { width:100%; padding:10px 12px; border:1px solid #ddd; border-radius:7px; font-size:14px; font-family:inherit; margin-bottom:16px; }
        input:focus { outline:none; border-color:var(--brand); box-shadow:0 0 0 3px rgba(225,112,85,.15); }
        .btn { width:100%; padding:11px; background:var(--brand); color:white; border:none; border-radius:7px; font-size:15px; font-weight:700; cursor:pointer; font-family:inherit; }
        .btn:hover { background:#c0392b; }
        .alert { background:#fdecea; color:#a93226; padding:11px 14px; border-radius:8px; font-size:13px; margin-bottom:18px; border-left:4px solid #e74c3c; }
        .icon-field { position:relative; }
        .icon-field i { position:absolute; left:12px; top:50%; transform:translateY(-50%); color:#aaa; font-size:14px; }
        .icon-field input { padding-left:36px; margin-bottom:16px; }
    </style>
</head>
<body>
<div class="card">
    <div class="logo">🍔 Swiftbite</div>
    <div class="sub">Panel de administración</div>

    <?php if ($error): ?>
        <div class="alert"><i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="POST">
        <label>Nombre de usuario</label>
        <div class="icon-field">
            <i class="fas fa-user"></i>
            <input type="text" name="nombre" placeholder="admin" autocomplete="username" required>
        </div>
        <label>Contraseña</label>
        <div class="icon-field">
            <i class="fas fa-lock"></i>
            <input type="password" name="contrasena" placeholder="••••••••" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn"><i class="fas fa-sign-in-alt"></i> Ingresar</button>
    </form>
</div>
</body>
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
</html>
