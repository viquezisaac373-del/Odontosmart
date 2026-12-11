<?php
// Se conserva la URL histórica de factura; ahora usa comprobante compartido.
// Acceso comprobado en cada petición, incluso dentro del modal.
$rolesFacturaPermitidos = ['Administrador', 'Recepcionista'];
require __DIR__ . '/_factura_pagina.php';
