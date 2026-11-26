<?php

namespace App\Services\WhatsApp;

use App\Models\Setting;

class GatewayManager
{
    public const DRIVERS = [
        'waha' => WahaGateway::class,
        'fonnte' => FonnteGateway::class,
    ];

    public function driver(?string $name = null): WhatsAppGateway
    {
        $name ??= (string) Setting::get('gateway', 'waha');
        $class = self::DRIVERS[$name] ?? self::DRIVERS['waha'];

        return app($class);
    }
}
