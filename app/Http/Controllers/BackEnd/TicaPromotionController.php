<?php

namespace App\Http\Controllers\BackEnd;

use App\Http\Controllers\Controller;
use App\Models\TicaPromotionCampaign;
use App\Models\TicaPromotionPlan;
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
    public function index(Request $request, TicaPromotionReport $report)
    {
        $filters = $request->validate([
            'section' => ['nullable', Rule::in(['queue', 'placements', 'campaigns', 'plans', 'editor', 'analytics', 'tracking', 'tools'])],
        ]);
        $section = $filters['section'] ?? 'plans';

        if ($section === 'editor') {
            $input = $request->validate(['plan' => ['nullable', 'integer', 'min:1']]);
            $plan = isset($input['plan']) ? TicaPromotionPlan::findOrFail($input['plan']) : null;
            $placementOptions = collect(TicaPromotionPlan::query()->get(['type', 'placement', 'placements']))
                ->flatMap(fn (TicaPromotionPlan $package) => $package->includedPlacements())
                ->filter(fn (string $placement) => str_starts_with($placement, 'custom:'))
                ->unique()->mapWithKeys(fn (string $placement) => [$placement => TicaPromotionPlan::placementLabel($placement)])
                ->all();
            return view('backend.tica.promotions', compact('section', 'plan', 'placementOptions'));
        }

        if (!in_array($section, ['plans', 'analytics'], true)) {
            return redirect()->route('admin.advertise.tica_promotions')->withFragment('promotion-approvals');
        }

        $reportFilters = $request->validate([
            'plan' => ['nullable', 'integer', Rule::exists('tica_promotion_plans', 'id')],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'export' => ['nullable', Rule::in(['csv'])],
        ]);
        if (($reportFilters['export'] ?? null) === 'csv') {
            return $report->export($reportFilters);
        }
        if ($section === 'analytics') {
            return redirect()->route('admin.advertise.tica_promotions', $reportFilters)->withFragment('promotion-statistics');
        }

        $analytics = $report->summarize($reportFilters);
        $plans = TicaPromotionPlan::query()
            ->withCount(['campaigns as purchases_count' => fn ($query) => $query
                ->where('payment_status', 'paid')->where('price', '>', 0)->whereNotNull('paid_at')])
            ->orderByRaw('archived_at is not null')->orderBy('price')->get();
        $reviews = TicaPromotionCampaign::query()->with(['organizer:id,username', 'event.information', 'plan', 'paymentTransaction'])
            ->whereIn('status', ['pending_review', 'cancellation_requested'])->oldest('id')
            ->simplePaginate(10, ['*'], 'review_page')->withQueryString()->fragment('promotion-approvals');
        $pixels = TicaTrackingPixel::query()->with('organizer:id,username')
            ->where('status', 'pending_review')->oldest('id')
            ->simplePaginate(10, ['*'], 'pixel_page')->withQueryString()->fragment('promotion-approvals');

        return view('backend.tica.promotions', compact('section', 'plans', 'analytics', 'reviews', 'pixels'));
    }

    public function storePlan(Request $request)
    {
        $this->requirePassword($request);
        $validated = $this->validatePlan($request, null);
        $record = TicaPromotionPlan::create($this->planPayload($validated));
        AuditLogger::record('promotion.plan_created', $record, [], $record->toArray(), ['admin_id' => Auth::guard('admin')->id()]);
        return redirect()->route('admin.advertise.tica_promotions')->with('success', __('Promotion package created.'));
    }

    public function updatePlan(Request $request, int $plan)
    {
        $this->requirePassword($request);
        $record = TicaPromotionPlan::query()->whereKey($plan)->firstOrFail();
        $validated = $this->validatePlan($request, $record);
        $before = $record->toArray();
        $record->fill($this->planPayload($validated, $record))->save();
        AuditLogger::record('promotion.plan_updated', $record, $before, $record->fresh()->toArray(), ['admin_id' => Auth::guard('admin')->id()]);

        return redirect()->route('admin.advertise.tica_promotions')->with('success', __('Promotion package updated.'));
    }

    public function duplicatePlan(Request $request, int $plan)
    {
        $this->requirePassword($request);
        $source = TicaPromotionPlan::query()->whereKey($plan)->firstOrFail();
        $copy = $source->replicate(['slug', 'placement', 'status', 'is_active', 'available_from', 'available_until', 'archived_at']);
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
        $wasFeatured = $record->includesFeaturedPlacement();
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
            'metadata' => isset($validated['placement']) && $validated['placement'] !== $record->placement
                ? data_set($record->metadata ?: [], 'plan_snapshot.placements', [$validated['placement']])
                : $record->metadata,
            'paused_at' => $validated['decision'] === 'pause' ? now() : null,
            'cancelled_at' => $validated['decision'] === 'cancel' ? now() : $record->cancelled_at,
        ])->save();

        if (in_array($before['status'], ['active', 'cancellation_requested'], true)
            && in_array($validated['decision'], ['reject', 'pause', 'cancel'], true)
            && $wasFeatured) {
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
        $legacy = $request->input('type');
        if (!$request->has('placements') && is_string($legacy) && isset(TicaPromotionPlan::PLACEMENT_TYPES[$legacy])) {
            $request->merge(['placements' => [TicaPromotionPlan::PLACEMENT_TYPES[$legacy]]]);
        }
        $previous = $record?->includedPlacements() ?? [];
        $known = array_keys(TicaPromotionPlan::placementLabels());

        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'placements' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'placements.*' => ['required', 'string', 'max:87', 'distinct:ignore_case', function ($attribute, $value, $fail) use ($known, $previous) {
                if (in_array($value, $known, true) || in_array($value, $previous, true)) return;
                if (!preg_match('/^custom:[\pL\pN][\pL\pN &.,()\/\x{2019}\x{27}+\-]{0,79}$/uD', $value)) {
                    $fail(__('Use a placement name of up to 80 characters with letters, numbers or common punctuation.'));
                }
            }],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'duration_days' => ['required', 'integer', 'between:1,365'],
            'status' => ['required', Rule::in(['draft', 'published', 'unpublished', 'archived'])],
        ]);
    }

    private function planPayload(array $validated, ?TicaPromotionPlan $record = null): array
    {
        $status = $validated['status'];
        $placement = $record?->placement
            ?? Str::limit(Str::slug($validated['name']) ?: 'promotion', 30, '') . '-' . Str::lower(Str::random(8));
        $surfaces = $validated['placements'];
        $type = collect(TicaPromotionPlan::PLACEMENT_TYPES)->search(
            fn ($surface) => in_array($surface, $surfaces, true)
        );
        $manual = collect($surfaces)->contains(fn ($surface) => str_starts_with($surface, 'custom:'));

        $payload = [
            'name' => $validated['name'],
            'slug' => $record?->slug ?: (Str::slug($validated['name']) ?: 'promotion') . '-' . Str::lower(Str::random(5)),
            'placement' => $placement,
            'type' => $type === false ? ($manual ? 'custom' : ($record?->type ?: 'custom')) : $type,
            'description' => $validated['description'] ?? null, 'price' => $validated['price'], 'currency' => $record?->currency ?? TicaCurrency::base(),
            'duration_days' => $validated['duration_days'], 'status' => $status,
            'is_active' => $status === 'published',
            'placements' => $surfaces,
            'eligibility' => $record?->eligibility ?? ['published_event' => true],
            'approval_required' => $manual || ($record?->approval_required ?? false),
            'priority' => $record?->priority ?? 100,
            'archived_at' => $status === 'archived' ? ($record?->archived_at ?: now()) : null,
        ];
        if ($status === 'published' && $record?->available_until?->isPast()) {
            $payload['available_from'] = null;
            $payload['available_until'] = null;
        }
        return $payload;
    }
}
