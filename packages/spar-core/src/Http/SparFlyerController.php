<?php

namespace Zapmed\SparCore\Http;

use Zapmed\SparCore\Contracts\SparIdentityProvider;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Services\SparCounterQr;
use Zapmed\SparCore\Services\SparQrCode;

/**
 * The printable counter flyer: one QR per store that members scan to set up
 * their medication tracker (or update their details). Staff and admins only.
 */
class SparFlyerController
{
    public function __invoke(SparPharmacy $pharmacy)
    {
        $identity = app(SparIdentityProvider::class);

        // A store user may print their own store's flyer; admins any store they can manage.
        $own = $identity->currentPharmacyId() === $pharmacy->id;
        abort_unless($own || $identity->canManagePharmacy($pharmacy->id), 403);

        $qr = app(SparQrCode::class);
        abort_unless($qr->available(), 503, 'The QR code library is not installed on this server.');

        $url = app(SparCounterQr::class)->flyerUrl($pharmacy->id);

        return view('spar::flyer', [
            'pharmacy' => $pharmacy,
            'qrSvg' => $qr->svg($url, 420),
            'brand' => config('spar.branding.name', 'SPAR Pharmacy'),
            'color' => config('spar.branding.primary_color', '#006B3F'),
        ]);
    }
}
