<?php

namespace App\Modules\Platform\Console;

use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\PlatformAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class PlatformAdminCommand extends Command
{
    protected $signature = 'platform:create-admin {email} {--name=} {--reset : Set a new password and authenticator for an existing administrator}';

    protected $description = 'Create a platform administrator, or reset one who is locked out';

    public function handle(PlatformAudit $audit): int
    {
        $email = mb_strtolower(trim($this->argument('email')));
        $admin = PlatformAdmin::where('email', $email)->first();
        if ((bool) $admin !== (bool) $this->option('reset')) {
            $this->error($admin ? 'This administrator already exists. Use --reset to set a new password.' : 'There is no administrator with this email.');

            return self::FAILURE;
        }

        // Never an argument: arguments stay in the shell history.
        $password = getenv('PLATFORM_ADMIN_PASSWORD') ?: $this->secret('Password (at least 12 characters)');
        $check = Validator::make(['email' => $email, 'password' => $password], ['email' => ['required', 'email'], 'password' => ['required', Password::min(12)->letters()->numbers()]]);
        if ($check->fails()) {
            foreach ($check->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $admin ??= new PlatformAdmin(['email' => $email, 'name' => $this->option('name') ?: strstr($email, '@', true)]);
        $admin->forceFill(['password' => $password, 'is_active' => true, 'totp_secret' => null, 'totp_confirmed_at' => null, 'totp_last_step' => null])->save();
        DB::table('platform_sessions')->where('user_id', $admin->id)->delete();
        $audit->record($this->option('reset') ? 'admin.reset' : 'admin.created', $admin);
        $this->info('Done. Sign in to the platform console with this email.');

        return self::SUCCESS;
    }
}
