<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Consultation Category (product terminology).
 * Physical table remains `services` for booking/API compatibility.
 */
class Service extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'short_description',
        'slug',
        'meta_title',
        'meta_description',
        'image',
        'icon_name',
        'icon_path',
        'status',
        'display_order',
        'show_on_homepage',
        'show_in_explore_tools',
        'is_bookable',
        'booking_mode',
        'expert_category_id',
        'discovery_needles',
        'tone',
    ];

    protected $casts = [
        'display_order' => 'integer',
        'show_on_homepage' => 'boolean',
        'show_in_explore_tools' => 'boolean',
        'is_bookable' => 'boolean',
        'discovery_needles' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Service $service) {
            if (empty($service->slug)) {
                $service->slug = Str::slug($service->name);
            }
        });

        static::updating(function (Service $service) {
            if ($service->isDirty('name') && empty($service->slug)) {
                $service->slug = Str::slug($service->name);
            }
        });

        static::saved(fn () => self::clearCatalogCaches());
        static::deleted(fn () => self::clearCatalogCaches());
    }

    public static function clearCatalogCaches(): void
    {
        Cache::forget('yuktione.directory-stats');
        Cache::forget('yuktione.directory-stats.eligible');
        Cache::forget('yuktione.catalog.categories');
        Cache::forget('yuktione.catalog.homepage-categories');
        Cache::forget('yuktione.catalog.public-hubs');
        Cache::forget('yuktione.catalogue.master.hubs');
        \App\Services\Catalogue\CatalogueExpertCounts::forgetCache();
        Cache::forget('yuktione.catalog.explore-tool-categories');
        Cache::forget('yuktione.catalog.category-tool-map');
        Cache::forget('yuktione.expert-category-cards');
        Cache::forget('yuktione.expert-category-cards.eligible');
        Cache::forget('yuktione.expert-categories.definitions');
        Cache::forget('yuktione.expert-specializations');
        Cache::forget('yuktione.expert-specializations.eligible');
        \App\Services\GlobalSearchService::forgetIndex();
        Cache::forget('yuktione.expert-specialization-cards');
        Cache::forget('yuktione.expert-specialization-cards.eligible');
        \App\Support\Experts\ExpertEligibility::forgetPublicIdsCache();
        Cache::forget('yuktione.tools.hub-counts');
        Cache::forget('yuktione.category-hub.list');
        Cache::forget('yuktione.programmes.hub-counts');
    }

    public function detail(): HasOne
    {
        return $this->hasOne(ServiceDetails::class, 'service_id');
    }

    /**
     * Child Services (product terminology) — physical sub_services rows.
     */
    public function subServices(): HasMany
    {
        return $this->hasMany(SubService::class)->orderBy('display_order')->orderBy('name');
    }

    public function catalogueServices(): HasMany
    {
        return $this->subServices();
    }

    public function professionalServices(): HasMany
    {
        return $this->hasMany(ProfessionalService::class, 'service_id');
    }

    public function expertCategory(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ExpertCategory::class, 'expert_category_id');
    }

    public function categoryTools(): HasMany
    {
        return $this->hasMany(CategoryTool::class, 'service_id')->orderBy('display_order');
    }

    public function tools(): BelongsToMany
    {
        return $this->belongsToMany(Tool::class, 'category_tool', 'service_id', 'tool_id')
            ->withPivot(['display_order', 'is_visible'])
            ->withTimestamps()
            ->orderByPivot('display_order');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('display_order')->orderBy('name');
    }

    public function scopeHomepage($query)
    {
        return $query->active()->where('show_on_homepage', true)->ordered();
    }

    public function scopeExploreTools($query)
    {
        return $query->active()->where('show_in_explore_tools', true)->ordered();
    }

    /**
     * Bookable consultation offerings (not homepage/tools Category hubs).
     */
    public function scopeBookable($query)
    {
        return $query->where('is_bookable', true);
    }

    public function scopeExploreHub($query)
    {
        return $query->where('show_in_explore_tools', true);
    }

    public function scopeConsultationOffering($query)
    {
        return $query->where('is_bookable', true)
            ->where(function ($inner) {
                $inner->where('show_in_explore_tools', false)
                    ->orWhereNull('show_in_explore_tools');
            });
    }

    public function scopeBookableActive($query)
    {
        return $query->bookable()->active();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
