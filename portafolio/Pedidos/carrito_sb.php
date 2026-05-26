<?php
session_start();
$conn = new mysqli("localhost","root","manchitas16","SwiftbiteDB",3306);

if(!isset($_SESSION['id_usuario'])){
    echo json_encode(["html"=>"<p style='text-align:center;padding:20px;color:#999;'>Inicia sesión para usar el carrito.</p>","cantidad"=>0]);
    exit;
}

$id_u = $_SESSION['id_usuario'];

// Obtener o crear carrito
$resCarro = $conn->query("SELECT id_carrito FROM carrito WHERE id_usuario=$id_u");
if($resCarro->num_rows > 0){
    $id_c = $resCarro->fetch_assoc()['id_carrito'];
} else {
    $conn->query("INSERT INTO carrito(id_usuario) VALUES($id_u)");
    $id_c = $conn->insert_id;
}

$accion = $_POST['accion'] ?? "";
$id_p   = intval($_POST['id'] ?? 0);

// Acciones sobre ítems
if(($accion == "agregar" || $accion == "mas") && $id_p > 0){
    $p = $conn->query("SELECT disponible FROM productos WHERE id_producto=$id_p")->fetch_assoc();
    if($p && $p['disponible']){
        $check = $conn->query("SELECT cantidad FROM item_carro WHERE id_carrito=$id_c AND id_producto=$id_p");
        if($check->num_rows > 0){
            $conn->query("UPDATE item_carro SET cantidad=cantidad+1, subtotal=(SELECT precio FROM productos WHERE id_producto=$id_p)*(cantidad+1) WHERE id_carrito=$id_c AND id_producto=$id_p"); // FIX: actualizar subtotal
        } else {
            $precio = $conn->query("SELECT precio FROM productos WHERE id_producto=$id_p")->fetch_assoc()['precio'];
            $conn->query("INSERT INTO item_carro(cantidad,subtotal,id_carrito,id_producto) VALUES(1,$precio,$id_c,$id_p)");
        }
    }
}
if($accion == "menos" && $id_p > 0)
    $conn->query("UPDATE item_carro SET cantidad=cantidad-1 WHERE id_carrito=$id_c AND id_producto=$id_p AND cantidad>1");
if($accion == "eliminar" && $id_p > 0)
    $conn->query("DELETE FROM item_carro WHERE id_carrito=$id_c AND id_producto=$id_p");

// Generar HTML del carrito
$res = $conn->query("SELECT p.nombre,p.precio,p.imagen,ic.cantidad,ic.id_producto
                     FROM item_carro ic
                     JOIN productos p ON p.id_producto=ic.id_producto
                     WHERE ic.id_carrito=$id_c");

$html=""; $total=0; $cantTotal=0;

if($res->num_rows == 0){
    $html = "<p style='text-align:center;padding:30px;color:#999;'>Tu carrito está vacío</p>";
} else {
    while($r = $res->fetch_assoc()){
        $sub = $r['precio'] * $r['cantidad'];
        $total += $sub;
        $cantTotal += $r['cantidad'];
        $img = htmlspecialchars($r['imagen'] ?? 'default.jpg');
        $html .= "<div class='itemCarrito'>
            <img src='imagenes/{$img}' class='img-carrito' onerror=\"this.src='imagenes/default.jpg'\">
            <div style='flex:1;'>
                <b>".htmlspecialchars($r['nombre'])."</b>
                <p style='color:#e17055;margin:2px 0;'>\$".number_format($r['precio'],2)."</p>
                <div class='controles-cantidad'>
                    <button onclick='cambiarCantidad({$r['id_producto']},\"menos\")'>-</button>
                    <span>{$r['cantidad']}</span>
                    <button onclick='cambiarCantidad({$r['id_producto']},\"mas\")'>+</button>
                </div>
                <button onclick='eliminarProducto({$r['id_producto']})' style='color:red;background:none;border:none;cursor:pointer;font-size:11px;text-decoration:underline;'>Eliminar</button>
            </div>
        </div>";
    }
    $envio = 1.00;
    $html .= "<div style='margin-top:14px;font-size:13px;color:#888;display:flex;justify-content:space-between;'>
                <span>Subtotal:</span><span>\$".number_format($total,2)."</span>
              </div>
              <div style='font-size:13px;color:#888;display:flex;justify-content:space-between;margin-top:4px;'>
                <span>Envío:</span><span>\$".number_format($envio,2)."</span>
              </div>
              <div style='margin-top:10px;font-weight:bold;font-size:16px;display:flex;justify-content:space-between;border-top:2px solid #f0f0f0;padding-top:10px;'>
                <span>Total:</span><span style='color:#e17055;'>\$".number_format($total+$envio,2)."</span>
              </div>";
}

$disabled = ($cantTotal > 0) ? "" : "disabled";
$html .= "<button onclick='irAPago()' class='btn-pago' $disabled>PROCEDER AL PAGO</button>";

echo json_encode(["html"=>$html,"cantidad"=>$cantTotal]);
