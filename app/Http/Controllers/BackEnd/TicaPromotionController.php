<?php

namespace App\Http\Controllers\BackEnd;

use App\Http\Controllers\Controller;
use App\Models\Event\Coupon;
use App\Models\TicaPromotionCampaign;
use App\Models\TicaPromotionPlan;
use App\Models\TicaTrackingLink;
use App\Models\TicaTrackingPixel;
use App\Services\AuditLogger;
use App\Services\TicaPromotionService;
use App\Services\TicaPromotionNotificationService;
use App\Services\TicaPromotionPaystackService;
use App\Services\TicaPromotionReport;
use App\Support\TicaCurrency;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TicaPromotionController extends Controller
{
    private const CAMPAIGN_STATUSES = [
        'pending_payment',
        'pending_review',
        'approved',
        'scheduled',
        'active',
        'paused',
        'rejected',
        'cancellation_requested',
        'cancelled',
        'completed',
        'change_requested',
        'refunded',
    ];

    private const PLACEMENTS = [
        'featured_event' => 'Featured event',
        'sponsored_event' => 'Sponsored event',
        'event_popup' => 'Pop Events',
    ];

    public function index(Request $request, TicaPromotionReport $report)
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(self::CAMPAIGN_STATUSES)],
            'placement' => ['nullable', 'string', 'max:40'],
            'q' => ['nullable', 'string', 'max:100'],
            'section' => ['nullable', Rule::in(['queue', 'placements', 'campaigns', 'plans', 'editor', 'analytics', 'tracking', 'tools'])],
            'campaign' => ['nullable', 'integer'],
            'week' => ['nullable', 'integer', 'between:-8,26'],
        ]);

        $section = $filters['section'] ?? 'plans';
        if ($section === 'plans') {
            $plans = TicaPromotionPlan::query()
                ->withCount(['campaigns as purchases_count' => fn ($query) => $query
                    ->where('payment_status', 'paid')->where('price', '>', 0)->whereNotNull('paid_at')])
                ->orderByRaw('archived_at is not null')->orderBy('price')->get();
            return view('backend.tica.promotions', compact('filters', 'plans'));
        }
        if ($section === 'editor') {
            $input = $request->validate(['plan' => ['nullable', 'integer', 'min:1']]);
            $plan = isset($input['plan']) ? TicaPromotionPlan::findOrFail($input['plan']) : null;
            return view('backend.tica.promotions', compact('filters', 'plan'));
        }
        if ($section === 'analytics') {
            $reportFilters = $request->validate([
                'plan' => ['nullable', 'integer', Rule::exists('tica_promotion_plans', 'id')],
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d'],
                'export' => ['nullable', Rule::in(['csv'])],
            ]);
            if (($reportFilters['export'] ?? null) === 'csv') {
                return $report->export($reportFilters);
            }
            $analytics = $report->summarize($reportFilters);
            $plans = TicaPromotionPlan::query()->orderBy('name')->get(['id', 'name']);
            return view('backend.tica.promotions', compact('filters', 'analytics', 'plans'));
        }

        $campaigns = TicaPromotionCampaign::query()
            ->with(['organizer:id,username,email', 'event.information', 'plan:id,name,placement', 'paymentTransaction'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['placement'] ?? null, fn ($query, $placement) => $query->whereHas('plan', fn ($planQuery) => $planQuery->where('placement', $placement)))
            ->when(trim((string) ($filters['q'] ?? '')), function ($query, $term): void {
                $query->where(function ($search) use ($term): void {
                    $search->whereHas('organizer', fn ($organizer) => $organizer
                        ->where('username', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%"))
                        ->orWhereHas('event.information', fn ($event) => $event->where('title', 'like', "%{$term}%"))
                        ->orWhere('headline', 'like', "%{$term}%");
                });
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        // Review queue: requests that need a decision, oldest first.
        $queue = TicaPromotionCampaign::query()
            ->with(['organizer:id,username,email,kyc_status', 'event.information', 'plan', 'paymentTransaction'])
            ->whereIn('status', ['pending_review', 'cancellation_requested'])
            ->oldest('id')->limit(50)->get();
        $selected = $queue->firstWhere('id', (int) ($filters['campaign'] ?? 0)) ?: $queue->first();

        // Placements: what is live and what starts soon.
        $placements = TicaPromotionCampaign::query()
            ->with(['organizer:id,username', 'event.information', 'plan:id,name,placement'])
            ->whereIn('status', ['approved', 'scheduled', 'active', 'paused'])
            ->where('ends_at', '>', now())->orderBy('starts_at')->limit(60)->get();

        // Two-week calendar of booked and waiting placements.
        $week = (int) ($filters['week'] ?? 0);
        $calendarStart = now()->startOfWeek()->addWeeks($week)->startOfDay();
        $calendarEnd = $calendarStart->copy()->addDays(14);
        $calendarBookings = TicaPromotionCampaign::query()
            ->with(['event.information', 'plan:id,name,placement'])
            ->whereIn('status', ['pending_review', 'approved', 'scheduled', 'active', 'paused', 'cancellation_requested'])
            ->whereNotNull('starts_at')->whereNotNull('ends_at')
            ->where('starts_at', '<', $calendarEnd)->where('ends_at', '>', $calendarStart)
            ->orderBy('starts_at')->limit(80)->get();

        return view('backend.tica.promotions', [
            'queue' => $queue,
            'selected' => $selected,
            'checks' => $selected ? $this->reviewChecks($selected) : [],
            'placements' => $placements,
            'calendarStart' => $calendarStart,
            'calendarBookings' => $calendarBookings,
            'week' => $week,
            'campaigns' => $campaigns,
            'pixels' => TicaTrackingPixel::query()->with('organizer:id,username,email')->latest('id')->limit(100)->get(),
            'trackingLinks' => TicaTrackingLink::query()->with(['organizer:id,username', 'event.information'])->latest('id')->limit(12)->get(),
            'coupons' => Coupon::query()->with('organizer:id,username')->whereNotNull('organizer_id')->latest('id')->limit(12)->get(),
            'filters' => $filters,
            'statusOptions' => self::CAMPAIGN_STATUSES,
            'placementLabels' => TicaPromotionPlan::query()->pluck('name', 'placement')->all() + self::PLACEMENTS,
        ]);
    }

    public function storePlan(Request $request)
    {
        $this->requirePassword($request);
        $validated = $this->validatePlan($request, null);
        $record = TicaPromotionPlan::create($this->planPayload($request, $validated));
        AuditLogger::record('promotion.plan_created', $record, [], $record->toArray(), ['admin_id' => Auth::guard('admin')->id()]);
        return redirect()->route('admin.advertise.tica_promotions')->with('success', __('Promotion package created.'));
    }

    public function updatePlan(Request $request, int $plan)
    {
        $this->requirePassword($request);
        $record = TicaPromotionPlan::query()->whereKey($plan)->firstOrFail();
        $validated = $this->validatePlan($request, $record);
        $before = $record->toArray();
        $record->fill($this->planPayload($request, $validated, $record))->save();
        AuditLogger::record('promotion.plan_updated', $record, $before, $record->fresh()->toArray(), ['admin_id' => Auth::guard('admin')->id()]);

        return redirect()->route('admin.advertise.tica_promotions')->with('success', __('Promotion package updated.'));
    }

    public function duplicatePlan(Request $request, int $plan)
    {
        $this->requirePassword($request);
        $source = TicaPromotionPlan::query()->whereKey($plan)->firstOrFail();
        $copy = $source->replicate(['slug', 'placement', 'status', 'is_active', 'archived_at']);
        $copy->name = $source->name . ' copy';
        $copy->slug = Str::slug($copy->name) . '-' . Str::lower(Str::random(5));
        $copy->placement = Str::limit($source->placement, 32, '') . '-' . Str::lower(Str::random(5));
        $copy->status = 'draft';
        $copy->is_active = false;
        $copy->duplicated_from_id = $source->id;
        $copy->save();
        AuditLogger::record('promotion.plan_duplicated', $copy, [], $copy->toArray(), ['source_plan_id' => $source->id, 'admin_id' => Auth::guard('admin')->id()]);
        return redirect()->route('admin.advertise.tica_promotions', ['section' => 'editor', 'plan' => $copy->id])
            ->with('success', __('Package duplicated as a draft.'));
    }

    public function archivePlan(Request $request, int $plan)
    {
        $this->requirePassword($request);
        $record = TicaPromotionPlan::query()->whereKey($plan)->firstOrFail();
        $before = $record->only(['status', 'is_active', 'archived_at']);
        $record->forceFill(['status' => 'archived', 'is_active' => false, 'archived_at' => now()])->save();
        AuditLogger::record('promotion.plan_archived', $record, $before, $record->only(array_keys($before)), ['admin_id' => Auth::guard('admin')->id()]);
        return redirect()->route('admin.advertise.tica_promotions')
            ->with('success', __('Promotion package archived. Existing campaign history was preserved.'));
    }

    public function reviewCampaign(Request $request, int $campaign, TicaPromotionService $promotions, TicaPromotionPaystackService $gatewayPayments)
    {
        $this->requirePassword($request);
        $record = TicaPromotionCampaign::query()->with('plan')->whereKey($campaign)->firstOrFail();
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject', 'request_changes', 'pause', 'resume', 'cancel', 'refund'])],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'priority' => ['nullable', 'integer', 'between:1,1000'],
            'placement' => ['nullable', 'string', 'max:40'],
        ]);
        if ($validated['decision'] === 'refund') {
            if (optional($record->paymentTransaction)->gateway === 'paystack') {
                $record = $gatewayPayments->requestRefund($record->id, (string) ($validated['admin_notes'] ?? 'TICA promotion refund'));
                return back()->with('success', __('Promotion refund submitted to Paystack. The campaign will update when the provider confirms it.'));
            }
            $record = $promotions->refundToBalance($record->id);
            app(TicaPromotionNotificationService::class)->send($record, 'refunded', 'Promotion payment refunded', 'The promotion payment was returned to your TICA organizer balance.');
            return back()->with('success', __('Promotion payment refunded to the organizer balance.'));
        }
        if (in_array($validated['decision'], ['approve', 'resume'], true) && (float) $record->price > 0 && ($record->payment_status !== 'paid' || !$record->paid_at || !$record->payment_transaction_id)) {
            throw ValidationException::withMessages(['decision' => ['A paid promotion cannot be approved until its balance payment is recorded.']]);
        }

        $before = $record->only(['status', 'approved_by', 'approved_at', 'admin_notes', 'starts_at', 'ends_at']);
        $previousPlacement = $record->effectivePlacement();
        $effectiveStartsAt = isset($validated['starts_at']) ? \Carbon\Carbon::parse($validated['starts_at']) : $record->starts_at;
        $effectiveEndsAt = isset($validated['ends_at']) ? \Carbon\Carbon::parse($validated['ends_at']) : $record->ends_at;
        if (in_array($validated['decision'], ['approve', 'resume'], true) && (!$effectiveStartsAt || !$effectiveEndsAt || $effectiveEndsAt->lessThanOrEqualTo(now()))) {
            throw ValidationException::withMessages(['ends_at' => [__('An approved promotion must have an end time in the future.')]]);
        }
        if (in_array($validated['decision'], ['approve', 'resume'], true)) {
            $promotions->assertCapacity($record->plan, $effectiveStartsAt, $effectiveEndsAt, $record->id);
        }
        $status = match ($validated['decision']) {
            'approve', 'resume' => $effectiveStartsAt && $effectiveStartsAt->isFuture() ? 'scheduled' : 'approved',
            'pause' => 'paused',
            'cancel' => 'cancelled',
            'request_changes' => 'change_requested',
            default => 'rejected',
        };
        $record->forceFill([
            'status' => $status,
            'approved_by' => Auth::guard('admin')->id(),
            'approved_at' => in_array($validated['decision'], ['approve', 'resume'], true) ? now() : $record->approved_at,
            'admin_notes' => $validated['admin_notes'] ?? null,
            'change_request' => $validated['decision'] === 'request_changes' ? ($validated['admin_notes'] ?? __('Changes requested by TICA.')) : null,
            'starts_at' => $validated['starts_at'] ?? $record->starts_at,
            'ends_at' => $validated['ends_at'] ?? $record->ends_at,
            'priority' => $validated['priority'] ?? $record->priority,
            'placement' => $validated['placement'] ?? $record->placement,
            'paused_at' => $validated['decision'] === 'pause' ? now() : null,
            'cancelled_at' => $validated['decision'] === 'cancel' ? now() : $record->cancelled_at,
        ])->save();

        if (in_array($before['status'], ['active', 'cancellation_requested'], true)
            && in_array($validated['decision'], ['reject', 'pause', 'cancel'], true)
            && in_array($previousPlacement, TicaPromotionCampaign::FEATURED_PLACEMENTS, true)) {
            $hasOtherLivePlacement = TicaPromotionCampaign::query()
                ->where('event_id', $record->event_id)
                ->where('id', '!=', $record->id)
                ->where('status', 'active')
                ->forPlacement(TicaPromotionCampaign::FEATURED_PLACEMENTS)
                ->exists();
            if (!$hasOtherLivePlacement) {
                $record->event()->update(['is_featured' => 'no']);
            }
        }
        AuditLogger::record('promotion.reviewed', $record, $before, $record->fresh()->only(array_keys($before)), ['decision' => $validated['decision'], 'admin_id' => Auth::guard('admin')->id()]);
        $reviewMessage = match ($validated['decision']) {
            'approve', 'resume' => 'Your campaign was approved and will follow the scheduled start and end dates.',
            'request_changes' => 'TICA requested changes. Review the note in your campaign dashboard before continuing.',
            'pause' => 'Your campaign placement was paused by TICA.',
            'cancel' => 'Your campaign was cancelled by TICA.',
            default => 'Your campaign request was not approved. Review the note in your campaign dashboard.',
        };
        app(TicaPromotionNotificationService::class)->send($record, 'review_' . $validated['decision'], 'Promotion status updated', $reviewMessage);

        \App\Support\AdminQueues::forget();
        $title = ['approved' => __('Promotion approved'), 'scheduled' => __('Promotion approved'), 'rejected' => __('Promotion not approved'), 'paused' => __('Promotion paused'), 'cancelled' => __('Promotion cancelled')][$status] ?? __('Promotion updated');
        \App\Support\OrganizerInbox::send((int) $record->organizer_id, 'promotion.' . $status, $title, $validated['admin_notes'] ?? null, url('/dashboard/promote'));

        return back()->with('success', __('Promotion review saved.'));
    }

    public function reviewPixel(Request $request, int $pixel)
    {
        $this->requirePassword($request);
        $record = TicaTrackingPixel::query()->whereKey($pixel)->firstOrFail();
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject', 'disable'])],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $before = $record->only(['status', 'approved_by', 'approved_at', 'admin_notes']);
        $record->forceFill([
            'status' => $validated['decision'] === 'approve' ? 'approved' : ($validated['decision'] === 'disable' ? 'disabled' : 'rejected'),
            'approved_by' => Auth::guard('admin')->id(),
            'approved_at' => $validated['decision'] === 'approve' ? now() : null,
            'admin_notes' => $validated['admin_notes'] ?? null,
        ])->save();
        AuditLogger::record('tracking_pixel.reviewed', $record, $before, $record->fresh()->only(array_keys($before)), ['decision' => $validated['decision'], 'admin_id' => Auth::guard('admin')->id()]);

        \App\Support\AdminQueues::forget();
        \App\Support\OrganizerInbox::send((int) $record->organizer_id, 'pixel.' . $validated['decision'],
            $validated['decision'] === 'approve' ? __('Tracking pixel approved') : __('Tracking pixel not approved'),
            $validated['admin_notes'] ?? $record->label, url('/dashboard/promote'));

        return back()->with('success', __('Tracking provider review saved.'));
    }

    /** Plain-language checks shown beside a request before an admin decides. */
    private function reviewChecks(TicaPromotionCampaign $campaign): array
    {
        $event = $campaign->event;
        $paid = (float) $campaign->price <= 0 || ($campaign->payment_status === 'paid' && $campaign->paid_at && $campaign->payment_transaction_id);
        $eventLive = $event && (int) $event->status === 1 && (!$event->end_date_time || \Carbon\Carbon::parse($event->end_date_time)->isFuture());
        $verified = optional($campaign->organizer)->kyc_status === 'verified';
        $slotFree = true;
        if ($campaign->plan && $campaign->starts_at && $campaign->ends_at) {
            try {
                app(TicaPromotionService::class)->assertCapacity($campaign->plan, $campaign->starts_at, $campaign->ends_at, $campaign->id);
            } catch (ValidationException) {
                $slotFree = false;
            }
        }

        return [
            ['ok' => (bool) $paid, 'text' => $paid ? __('Payment received') : __('Waiting for payment')],
            ['ok' => (bool) $eventLive, 'text' => $eventLive ? __('Event is published and upcoming') : __('Event is not published or has ended')],
            ['ok' => $verified, 'text' => $verified ? __('Organiser identity verified') : __('Organiser identity not verified yet')],
            ['ok' => $slotFree, 'text' => $slotFree ? __('Placement has room on these dates') : __('Placement is fully booked on these dates')],
        ];
    }

    private function requirePassword(Request $request): void
    {
        $validated = $request->validate(['current_password' => ['required', 'string', 'max:255']]);
        $admin = Auth::guard('admin')->user();
        if (!$admin || !Hash::check($validated['current_password'], (string) $admin->password)) {
            throw ValidationException::withMessages(['current_password' => [__('Your admin password is incorrect.')]]);
        }
    }

    private function validatePlan(Request $request, ?TicaPromotionPlan $record): array
    {
        $types = array_keys(TicaPromotionPlan::PLACEMENT_TYPES);
        if ($record?->type && !in_array($record->type, $types, true)) {
            $types[] = $record->type;
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'placement' => ['nullable', 'string', 'max:40', Rule::unique('tica_promotion_plans', 'placement')->ignore($record?->id)],
            'type' => ['required', Rule::in($types)],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'duration_days' => ['required', 'integer', 'between:1,365'],
            'status' => ['required', Rule::in(['draft', 'published', 'unpublished', 'archived'])],
            'benefits' => ['nullable', 'string', 'max:2000'],
            'approval_required' => ['nullable', 'boolean'],
            'priority' => ['required', 'integer', 'between:1,1000'],
            'capacity' => ['nullable', 'integer', 'between:1,10000'],
            'max_concurrent' => ['nullable', 'integer', 'between:1,10000'],
            'available_from' => ['nullable', 'date'],
            'available_until' => ['nullable', 'date', 'after:available_from'],
            'rotation_interval_seconds' => ['nullable', 'integer', 'between:10,86400'],
            'display_seconds' => ['nullable', 'integer', 'between:3,3600'],
        ]);
    }

    private function planPayload(Request $request, array $validated, ?TicaPromotionPlan $record = null): array
    {
        $status = $validated['status'];
        $placement = $validated['placement'] ?? $record?->placement
            ?? Str::limit(Str::slug($validated['name']) ?: 'promotion', 30, '') . '-' . Str::lower(Str::random(8));
        return [
            'name' => $validated['name'],
            'slug' => $record?->slug ?: Str::slug($validated['name']) . '-' . Str::lower(Str::random(5)),
            'placement' => $placement, 'type' => $validated['type'],
            'description' => $validated['description'] ?? null, 'price' => $validated['price'], 'currency' => $record?->currency ?? TicaCurrency::base(),
            'duration_days' => $validated['duration_days'], 'status' => $status,
            'is_active' => $status === 'published' && $request->boolean('is_active'),
            'benefits' => collect(preg_split('/\R/', (string) ($validated['benefits'] ?? '')))->map(fn ($line) => trim($line))->filter()->values()->all(),
            'placements' => [TicaPromotionPlan::placementSurface($placement, $validated['type'])], 'eligibility' => ['published_event' => true],
            'approval_required' => $request->boolean('approval_required'), 'priority' => $validated['priority'],
            'capacity' => $validated['capacity'] ?? null, 'max_concurrent' => $validated['max_concurrent'] ?? null,
            'available_from' => $validated['available_from'] ?? null, 'available_until' => $validated['available_until'] ?? null,
            'settings' => array_merge((array) ($record?->settings ?: []), [
                'rotation_interval_seconds' => $validated['rotation_interval_seconds'] ?? 30,
                'display_seconds' => $validated['display_seconds'] ?? 8,
            ]),
            'archived_at' => $status === 'archived' ? ($record?->archived_at ?: now()) : null,
        ];
    }
}
