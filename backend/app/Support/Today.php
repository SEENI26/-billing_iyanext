<?php

namespace App\Support;

/** The date on the wall in an Indian shop, whatever clock the server keeps. */
class Today
{
    public static function date(): string
    {
        return now('Asia/Kolkata')->toDateString();
    }
}
