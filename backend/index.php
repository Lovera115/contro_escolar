<?php 

$secureCookie = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
ini_set('session.gc_maxlifetime', '28800');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $secureCookie,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Propiedades del framework
 * Desarrollado por el equipo de Joystick para todos
 * 
 * Sugerencias o pullrequest a:
 * soporte@joystick.com.mx
 * 
 * Roberto Orozco / roborozco@joystick.com.mx
 * 
 * Creado en nuestro curso dentro de la Academia:
 * https://www.academy.joystick.com.mx/bundles/pack-desarrollo-web-full-stack
 * 
 * ¡Gracias por todo su apoyo!
 *
 * Julio 2019 - Septiembre 2023 y actualizando
 */

// Requerir el archivo de la clase Bee.php
require_once 'app/classes/Bee.php';

// Ejecutar el framework bee
Bee::fly();