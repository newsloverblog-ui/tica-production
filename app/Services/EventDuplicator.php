<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Event\Booking;
use App\Models\Event\Ticket;
use App\Models\EventGuestInvitation;
use App\Models\EventRegistrationSubmission;
use App\Services\TicaUi\EventBuilderPrefill;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Organiser rights over their own events beyond create, edit, cancel and
 * delete: copy an event as a new draft, and take a live event with no sales
 * back to draft.
 */
class EventDuplicator
{
    /** Copies the event, its content, dates, ticket types, programme and seating as a new draft. */
    public function duplicate(Event $source): Event
    {
        return DB::transaction(function () use ($source) {
            $now = now();
            $event = $this->row('events', $source->id);
            unset($event['id']);
            $event = array_merge($event, [
                'status' => 0,
                'sales_closed_at' => null,
                'cancelled_at' => null,
                'cancellation_reason' => null,
                'is_featured' => 'no',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach (['lifecycle_status' => 'scheduled', 'archived_at' => null] as $column => $value) {
                if (Schema::hasColumn('events', $column)) {
                    $event[$column] = $value;
                }
            }
            $eventId = (int) DB::table('events')->insertGetId($event);

            foreach (DB::table('event_contents')->where('event_id', $source->id)->get() as $content) {
                $copy = $this->fresh((array) $content, ['event_id' => $eventId], $now);
                $copy['title'] = Str::limit((string) $content->title, 240, '') . ' (copy)';
                $copy['slug'] = createSlug($copy['title']);
                DB::table('event_contents')->insert($copy);
            }
            $this->copyRows('event_dates', $source->id, $eventId, $now);
            $this->copyRows('event_images', $source->id, $eventId, $now);

            $tickets = $this->copyTickets($source, $eventId, $now);
            $this->copyProgramme($source->id, $eventId, $now);
            $this->copySeating($source->id, $eventId, $tickets, $now);

            $copy = Event::query()->findOrFail($eventId);
            AuditLogger::record('event.duplicated', $copy, [], ['source_event_id' => $source->id, 'status' => 0]);

            return $copy;
        }, 3);
    }

    /** Takes a live event back to draft. Only possible before anyone has a ticket or a place. */
    public function unpublish(Event $event): void
    {
        DB::transaction(function () use ($event) {
            $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ((int) $event->status !== 1 || ($event->lifecycle_status ?: 'scheduled') !== 'scheduled') {
                throw ValidationException::withMessages(['event' => 'Only a live event can be moved back to draft.']);
            }
            $taken = Booking::query()->where('event_id', $event->id)
                ->whereIn('paymentStatus', ['completed', 'paid', 'free', '1', 'pending'])->exists()
                || (Schema::hasTable('event_registration_submissions') && EventRegistrationSubmission::query()
                    ->where('event_id', $event->id)->whereIn('status', ['submitted', 'approved'])->exists())
                || (Schema::hasTable('event_guest_invitations') && EventGuestInvitation::query()
                    ->where('event_id', $event->id)->whereIn('status', ['pending', 'accepted'])->exists());
            if ($taken) {
                throw ValidationException::withMessages(['event' => 'People already have tickets or places for this event. Pause sales instead, or cancel the event so they are told and refunded.']);
            }
            $event->forceFill(['status' => 0])->save();
            AuditLogger::record('event.unpublished', $event, ['status' => 1], ['status' => 0]);
        }, 3);
    }

    /** @return array<int, int> old ticket id => new ticket id */
    private function copyTickets(Event $source, int $eventId, $now): array
    {
        $map = [];
        $tickets = Ticket::query()->where('event_id', $source->id)->orderBy('id')->get();
        foreach ($tickets as $ticket) {
            $row = $this->fresh($this->row('tickets', $ticket->id), ['event_id' => $eventId], $now);
            if (array_key_exists('deleted_at', $row) && $row['deleted_at'] !== null) {
                continue;
            }
            // The copy starts with the original's full quantity: what's left plus what sold or is held.
            if ($ticket->ticket_available_type === 'limited' && $ticket->ticket_available !== null) {
                $row['ticket_available'] = (int) $ticket->ticket_available + EventBuilderPrefill::soldFor($ticket) + EventBuilderPrefill::heldFor($ticket);
            }
            $map[$ticket->id] = (int) DB::table('tickets')->insertGetId($row);
        }
        foreach (['ticket_contents', 'variation_contents'] as $table) {
            if (!Schema::hasTable($table) || $map === []) {
                continue;
            }
            foreach (DB::table($table)->whereIn('ticket_id', array_keys($map))->get() as $content) {
                DB::table($table)->insert($this->fresh((array) $content, ['ticket_id' => $map[$content->ticket_id]], $now));
            }
        }

        return $map;
    }

    private function copyProgramme(int $sourceId, int $eventId, $now): void
    {
        $people = [];
        if (Schema::hasTable('event_programme_people')) {
            foreach (DB::table('event_programme_people')->where('event_id', $sourceId)->get() as $person) {
                $people[$person->id] = (int) DB::table('event_programme_people')->insertGetId($this->fresh((array) $person, ['event_id' => $eventId], $now));
            }
        }
        if (Schema::hasTable('event_agenda_items')) {
            foreach (DB::table('event_agenda_items')->where('event_id', $sourceId)->get() as $item) {
                DB::table('event_agenda_items')->insert($this->fresh((array) $item, [
                    'event_id' => $eventId,
                    'programme_person_id' => $item->programme_person_id ? ($people[$item->programme_person_id] ?? null) : null,
                ], $now));
            }
        }
    }

    private function copySeating(int $sourceId, int $eventId, array $tickets, $now): void
    {
        if (!Schema::hasTable('seating_sections')) {
            return;
        }
        $sections = [];
        foreach (DB::table('seating_sections')->where('event_id', $sourceId)->get() as $section) {
            $sections[$section->id] = (int) DB::table('seating_sections')->insertGetId($this->fresh((array) $section, [
                'event_id' => $eventId,
                'ticket_id' => $section->ticket_id ? ($tickets[$section->ticket_id] ?? null) : null,
            ], $now));
        }
        $rows = [];
        if (Schema::hasTable('seating_rows')) {
            foreach (DB::table('seating_rows')->where('event_id', $sourceId)->get() as $row) {
                if (!isset($sections[$row->section_id])) {
                    continue;
                }
                $rows[$row->id] = (int) DB::table('seating_rows')->insertGetId($this->fresh((array) $row, [
                    'event_id' => $eventId, 'section_id' => $sections[$row->section_id],
                ], $now));
            }
        }
        if (Schema::hasTable('event_seats')) {
            foreach (DB::table('event_seats')->where('event_id', $sourceId)->orderBy('id')->get() as $seat) {
                if (!isset($sections[$seat->section_id], $rows[$seat->row_id])) {
                    continue;
                }
                $copy = $this->fresh((array) $seat, [
                    'event_id' => $eventId,
                    'section_id' => $sections[$seat->section_id],
                    'row_id' => $rows[$seat->row_id],
                    'ticket_id' => $seat->ticket_id ? ($tickets[$seat->ticket_id] ?? null) : null,
                ], $now);
                // Sold or held seats in the original are free again in the copy.
                $copy['status'] = ($seat->status ?? 'available') === 'unavailable' ? 'unavailable' : 'available';
                if (array_key_exists('public_id', $copy)) {
                    $copy['public_id'] = (string) Str::uuid();
                }
                DB::table('event_seats')->insert($copy);
            }
        }
    }

    private function copyRows(string $table, int $sourceId, int $eventId, $now): void
    {
        if (!Schema::hasTable($table)) {
            return;
        }
        foreach (DB::table($table)->where('event_id', $sourceId)->get() as $row) {
            DB::table($table)->insert($this->fresh((array) $row, ['event_id' => $eventId], $now));
        }
    }

    private function row(string $table, int $id): array
    {
        return (array) DB::table($table)->where('id', $id)->first();
    }

    private function fresh(array $row, array $overrides, $now): array
    {
        unset($row['id']);
        foreach (['created_at', 'updated_at'] as $stamp) {
            if (array_key_exists($stamp, $row)) {
                $row[$stamp] = $now;
            }
        }

        return array_merge($row, $overrides);
    }
}
