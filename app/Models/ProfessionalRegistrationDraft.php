<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProfessionalRegistrationDraft extends Model
{
    protected $fillable = [
        'email',
        'phone',
        'registration_step',
        'form_data',
    ];

    protected $casts = [
        'form_data' => 'array',
        'registration_step' => 'integer',
    ];
}