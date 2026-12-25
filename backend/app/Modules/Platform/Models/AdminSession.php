<?php

namespace App\Modules\Platform\Models;

use App\Modules\Identity\Models\Session;

class AdminSession extends Session
{
    protected $table = 'platform_sessions';
}
