# Pruebas

    php tests/run.php

Requiere PHP con `pdo_sqlite` (incluido en XAMPP/Laragon). No usa la base de datos real.
Cubre: conversión de dinero y Bs (vectores independientes), generación de la orden, totales con opciones, métodos de pago,
cotización congelada y recotización, reporte de pago, retención de datos personales, token anti-abuso y límite de intentos.
