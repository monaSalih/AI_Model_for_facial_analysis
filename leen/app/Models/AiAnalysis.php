<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiAnalysis extends Model
{
    protected $fillable = [
        'img_path',
        'detected_item',
        'confidence',
        'detected_condition',
        'suggested_points',
        'recommendation',
        'summary',
        'raw_response',
        'model',
    ];

    protected $casts = [
        'raw_response' => 'array',
    ];
}