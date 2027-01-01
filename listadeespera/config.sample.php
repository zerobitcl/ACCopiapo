<?php
/**
 * Configuración base de /listadeespera/.
 * Si existe ../cotizador/config.php, hereda automáticamente pin_hash,
 * session_ttl, max_pin_attempts, pin_lock_seconds y datos de empresa.
 * Para configurar el PIN del técnico (y/o cambiar el de admin), copia este archivo como config.php.
 * Genera el hash con: php -r "echo password_hash('TU_PIN', PASSWORD_DEFAULT);"
 */
return [
    'pin_hash' => '$2y$12$xFQ8OvfS.WxewE9aTbHeSePukysLPhWkMVdQ//4Yj24IYra61x6O.',
    'tech_pin_hash' => '',
    'company' => [
        'name' => 'Aire Copiapó',
        'tagline' => 'Coordinación de instalaciones',
        'phone' => '+56 9 9428 4048',
        'whatsapp' => '56994284048',
    ],
    'default_commission' => 20000,
    'travel_fee_nearby' => 15000,
    'catalog' => [
        'split_9000' => [
            'label' => 'Split Inverter 9.000 BTU + Instalación',
            'short' => '9k + Inst.',
            'price' => 440000,
            'is_installation' => true,
        ],
        'split_12000' => [
            'label' => 'Split Inverter 12.000 BTU + Instalación',
            'short' => '12k + Inst.',
            'price' => 480000,
            'is_installation' => true,
        ],
        'split_18000' => [
            'label' => 'Split Inverter 18.000 BTU + Instalación',
            'short' => '18k + Inst.',
            'price' => 659990,
            'is_installation' => true,
        ],
        'solo_instalacion' => [
            'label' => 'Solo Instalación Split (equipo del cliente)',
            'short' => 'Solo Inst.',
            'price' => 0,
            'is_installation' => true,
        ],
        'mantencion' => [
            'label' => 'Mantención preventiva Split',
            'short' => 'Mantención',
            'price' => 50000,
            'is_installation' => false,
        ],
        'otro' => [
            'label' => 'Reparación / Otro servicio',
            'short' => 'Otro',
            'price' => 0,
            'is_installation' => false,
        ],
    ],
    'session_ttl' => 28800,
    'max_pin_attempts' => 5,
    'pin_lock_seconds' => 600,
];
