<?php
/**
 * Configuración base de /cotizador-multitecnica/.
 * Hereda api2pdf_key y pin_hash inicial desde ../cotizador/config.php si existe.
 * Los datos de empresa y el PIN propio de MultiTécnica también pueden editarse
 * desde la pestaña Ajustes (se guardan en data/settings.json).
 */
return [
    'api2pdf_key' => 'TU_API2PDF_KEY_AQUI',
    'pin_hash' => '$2y$12$xFQ8OvfS.WxewE9aTbHeSePukysLPhWkMVdQ//4Yj24IYra61x6O.',
    'company' => [
        'name' => 'MultiTécnica',
        'tagline' => 'Climatización y Servicio Técnico',
        'footer' => 'MultiTécnica · Climatización y Servicio Técnico · Copiapó, Atacama',
        'phone' => '+56 9 9428 4048',
        'whatsapp' => '56994284048',
        'rut' => '',
        'email' => '',
        'address' => 'Copiapó, Región de Atacama',
        'bank_details' => '',
    ],
    'contacts' => [
        [
            'label' => 'Coordinación (+56 9 9428 4048)',
            'phone' => '+56 9 9428 4048',
            'whatsapp' => '56994284048',
        ],
        [
            'label' => 'Servicio Técnico (+56 9 3580 6539)',
            'phone' => '+56 9 3580 6539',
            'whatsapp' => '56935806539',
        ],
    ],
    'quote_prefix' => 'MT',
    'next_number' => 1,
    'session_ttl' => 28800,
    'max_pin_attempts' => 5,
    'pin_lock_seconds' => 600,
    'presets' => [
        [
            'key' => 'split_9000',
            'chip' => '9k + Inst. ($440.000)',
            'cola_keys' => ['split_9000'],
            'precio' => 440000,
            'descripcion' => "Suministro e instalación básica Split Inverter 9.000 BTU:\n• Equipo nuevo frío/calor inverter (ideal hasta 18 m²)\n• Montaje unidad interior y exterior + línea de cobre estándar\n• Drenaje, vacío con bomba y prueba de hermeticidad\n• Conexión a punto eléctrico existente y puesta en marcha",
        ],
        [
            'key' => 'split_12000',
            'chip' => '12k + Inst. ($480.000)',
            'cola_keys' => ['split_12000'],
            'precio' => 480000,
            'descripcion' => "Suministro e instalación básica Split Inverter 12.000 BTU:\n• Equipo nuevo frío/calor inverter (ideal hasta 25 m²)\n• Montaje unidad interior y exterior + línea de cobre estándar\n• Drenaje, vacío con bomba y prueba de hermeticidad\n• Conexión a punto eléctrico existente y puesta en marcha",
        ],
        [
            'key' => 'split_18000',
            'chip' => '18k + Inst. ($659.990)',
            'cola_keys' => ['split_18000'],
            'precio' => 659990,
            'descripcion' => "Suministro e instalación básica Split Inverter 18.000 BTU:\n• Equipo nuevo frío/calor inverter (ideal hasta 38 m²)\n• Montaje unidad interior y exterior + línea de cobre estándar\n• Drenaje, vacío con bomba y prueba de hermeticidad\n• Conexión a punto eléctrico existente y puesta en marcha",
        ],
        [
            'key' => 'mantencion',
            'chip' => 'Mantención Split ($50.000)',
            'cola_keys' => ['mantencion'],
            'precio' => 50000,
            'descripcion' => "Mantención preventiva equipo Split (protocolo antipolvo Atacama):\n• Desarme y lavado con funda colectora de evaporador, turbina y bandeja\n• Limpieza y sanitización de filtros\n• Lavado de condensador exterior\n• Revisión de drenaje, amperaje y presiones de trabajo",
        ],
        [
            'key' => 'traslado',
            'chip' => 'Traslado alrededores ($15.000)',
            'cola_keys' => [],
            'precio' => 15000,
            'descripcion' => "Traslado técnico fuera de Copiapó urbano\n• Cobertura: Tierra Amarilla, San Pedro, Piedra Colgada o alrededores cercanos",
        ],
        [
            'key' => 'solo_instalacion',
            'chip' => 'Solo Instalación Split',
            'cola_keys' => ['solo_instalacion'],
            'precio' => 0,
            'descripcion' => "Solo instalación básica de aire acondicionado Split (equipo proporcionado por cliente):\n• Fijación de unidad interior y exterior\n• Conexión de tubería de cobre y drenaje en largo estándar\n• Vacío con bomba, prueba de hermeticidad y puesta en marcha\n• No incluye obra civil ni tablero eléctrico adicional",
        ],
        [
            'key' => 'diagnostico_gas',
            'chip' => 'Diagnóstico / Carga de Gas',
            'cola_keys' => ['otro'],
            'precio' => 0,
            'descripcion' => "Diagnóstico técnico y recarga de refrigerante (R410A / R32):\n• Revisión de fallas eléctricas, drenaje y serpentín\n• Detección de fugas y prueba de hermeticidad\n• Vacío y carga controlada de refrigerante según ficha del equipo",
        ],
        [
            'key' => 'metro_cobre',
            'chip' => 'Metro extra cañería cobre',
            'cola_keys' => [],
            'precio' => 0,
            'descripcion' => "Metro adicional de línea frigorífica de cobre:\n• Cañería de cobre con aislación térmica elastomérica\n• Cable de comunicación interconexión y terminación",
        ],
    ],
];
