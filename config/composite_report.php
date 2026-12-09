<?php

declare(strict_types=1);

/**
 * Composite PDF report layout — Canva template "CARTA COMPUESTA.pdf".
 *
 * CRITICAL: Pages 1–2 are Canva-only (no overlays, no footer stamps).
 * Dynamic content starts at page 3.
 *
 * Generated order (mirrors natal PDF criteria):
 *   1–2) Canva cover + intro (untouched)
 *   3)   Midpoint wheel + couple identity + slogan footer
 *   4)   Bond-voice Asc→Plutón interpretation + contact + slogan footer
 */
return [
    'template' => dirname(__DIR__) . '/storage/templates/carta-compuesta.pdf',

    'content_pages' => [3, 4],

    'footer' => [
        'slogan' => 'Con los Pies en la Tierra y el Corazón en las Estrellas',
        'brand' => 'Astro-lógica',
        'y' => 342,
        'size' => 8.5,
        'brand_size' => 8,
        'color' => [90, 78, 64],
        'brand_color' => [28, 24, 68],
        'left_x' => 36,
        'width' => 214,
    ],

    'chart' => [
        'heading' => [
            'es' => 'Carta compuesta',
            'en' => 'Composite chart',
        ],
        'heading_y' => 22,
        'heading_size' => 16,
        'heading_color' => [28, 24, 68],
        'svg_x' => 48,
        'svg_y' => 36,
        'svg_w' => 190,
        'svg_h' => 178,
        'missing' => [
            'es' => 'No se pudo incluir el gráfico de la carta compuesta en este reporte.',
            'en' => 'The composite chart graphic could not be included in this report.',
        ],
    ],

    'identity' => [
        'couple' => [
            'x' => 32, 'y' => 222, 'w' => 222, 'size' => 18, 'style' => 'B',
            'align' => 'C', 'color' => [28, 24, 68],
        ],
        'person_a' => [
            'x' => 32, 'y' => 244, 'w' => 222, 'size' => 10.5, 'style' => '',
            'align' => 'C', 'color' => [110, 62, 48],
        ],
        'person_b' => [
            'x' => 32, 'y' => 258, 'w' => 222, 'size' => 10.5, 'style' => '',
            'align' => 'C', 'color' => [110, 62, 48],
        ],
        'place_note' => [
            'x' => 32, 'y' => 274, 'w' => 222, 'size' => 10, 'style' => '',
            'align' => 'C', 'color' => [55, 48, 90],
        ],
    ],

    'planets' => [
        'heading' => [
            'es' => 'Interpretación del vínculo',
            'en' => 'Reading the bond',
        ],
        'subheading' => [
            'es' => 'Puntos medios · Ascendente a Plutón',
            'en' => 'Midpoints · Ascendant through Pluto',
        ],
        'heading_y' => 20,
        'heading_size' => 15,
        'subheading_y' => 31,
        'subheading_size' => 10.5,
        'heading_color' => [28, 24, 68],
        'start_y' => 42,
        'bottom_y' => 300,
        'left_x' => 34,
        'width' => 218,
        'title_size' => 10,
        'body_size' => 9,
        'note_size' => 8.5,
        'title_color' => [28, 24, 68],
        'meta_color' => [130, 72, 48],
        'note_color' => [48, 44, 62],
        'single_page' => true,
    ],

    'contact' => [
        'instagram' => '@astrologica5',
        'email' => 'astro.logica.uge@gmail.com',
        'y' => 308,
        'gap' => 12,
        'size' => 10.5,
        'color' => [110, 62, 48],
        'icon_gold' => [201, 162, 39],
        'icon_size' => 4.2,
        'icon_gap' => 2.4,
        'left_x' => 36,
        'width' => 214,
    ],
];
