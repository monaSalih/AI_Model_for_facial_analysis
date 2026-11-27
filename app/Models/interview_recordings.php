<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class interview_recordings extends Model
{
    use HasFactory, SoftDeletes;

   protected $fillable = [
        'storage_key',
        'status',
        'duration_seconds',
        'size_bytes',
        'expires_at',
    ];

public function reports()
    {
        return $this->hasMany(interview_reports::class, 'recording_id')->latest();
    }

}
