<?php

namespace App\Modules\Tenancy;

use LogicException;

class MissingTenantContext extends LogicException
{
    public function __construct()
    {
        parent::__construct('Business data was accessed with no business in context.');
    }
}
