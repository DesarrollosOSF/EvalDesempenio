<?php
/**
 * Configuración general de EvalDesempeño.
 * Puedes sobrescribir estos valores con variables de entorno
 * (útil en producción / hosting).
 */

declare(strict_types=1);

// ---------- Base de datos ----------
define('DB_HOST', getenv('DB_HOST') !== false ? getenv('DB_HOST') : '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') !== false ? getenv('DB_PORT') : '3306');
define('DB_NAME', getenv('DB_NAME') !== false ? getenv('DB_NAME') : 'evaluacion_desempeno');
define('DB_USER', getenv('DB_USER') !== false ? getenv('DB_USER') : 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

// ---------- Aplicación ----------
define('APP_NAME', 'EvalDesempeño');
define('APP_COMPANY', 'Organizacion San Francisco');
define('APP_ENV', getenv('APP_ENV') !== false ? getenv('APP_ENV') : 'development'); // development | production
define('APP_TIMEZONE', getenv('APP_TIMEZONE') !== false ? getenv('APP_TIMEZONE') : 'America/Bogota');

// El resultado final corresponde únicamente a la evaluación del jefe/evaluador.
// Las constantes se conservan por compatibilidad; el cálculo ya no mezcla la autoevaluación.
define('SELF_WEIGHT', 0.0);
define('BOSS_WEIGHT', 1.0);

// Escala de calificación por defecto (1 a 5).
define('DEFAULT_SCALE', 5);

date_default_timezone_set(APP_TIMEZONE);

// En producción ocultar errores; en desarrollo mostrarlos.
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}
