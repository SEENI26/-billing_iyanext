<?php

namespace App\Modules\Platform;

use App\Modules\Platform\Models\PlatformAdmin;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

class Totp
{
    public function __construct(private Google2FA $engine) {}

    /** @return array{secret: string, url: string} */
    public function begin(PlatformAdmin $admin): array
    {
        $secret = $this->engine->generateSecretKey(32);
        $admin->forceFill(['totp_secret' => $secret, 'totp_confirmed_at' => null, 'totp_last_step' => null])->save();

        return ['secret' => $secret, 'url' => $this->engine->getQRCodeUrl(config('app.name').' Platform', $admin->email, $secret)];
    }

    /** True once per code; the same code is refused the second time. */
    public function accept(PlatformAdmin $admin, string $code): bool
    {
        return DB::transaction(function () use ($admin, $code) {
            $locked = PlatformAdmin::whereKey($admin->id)->lockForUpdate()->first();
            if (! $locked->totp_secret || ! preg_match('/^\d{6}$/', $code)) {
                return false;
            }
            $step = $this->engine->verifyKeyNewer($locked->totp_secret, $code, (int) $locked->totp_last_step);
            if ($step === false) {
                return false;
            }
            $admin->forceFill(['totp_last_step' => $step === true ? $this->engine->getTimestamp() : $step])->save();

            return true;
        });
    }
}
