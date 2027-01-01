<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Laravel\Sanctum\HasApiTokens;

class Professional extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
    protected $table = 'professionals';
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'status',
        'active', // Add this
        'margin', 
        'service_request_margin',
        'service_request_offset',
        'professional_terms_accepted_at',
        'professional_terms_version',
    ];

    protected $casts = [
        'professional_terms_accepted_at' => 'datetime',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function profile()
    {
        return $this->hasOne(Profile::class, 'professional_id', 'id');
    }

    public function professionalServices()
    {
        return $this->hasMany(ProfessionalService::class);
    }

    public function expertMappingReview()
    {
        return $this->hasOne(ExpertMappingReview::class);
    }
    public function rates()
    {
        return $this->hasMany(Rate::class);
    }
    public function professionalRejection()
    {
        return $this->hasMany(ProfessionalRejection::class);
    }
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new \App\Notifications\ProfessionalResetPassword($token));
    }
    public function reviews()
    {
        return $this->hasMany(Review::class);
    }
    
    public function additionalServices()
    {
        return $this->hasMany(AdditionalService::class);
    }
    
    public function isActive()
    {
        return (bool) $this->active;
    }

    public function displayStatusLabel(): string
    {
        return \App\Support\Professional\ProfessionalLifecycle::displayStatus($this);
    }

    public function canToggleActiveFlag(): bool
    {
        return \App\Support\Professional\ProfessionalLifecycle::canToggleActive($this);
    }

    // Availability relationship for day-wise filtering
    public function availabilities()
    {
        return $this->hasMany(Availability::class, 'professional_id');
    }
}