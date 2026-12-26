<?php
/*
 * Referencia del archivo config/config.php. NO hace falta crearlo a mano:
 * lo genera el asistente de instalación (y contiene claves: no subirlo a repositorios).
 */
return [
    'bd' => [
        'servidor' => 'localhost',
        'puerto' => 3306,
        'nombre' => 'nombre_de_la_base',
        'usuario' => 'usuario',
        'clave' => 'contraseña',
        'prefijo' => 'wr_',
    ],
    'panel' => 'gestion-a1b2c3',            // dirección secreta del panel
    'zona_horaria' => 'America/Santiago',   // o 'Etc/GMT+4' para UTC-4 fijo
    'clave_secreta' => '',
    'rescate_hash' => '',
    'depurar' => false,                     // true muestra el detalle de los errores
];
