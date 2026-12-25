<?php

namespace App\Modules\Identity\Models;

use Illuminate\Database\Eloquent\Model;

/** Laravel's session rows, read so people can see and end their sign-ins. */
class Session extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['id', 'payload'];

    /** The real id is the sign-in secret, so only a digest leaves the server. */
    public function publicId(): string
    {
        return hash('sha256', $this->id);
    }
}
