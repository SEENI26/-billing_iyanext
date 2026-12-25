<?php

namespace App\Modules\IndustryConfig\Models;

use Illuminate\Database\Eloquent\Model;

class IndustryDocumentLayout extends Model
{
    public $timestamps = false;

    protected $table = 'industry_document_layouts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['columns' => 'array'];
    }
}
