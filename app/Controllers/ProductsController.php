<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Support\ChatQuota;
use App\Support\HoroscopeQuota;
use App\Support\ProductosServicios;

/**
 * Paid products catalog. Checkout reuses Mercado Pago pack endpoints.
 */
final class ProductsController extends Controller
{
    public function index(): void
    {
        $chatPack = ChatQuota::packPublicConfig($this->config);
        $horoscopePack = HoroscopeQuota::packPublicConfig($this->config);

        $this->view('productos/index', [
            'title' => $this->t('nav.productos'),
            'pageClass' => 'page-productos',
            'activeNav' => 'productos',
            'chatPack' => $chatPack,
            'horoscopePack' => $horoscopePack,
            'linktreeUrl' => ProductosServicios::publicUrl(
                $this->config['productos_servicios']['tarot_outbound_url'] ?? ''
            ),
        ]);
    }
}
