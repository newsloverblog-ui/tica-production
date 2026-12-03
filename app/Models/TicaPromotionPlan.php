<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicaPromotionPlan extends Model
{
    public const PLACEMENT_TYPES = [
        'featured_event' => 'featured_event',
        'sponsored_event' => 'sponsored_event',
        'pop_event' => 'event_popup',
    ];

    public static function placementSurface(string $placement, ?string $type): string
    {
        return self::PLACEMENT_TYPES[$type] ?? $placement;
    }

    public static function placementLabels(): array
    {
        return [
            'featured_event' => __('Homepage featured listing'),
            'sponsored_event' => __('Sponsored listing on Discover'),
            'event_popup' => __('Site pop-up'),
        ];
    }

    public static function placementLabel(string $placement): string
    {
        return self::placementLabels()[$placement]
            ?? (str_starts_with($placement, 'custom:') ? substr($placement, 7) : \Illuminate\Support\Str::headline($placement));
    }

    public function includedPlacements(): array
    {
        $legacySurface = self::placementSurface($this->placement, $this->type);
        return !$this->placements || $this->placements === [$this->placement] ? [$legacySurface] : $this->placements;
    }

    protected $fillable = [
        'name', 'slug', 'placement', 'type', 'description', 'price', 'currency', 'duration_days', 'is_active',
        'status', 'settings', 'benefits', 'placements', 'eligibility', 'approval_required', 'priority',
        'capacity', 'max_concurrent', 'available_from', 'available_until', 'archived_at', 'duplicated_from_id',
    ];

    protected $casts = [
        'price' => 'decimal:2', 'duration_days' => 'integer', 'is_active' => 'boolean', 'settings' => 'array',
        'benefits' => 'array', 'placements' => 'array', 'eligibility' => 'array', 'approval_required' => 'boolean',
        'priority' => 'integer', 'capacity' => 'integer', 'max_concurrent' => 'integer',
        'available_from' => 'datetime', 'available_until' => 'datetime', 'archived_at' => 'datetime',
    ];

    public function campaigns()
    {
        return $this->hasMany(TicaPromotionCampaign::class, 'plan_id');
    }

    public function scopePublished($query)
    {
        return $query->where('is_active', true)->where('status', 'published')->whereNull('archived_at')
            ->where(fn ($q) => $q->whereNull('available_from')->orWhere('available_from', '<=', now()))
            ->where(fn ($q) => $q->whereNull('available_until')->orWhere('available_until', '>', now()));
    }
}
