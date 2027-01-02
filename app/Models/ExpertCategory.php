<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ExpertCategory extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'booking_mode',
        'tone',
        'icon',
        'icon_path',
        'display_order',
        'is_active',
        'show_on_customer',
        'hide_when_empty',
        'tools_slugs',
    ];

    protected $casts = [
        'display_order' => 'integer',
        'is_active' => 'boolean',
        'show_on_customer' => 'boolean',
        'hide_when_empty' => 'boolean',
        'tools_slugs' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (ExpertCategory $category) {
            if (empty($category->slug) && filled($category->name)) {
                $category->slug = Str::slug($category->name);
            }
        });

        static::saved(fn () => self::clearCaches());
        static::deleted(fn () => self::clearCaches());
    }

    public static function clearCaches(): void
    {
        Cache::forget('yuktione.expert-categories.definitions');
        Cache::forget('yuktione.expert-categories.customer');
        Cache::forget('yuktione.expert-category-cards');
        Cache::forget('yuktione.expert-category-cards.eligible');
        Cache::forget('yuktione.expert-specializations');
        Cache::forget('yuktione.expert-specializations.eligible');
        Cache::forget('yuktione.expert-specialization-cards');
        Cache::forget('yuktione.expert-specialization-cards.eligible');
        Cache::forget('yuktione.directory-stats');
        Cache::forget('yuktione.directory-stats.eligible');
        Service::clearCatalogCaches();

        foreach (\App\Support\Catalogue\YuktiOneServiceCatalogue::categories() as $cat) {
            Cache::forget('yuktione.hub-expert-category-ids.'.($cat['slug'] ?? ''));
        }
    }

    public function consultationServices(): HasMany
    {
        return $this->hasMany(Service::class, 'expert_category_id')
            ->where('is_bookable', true)
            ->where(function ($query) {
                $query->where('show_in_explore_tools', false)
                    ->orWhereNull('show_in_explore_tools');
            })
            ->orderBy('display_order')
            ->orderBy('name');
    }

    public function profiles(): HasMany
    {
        return $this->hasMany(Profile::class, 'expert_category_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeCustomerVisible($query)
    {
        return $query->where('is_active', true)->where('show_on_customer', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('display_order')->orderBy('name');
    }
}
