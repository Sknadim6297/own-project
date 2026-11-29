<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Testimonial extends Model
{
    use HasFactory;
    protected $fillable = [
        'image',
        'name',
        'role',
        'description',
    ];

    public function displayName(): string
    {
        $name = trim((string) ($this->name ?? ''));

        return $name !== '' ? $name : 'Client';
    }

    public function displayRole(): string
    {
        $role = trim((string) ($this->role ?? ''));

        return $role !== '' ? $role : 'Community member';
    }

    public function avatarUrl(): ?string
    {
        $path = ltrim((string) ($this->image ?? ''), '/');
        if ($path === '') {
            return null;
        }

        if (is_file(public_path('storage/'.$path))) {
            return asset('storage/'.$path);
        }

        return asset('storage/'.$path);
    }
}

