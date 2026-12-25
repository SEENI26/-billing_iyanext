<?php

namespace App\Modules\Printing;

use App\Support\ApiProblem;

class PrintingUnavailable extends ApiProblem
{
    public function __construct()
    {
        parent::__construct('printing_unavailable', __('The PDF could not be made. Please try again, or print from the browser.'), 503);
    }
}
