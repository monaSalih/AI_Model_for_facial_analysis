<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class interview_reports extends Model
{
    use HasFactory;

    protected $fillable = [
        'recording_id',
        'overall_score',
        'content_score',
        'voice_score',
        'facial_score',
        'summary',
        'strengths',
        'improvement_areas',
        'practice_actions',
        'ai_meta',
    ];

    protected $casts = [
        'strengths' => 'array',
        'improvement_areas' => 'array',
        'practice_actions' => 'array',
        'ai_meta' => 'array',
    ];

    public function recording()
    {
        return $this->belongsTo(interview_recordings::class, 'recording_id');
    }
}