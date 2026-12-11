<?php
// Compatibilidad con enlaces antiguos. Nunca elimina la última unidad
// mediante la acción «restar». La eliminación es una operación explícita.
$_POST['accion'] = 'restar';
require __DIR__ . '/actualizar_carrito.php';
