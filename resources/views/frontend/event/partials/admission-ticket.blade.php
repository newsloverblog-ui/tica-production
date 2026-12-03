@php
  $design = (array) $ticket->ticket?->design_settings;
  $show = static fn ($field) => !array_key_exists('show_'.$field, $design)
    || filter_var($design['show_'.$field], FILTER_VALIDATE_BOOLEAN);
  $type = $show('category') ? ($ticket->variation_name ?: $ticket->ticket?->title) : null;
  $category = $show('category') ? ($event['category'] ?? null) : null;
  $holder = $ticket->holder_name ?: trim($booking->fname . ' ' . $booking->lname);
  $status = $ticket->status === 'issued' ? __('Active') : __(ucfirst(str_replace('_', ' ', $ticket->status)));
  $eventFields = array_filter([
    'name' => [__('Name'), $show('attendee') ? $holder : null],
    'type' => [__('Ticket'), $type],
    'date' => [__('Date'), $show('date') ? $event['date'] : null],
    'time' => [__('Time'), $show('date') ? ($event['time'] ?? null) : null],
    'venue' => [__('Venue'), $show('venue') ? $event['venue'] : null],
  ], static fn ($field) => filled($field[1]));
  $artwork = $event['artwork'];
  $groupSize = (int) $ticket->admission_group_size;
  $number = filled($ticket->ticket_number) ? $ticket->ticket_number : null;
  $reference = $number ?? ($booking->order_reference . '-' . $ticket->sequence);
  $seating = array_filter([
    'section' => [__('Section'), $show('section') ? $ticket->assignedSectionName() : null],
    'row' => [__('Row'), $show('row') ? $ticket->row_label : null],
    'seat' => [__('Seat'), $show('seat') ? $ticket->seat_label : null],
  ], static fn ($field) => filled($field[1]));
@endphp
<article class="admission-ticket">
  <table class="admission-ticket__layout" role="presentation">
    <tr>
      <td @class(['admission-ticket__event', 'admission-ticket__event--full' => !$artwork])>
        <div class="admission-ticket__poster">
          <p class="admission-ticket__type">{{ $category ?: __('Event ticket') }}</p>
          <h2>{{ $event['title'] }}</h2>
          @if ($eventFields)
            <dl class="admission-ticket__details admission-ticket__event-details">
              @foreach ($eventFields as $field => [$label, $value])
                <div @class(['admission-ticket__detail', 'admission-ticket__detail--wide' => $field === 'venue'])>
                  <dt>{{ $label }}</dt>
                  <dd>{{ $value }}</dd>
                </div>
              @endforeach
            </dl>
          @endif
        </div>
      </td>
      @if ($artwork)
        <td class="admission-ticket__artwork" role="img" aria-label="{{ __('Event flyer') }}" style="background-image: url('{{ $artwork }}')"></td>
      @endif
      <td class="admission-ticket__stub">
        <div class="admission-ticket__entry">
          <div class="admission-ticket__pass">
            <p class="admission-ticket__label">{{ __('Admit one') }}</p>
            @if ($groupSize > 1)
              <p class="admission-ticket__group">{{ __('Group ticket · admits :count total', ['count' => $groupSize]) }}</p>
            @endif
            @if ($show('status'))
              <p @class(['admission-ticket__status', 'admission-ticket__status--active' => $ticket->status === 'issued'])>{{ $status }}</p>
            @endif
            @if ($show('number') || $seating)
              <dl class="admission-ticket__details">
                @if ($show('number'))
                  <div class="admission-ticket__detail admission-ticket__detail--wide">
                    <dt>{{ $number !== null ? __('Ticket number') : __('Ticket reference') }}</dt>
                    <dd>{{ $reference }}</dd>
                  </div>
                @endif
                @foreach ($seating as $field => [$label, $value])
                  <div @class(['admission-ticket__detail', 'admission-ticket__detail--wide' => $field === 'section'])>
                    <dt>{{ $label }}</dt>
                    <dd>{{ $value }}</dd>
                  </div>
                @endforeach
              </dl>
            @endif
          </div>
          <div class="admission-ticket__scan">
            @if ($ticket->qr_data_uri)
              <img class="admission-ticket__qr" src="{{ $ticket->qr_data_uri }}" width="146" height="146" alt="{{ __('Ticket QR code') }}">
              <p class="admission-ticket__hint">{{ $groupSize > 1 ? __('One QR per guest') : __('Show this QR code at entry') }}</p>
            @elseif (!$show('status'))
              <p class="admission-ticket__hint">{{ $status }}</p>
            @endif
          </div>
        </div>
      </td>
    </tr>
  </table>
</article>
