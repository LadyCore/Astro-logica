<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\ProductosServicios;

/**
 * Prepared catalog for later combos, Pinterest, and tarot outbound links.
 * Stays hidden (404) while PRODUCTOS_SERVICIOS_ENABLED is off.
 */
final class ProductosServiciosController extends Controller
{
    public function index(): void
    {
        if (!ProductosServicios::enabled($this->config)) {
            http_response_code(404);
            $title = $this->lang() === 'en' ? 'Not found' : 'No encontrado';
            $pageClass = 'page-404';
            $activeNav = '';
            $tagline = $this->t('tagline');
            $appName = $this->config['name'];
            $config = $this->config;
            $content = $this->lang() === 'en'
                ? '<section class="content-panel"><h1>404</h1><p>This path is not in the sky yet.</p><p><a class="text-link" href="/hoy">Back to Sky of the day</a></p></section>'
                : '<section class="content-panel"><h1>404</h1><p>Esta ruta aún no existe en el firmamento.</p><p><a class="text-link" href="/hoy">Volver al Cielo del día</a></p></section>';
            require dirname(__DIR__) . '/Views/layouts/main.php';
            return;
        }

        $block = is_array($this->config['productos_servicios'] ?? null)
            ? $this->config['productos_servicios']
            : [];

        $this->view('productos-servicios/index', [
            'title' => $this->t('nav.productos_servicios'),
            'pageClass' => 'page-productos-servicios',
            'activeNav' => 'productos_servicios',
            'readingCombos' => ProductosServicios::readingCombos($this->config),
            'pinterestUrl' => ProductosServicios::publicUrl($block['pinterest_url'] ?? ''),
            'tarotOutboundUrl' => ProductosServicios::publicUrl($block['tarot_outbound_url'] ?? ''),
        ]);
    }
}
