<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class TicaPromotionCampaign extends Model
{
    public const FEATURED_PLACEMENTS = ['featured_event', 'sponsored_event'];

    protected $fillable = [
        'reference', 'organizer_id', 'event_id', 'plan_id', 'payment_transaction_id', 'approved_by', 'status',
        'payment_status', 'payment_reference', 'placement', 'headline', 'body', 'destination_url', 'creative_path',
        'priority', 'impressions', 'clicks', 'attributed_orders', 'attributed_tickets', 'attributed_revenue',
        'price', 'currency', 'paid_at', 'starts_at', 'ends_at', 'approved_at', 'paused_at', 'cancelled_at',
        'refunded_at', 'admin_notes', 'change_request', 'metadata',
    ];

    protected $casts = [
        'price' => 'decimal:2', 'attributed_revenue' => 'decimal:2', 'priority' => 'integer',
        'impressions' => 'integer', 'clicks' => 'integer', 'attributed_orders' => 'integer',
        'attributed_tickets' => 'integer', 'paid_at' => 'datetime', 'starts_at' => 'datetime',
        'ends_at' => 'datetime', 'approved_at' => 'datetime', 'paused_at' => 'datetime',
        'cancelled_at' => 'datetime', 'refunded_at' => 'datetime', 'metadata' => 'array',
    ];

    public function organizer() { return $this->belongsTo(Organizer::class); }
    public function event() { return $this->belongsTo(Event::class); }
    public function plan() { return $this->belongsTo(TicaPromotionPlan::class, 'plan_id'); }
    public function paymentTransaction() { return $this->belongsTo(Transaction::class, 'payment_transaction_id'); }
    public function analyticsEvents() { return $this->hasMany(TicaPromotionEvent::class, 'campaign_id'); }

    public function effectivePlacement(): ?string
    {
        if (in_array($this->placement, TicaPromotionPlan::PLACEMENT_TYPES, true) || !$this->plan) {
            return $this->placement;
        }
        return TicaPromotionPlan::placementSurface($this->plan->placement, $this->plan->type);
    }

    public function scopeForPlacement(Builder $query, string|array $placements): Builder
    {
        $placements = (array) $placements;
        $supported = TicaPromotionPlan::PLACEMENT_TYPES;
        $types = array_keys(array_intersect($supported, $placements));

        return $query->where(function (Builder $query) use ($placements, $types, $supported): void {
            foreach ($placements as $placement) {
                $query->orWhereJsonContains('metadata->plan_snapshot->placements', $placement);
            }
            $query->orWhere(function (Builder $legacy) use ($placements, $types, $supported): void {
                $legacy->whereNull('metadata->plan_snapshot->placements')->where(function (Builder $legacy) use ($placements, $types, $supported): void {
                    $legacy->whereIn('placement', $placements)
                        ->orWhere(function (Builder $legacyPlan) use ($placements, $types, $supported): void {
                            $legacyPlan->where(fn (Builder $query) => $query->whereNull('placement')->orWhereNotIn('placement', array_values($supported)));
                            $legacyPlan->whereHas('plan', function (Builder $plan) use ($placements, $types, $supported): void {
                                $plan->whereIn('type', $types)->orWhere(fn (Builder $plan) => $plan->whereIn('placement', $placements)
                                    ->where(fn (Builder $type) => $type->whereNull('type')->orWhereNotIn('type', array_keys($supported))));
                            });
                        });
                });
            });
        });
    }

    public function includedPlacements(): array
    {
        return data_get($this->metadata, 'plan_snapshot.placements') ?? array_filter([$this->effectivePlacement()]);
    }

    public function includesFeaturedPlacement(): bool
    {
        return array_intersect(self::FEATURED_PLACEMENTS, $this->includedPlacements()) !== [];
    }

    public function requiresApproval(TicaPromotionPlan $plan): bool
    {
        return (bool) data_get($this->metadata, 'plan_snapshot.approval_required', $plan->approval_required);
    }

    public function getClickThroughRateAttribute(): float
    {
        return $this->impressions > 0 ? round(($this->clicks / $this->impressions) * 100, 2) : 0.0;
    }

    public function getConversionRateAttribute(): float
    {
        return $this->clicks > 0 ? round(($this->attributed_orders / $this->clicks) * 100, 2) : 0.0;
    }
}
