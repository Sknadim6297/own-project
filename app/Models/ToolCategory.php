<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ToolCategory extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'icon',
        'is_active',
        'display_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'display_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saved(fn () => Service::clearCatalogCaches());
        static::deleted(fn () => Service::clearCatalogCaches());
    }

    public function tools(): HasMany
    {
        return $this->hasMany(Tool::class);
    }
}
