<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Customer;
use App\Models\Event\Booking;
use App\Models\EventGuestInvitation;
use App\Models\EventRegistrationSubmission;
use App\Models\Organizer;
use App\Models\PaymentIntent;
use App\Models\TicketReservation;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class OperationalArchiveService
{
    public function archiveCustomers(array $customerIds): int
    {
        $ids = $this->normalizeIds($customerIds, 'customers');

        return DB::transaction(function () use ($ids) {
            $customers = Customer::query()
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($customers->count() !== count($ids)) {
                throw (new ModelNotFoundException())->setModel(Customer::class, $ids);
            }

            $archived = 0;
            foreach ($ids as $id) {
                /** @var Customer $customer */
                $customer = $customers->get($id);
                if ((int) $customer->status === 0) {
                    continue;
                }

                $before = ['status' => (int) $customer->status];
                $customer->status = 0;
                $customer->save();
                $archived++;

                AuditLogger::record('customer.archived', $customer, $before, ['status' => 0], [
                    'booking_and_order_history_preserved' => true,
                ]);
            }

            return $archived;
        }, 3);
    }

    public function archiveEvents(array $eventIds, ?int $organizerId = null): int
    {
        $ids = $this->normalizeIds($eventIds, 'events');

        return DB::transaction(function () use ($ids, $organizerId) {
            $events = Event::query()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($events->count() !== count($ids)) {
                throw (new ModelNotFoundException())->setModel(Event::class, $ids);
            }

            $archived = 0;
            foreach ($ids as $id) {
                /** @var Event $event */
                $event = $events->get($id);
                if ($organizerId !== null && (int) $event->organizer_id !== $organizerId) {
                    throw ValidationException::withMessages([
                        'events' => ['One or more selected events do not belong to this organizer.'],
                    ]);
                }

                if ($event->isArchived()) {
                    continue;
                }

                $before = $event->only(['status', 'lifecycle_status']);
                $after = ['status' => 0];
                if ($event->lifecycle_status === 'cancelled') {
                    if (!Schema::hasColumn('events', 'archived_at')) {
                        throw ValidationException::withMessages(['event' => 'Deleting a cancelled event requires the latest database update.']);
                    }
                    $after['archived_at'] = now();
                } else {
                    $this->ensureEventCanBeDeleted($event);
                    $after['lifecycle_status'] = Event::ARCHIVED_LIFECYCLE;
                }
                $event->forceFill($after)->save();
                $archived++;

                AuditLogger::record('event.archived', $event, $before, $after, [
                    'records_preserved' => true,
                ]);
            }

            return $archived;
        }, 3);
    }

    public function restoreOrganizerEvent(int $eventId, int $organizerId): void
    {
        DB::transaction(function () use ($eventId, $organizerId): void {
            $event = Event::query()->where('organizer_id', $organizerId)->lockForUpdate()->findOrFail($eventId);
            if (!$event->isArchived()) {
                throw ValidationException::withMessages(['event' => 'Only archived events can be restored.']);
            }

            $before = $event->only(['status', 'lifecycle_status']);
            $isCancelled = $event->lifecycle_status === 'cancelled';
            $after = ['status' => 0, 'lifecycle_status' => $isCancelled ? 'cancelled' : 'scheduled'];
            if ($event->getAttribute('archived_at') !== null) {
                $before['archived_at'] = $event->archived_at;
                $after['archived_at'] = null;
            }
            $event->forceFill($after)->save();
            AuditLogger::record($isCancelled ? 'event.restored_as_cancelled' : 'event.restored_as_draft', $event, $before, $after);
        }, 3);
    }

    private function ensureEventCanBeDeleted(Event $event): void
    {
        if (($event->lifecycle_status ?: 'scheduled') !== 'scheduled' || $event->cancelled_at) {
            throw ValidationException::withMessages(['event' => 'Complete cancellation before deleting this event.']);
        }

        $eventId = $event->id;
        $checkoutInProgress = Schema::hasTable('payment_intents') && PaymentIntent::query()->where('event_id', $eventId)
            ->whereIn('status', ['initialized', 'pending', 'processing', 'verification_required'])->exists();
        $ticketsHeld = Schema::hasTable('ticket_reservations') && TicketReservation::query()->where('event_id', $eventId)
            ->where('status', 'active')->where('expires_at', '>', now())->exists();
        if ($checkoutInProgress || $ticketsHeld) {
            throw ValidationException::withMessages(['event' => 'This event has a checkout in progress. Wait for it to finish or cancel the event first.']);
        }

        if (app(ScannerAdmissionPolicy::class)->hasEnded($event, now())) {
            return;
        }

        $hasBookings = Booking::query()->where('event_id', $eventId)
            ->whereIn('paymentStatus', ['completed', 'paid', 'free', '1', 'pending'])->exists();
        $hasRegistrations = Schema::hasTable('event_registration_submissions') && EventRegistrationSubmission::query()
            ->where('event_id', $eventId)->whereIn('status', ['submitted', 'approved'])->exists();
        $hasInvitations = Schema::hasTable('event_guest_invitations') && EventGuestInvitation::query()
            ->where('event_id', $eventId)->whereIn('status', ['pending', 'accepted'])->exists();
        if ($hasBookings || $hasRegistrations || $hasInvitations) {
            throw ValidationException::withMessages(['event' => 'This event has bookings, registrations or guest invitations. Cancel it before deleting it so attendees and any refunds are handled.']);
        }
    }

    public function archiveOrganizers(array $organizerIds): int
    {
        $ids = $this->normalizeIds($organizerIds, 'organizers');

        return DB::transaction(function () use ($ids) {
            $organizers = Organizer::query()
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($organizers->count() !== count($ids)) {
                throw (new ModelNotFoundException())->setModel(Organizer::class, $ids);
            }

            $archived = 0;
            foreach ($ids as $id) {
                /** @var Organizer $organizer */
                $organizer = $organizers->get($id);
                $activeEvents = Event::query()
                    ->where('organizer_id', $organizer->id)
                    ->where('status', '!=', 0)
                    ->lockForUpdate()
                    ->get();

                foreach ($activeEvents as $event) {
                    $event->status = 0;
                    $event->save();
                }

                if ((int) $organizer->status === 0 && $activeEvents->isEmpty()) {
                    continue;
                }

                $before = ['status' => (int) $organizer->status];
                $organizer->status = 0;
                $organizer->save();
                $archived++;
                $scannerSessionsInvalidated = app(ScannerStaffService::class)->invalidateOrganizerSessions($organizer->id);

                AuditLogger::record('organizer.archived', $organizer, $before, ['status' => 0], [
                    'events_archived' => $activeEvents->count(),
                    'financial_records_preserved' => true,
                    'scanner_sessions_invalidated' => $scannerSessionsInvalidated,
                ]);
            }

            return $archived;
        }, 3);
    }

    private function normalizeIds(array $ids, string $field): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));
        if ($ids === []) {
            throw ValidationException::withMessages([$field => ['Select at least one record.']]);
        }

        return $ids;
    }
}
