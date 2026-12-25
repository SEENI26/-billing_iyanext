<?php

namespace App\Modules\Tenancy;

use LogicException;

class CrossTenantWrite extends LogicException
{
    public function __construct(string $model)
    {
        parent::__construct("Refused to write {$model}: it belongs to another business.");
    }
}
