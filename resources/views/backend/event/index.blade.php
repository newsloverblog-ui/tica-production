@extends('backend.layout')

@section('style')
  <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/admin-events.css') }}?v={{ tica_asset_version('assets/tica-ui/css/admin-events.css') }}">
@endsection

@section('content')
  @php
    $archivedView = request()->boolean('archived');
    $typeFilter = request()->input('event_type');
    $langCode = request()->input('language', $language->code);
    $now = now();
  @endphp

  <div class="admin-events">
    <header class="admin-events__header">
      <div>
        <h1>{{ $archivedView ? __('Archived events') : __('Events') }}</h1>
        <p>{{ __('See which events are live on the website, and change status, featuring or details in one place.') }}</p>
      </div>
      <div class="admin-events__header-actions">
        <a href="{{ route('admin.event_cancellations.index') }}" class="ae-btn ae-btn--quiet">
          <i class="fas fa-ban" aria-hidden="true"></i>{{ __('Cancellations') }}
        </a>
        <div class="dropdown">
          <button class="ae-btn ae-btn--primary" type="button" id="addEventMenu" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
            <i class="fas fa-plus" aria-hidden="true"></i>{{ __('Add event') }}
          </button>
          <div class="dropdown-menu dropdown-menu-right ae-menu" aria-labelledby="addEventMenu">
            <a href="{{ route('add.event.event', ['type' => 'venue']) }}" class="dropdown-item"><i class="fas fa-map-marker-alt" aria-hidden="true"></i>{{ __('Venue event') }}</a>
            <a href="{{ route('add.event.event', ['type' => 'online']) }}" class="dropdown-item"><i class="fas fa-video" aria-hidden="true"></i>{{ __('Online event') }}</a>
          </div>
        </div>
      </div>
    </header>

    @unless ($archivedView)
      <div class="admin-events__stats" aria-label="{{ __('Event summary') }}">
        <article><span>{{ __('All events') }}</span><strong>{{ number_format($summary['total']) }}</strong></article>
        <article><span>{{ __('Active') }}</span><strong>{{ number_format($summary['active']) }}</strong></article>
        <article><span>{{ __('Active and upcoming') }}</span><strong>{{ number_format($summary['upcoming']) }}</strong></article>
        <article><span>{{ __('Featured') }}</span><strong>{{ number_format($summary['featured']) }}</strong></article>
      </div>
    @endunless

    @if ($errors->any())
      <div class="admin-events__alert" role="alert"><i class="fas fa-exclamation-circle" aria-hidden="true"></i>{{ $errors->first() }}</div>
    @endif

    <section class="admin-events__surface">
      <div class="admin-events__toolbar">
        <nav class="ae-tabs" aria-label="{{ __('Event type') }}">
          @foreach ([null => __('All'), 'venue' => __('Venue'), 'online' => __('Online')] as $value => $label)
            <a href="{{ route('admin.event_management.event', array_filter(['language' => $langCode, 'event_type' => $value ?: null, 'archived' => $archivedView ? 1 : null, 'title' => request('title')])) }}"
              @class(['is-active' => (string) $typeFilter === (string) $value])>{{ $label }}</a>
          @endforeach
        </nav>

        <form class="ae-search" action="" method="get" role="search">
          <input type="hidden" name="archived" value="{{ (int) $archivedView }}">
          <input type="hidden" name="language" value="{{ $langCode }}">
          @if ($typeFilter)<input type="hidden" name="event_type" value="{{ $typeFilter }}">@endif
          <i class="fas fa-search" aria-hidden="true"></i>
          <input type="search" name="title" value="{{ request()->input('title') }}" placeholder="{{ __('Search events') }}" aria-label="{{ __('Search events') }}">
        </form>

        <div class="ae-toolbar-end">
          @if (!empty($langs) && count($langs) > 1)
            <select class="ae-select" aria-label="{{ __('Language') }}"
              onchange="window.location='{{ url()->current() . '?language=' }}' + this.value + '&event_type={{ $typeFilter }}'">
              @foreach ($langs as $lang)
                <option value="{{ $lang->code }}" @selected($lang->code == $langCode)>{{ $lang->name }}</option>
              @endforeach
            </select>
          @endif
          <a href="{{ request()->fullUrlWithQuery(['archived' => $archivedView ? 0 : 1, 'page' => 1]) }}" class="ae-btn ae-btn--quiet ae-btn--sm">
            <i class="fas fa-{{ $archivedView ? 'calendar-alt' : 'archive' }}" aria-hidden="true"></i>{{ $archivedView ? __('Current events') : __('Archived') }}
          </a>
          <button class="ae-btn ae-btn--danger ae-btn--sm d-none bulk-delete" data-action="delete-event"
            data-href="{{ route('admin.event_management.bulk_delete_event') }}">
            <i class="fas fa-trash" aria-hidden="true"></i>{{ __('Delete selected') }}
          </button>
        </div>
      </div>

      @if (count($events) == 0)
        <div class="admin-events__empty">
          <i class="fas fa-calendar-alt" aria-hidden="true"></i>
          <strong>{{ __('No events found') }}</strong>
          <span>{{ request('title') ? __('Try a different search.') : __('Events you or organisers create will show here.') }}</span>
        </div>
      @else
        <div class="admin-events__list" role="list">
          <div class="ae-row ae-row--head" aria-hidden="true">
            <span><input type="checkbox" class="bulk-check" data-val="all" aria-label="{{ __('Select all events') }}"></span>
            <span>{{ __('Event') }}</span>
            <span>{{ __('On the website') }}</span>
            <span>{{ __('Status') }}</span>
            <span>{{ __('Featured') }}</span>
            <span></span>
          </div>

          @foreach ($events as $event)
            @php
              $lifecycle = $event->isArchived() ? 'archived' : ($event->lifecycle_status ?: 'scheduled');
              $endsAt = $event->end_date_time ? \Illuminate\Support\Carbon::parse($event->end_date_time) : null;
              $startsAt = $event->start_date ? \Illuminate\Support\Carbon::parse(trim($event->start_date . ' ' . ($event->start_time ?? ''))) : null;
              $visibility = $event->visibility ?: 'public';
              // The same checks the public event list uses, so admins can see why an event is not showing.
              [$liveState, $liveLabel, $liveHint] = match (true) {
                $lifecycle === 'archived' => ['muted', __('Archived'), __('Deleted events stay here with their records.')],
                $lifecycle === 'cancelled' => ['danger', __('Cancelled'), __('Buyers see a cancellation notice.')],
                $lifecycle === 'cancellation_pending' => ['warning', __('Cancelling'), __('Refunds are being processed.')],
                (int) $event->status !== 1 => ['muted', __('Hidden'), __('Inactive. Turn on Status to publish it.')],
                $endsAt && $endsAt->lt($now) => ['muted', __('Ended'), __('Finished :date', ['date' => $endsAt->format('j M Y')])],
                $visibility !== 'public' => ['info', __('Link only'), __('Visibility is :v, so it is not listed.', ['v' => $visibility])],
                default => ['live', __('Live'), __('Listed on the website.')],
              };
              $canToggle = $lifecycle === 'scheduled';
              $thumb = \App\Support\PublicImage::flyer($event->thumbnail);
            @endphp
            <div class="ae-row" role="listitem">
              <span class="ae-check">
                @unless ($event->isArchived())
                  <input type="checkbox" class="bulk-check" data-val="{{ $event->id }}" aria-label="{{ __('Select :title', ['title' => $event->title]) }}">
                @endunless
              </span>

              <div class="ae-event">
                <span class="ae-thumb">
                  @if ($thumb)<img src="{{ $thumb }}" alt="" loading="lazy">@else<i class="fas fa-image" aria-hidden="true"></i>@endif
                </span>
                <div class="ae-event__text">
                  <a class="ae-event__title" target="_blank" rel="noopener"
                    href="{{ route('admin.event.preview', ['slug' => $event->slug, 'id' => $event->id]) }}">{{ $event->title }}</a>
                  <div class="ae-meta">
                    @if ($startsAt)<span><i class="far fa-calendar" aria-hidden="true"></i>{{ $startsAt->format($event->start_time ? 'j M Y, g:i a' : 'j M Y') }}</span>@endif
                    <span><i class="fas fa-{{ $event->event_type === 'online' ? 'video' : 'map-marker-alt' }}" aria-hidden="true"></i>{{ $event->event_type === 'online' ? __('Online') : __('Venue') }}</span>
                    @if ($event->category)<span>{{ $event->category }}</span>@endif
                  </div>
                  <div class="ae-meta ae-meta--owner">
                    @if ($event->organizer)
                      <a target="_blank" href="{{ route('admin.organizer_management.organizer_details', ['id' => $event->organizer_id, 'language' => $defaultLang->code]) }}">
                        <i class="far fa-user" aria-hidden="true"></i>{{ $event->organizer->username }}</a>
                    @else
                      <span><i class="fas fa-shield-alt" aria-hidden="true"></i>{{ __('Created by admin') }}</span>
                    @endif
                  </div>
                </div>
              </div>

              <div class="ae-cell ae-cell--live" data-label="{{ __('On the website') }}">
                <span class="ae-live ae-live--{{ $liveState }}">{{ $liveLabel }}</span>
                <small class="ae-hint">{{ $liveHint }}</small>
              </div>

              <div class="ae-cell ae-cell--status" data-label="{{ __('Status') }}">
                @if ($canToggle)
                  <form action="{{ route('admin.event_management.event.event_status', ['id' => $event->id, 'language' => $langCode]) }}" method="post">
                    @csrf
                    <input type="hidden" name="status" value="{{ (int) $event->status === 1 ? 0 : 1 }}">
                    <button type="submit" class="ae-switch {{ (int) $event->status === 1 ? 'is-on' : '' }}" role="switch"
                      aria-checked="{{ (int) $event->status === 1 ? 'true' : 'false' }}"
                      title="{{ (int) $event->status === 1 ? __('Click to deactivate') : __('Click to activate') }}">
                      <span class="ae-switch__track"><span class="ae-switch__dot"></span></span>
                      <span class="ae-switch__label">{{ (int) $event->status === 1 ? __('Active') : __('Inactive') }}</span>
                    </button>
                  </form>
                @else
                  <span class="ae-switch is-locked" title="{{ __('Cancelled and archived events cannot be reactivated.') }}">
                    <span class="ae-switch__track"><span class="ae-switch__dot"></span></span>
                    <span class="ae-switch__label">{{ __('Locked') }}</span>
                  </span>
                @endif
              </div>

              <div class="ae-cell ae-cell--featured" data-label="{{ __('Featured') }}">
                <form action="{{ route('admin.event_management.event.update_featured', ['id' => $event->id]) }}" method="post">
                  @csrf
                  <input type="hidden" name="is_featured" value="{{ $event->is_featured === 'yes' ? 'no' : 'yes' }}">
                  <button type="submit" class="ae-star {{ $event->is_featured === 'yes' ? 'is-on' : '' }}"
                    aria-pressed="{{ $event->is_featured === 'yes' ? 'true' : 'false' }}"
                    title="{{ $event->is_featured === 'yes' ? __('Remove from featured') : __('Feature on the home page') }}">
                    <i class="{{ $event->is_featured === 'yes' ? 'fas' : 'far' }} fa-star" aria-hidden="true"></i>
                    <span>{{ $event->is_featured === 'yes' ? __('Featured') : __('Feature') }}</span>
                  </button>
                </form>
              </div>

              <div class="ae-actions">
                @unless ($event->isArchived())
                  <a class="ae-icon-btn" href="{{ route('admin.event_builder.edit', ['id' => $event->id]) }}" title="{{ __('Edit event') }}">
                    <i class="fas fa-pen" aria-hidden="true"></i><span>{{ __('Edit') }}</span>
                  </a>
                  @if ($event->event_type == 'venue')
                    <a class="ae-icon-btn" href="{{ route('admin.event.ticket', ['language' => $langCode, 'event_id' => $event->id, 'event_type' => $event->event_type]) }}" title="{{ __('Manage tickets') }}">
                      <i class="fas fa-ticket-alt" aria-hidden="true"></i><span>{{ __('Tickets') }}</span>
                    </a>
                  @endif
                  <div class="dropdown">
                    <button class="ae-icon-btn ae-icon-btn--more" type="button" id="eventActions-{{ $event->id }}" data-toggle="dropdown"
                      aria-haspopup="true" aria-expanded="false" aria-label="{{ __('More actions for :title', ['title' => $event->title]) }}">
                      <i class="fas fa-ellipsis-h" aria-hidden="true"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-right ae-menu" aria-labelledby="eventActions-{{ $event->id }}">
                      <a class="dropdown-item" target="_blank" rel="noopener" href="{{ route('admin.event.preview', ['slug' => $event->slug, 'id' => $event->id]) }}">
                        <i class="fas fa-external-link-alt" aria-hidden="true"></i>{{ __('Preview page') }}
                      </a>
                      @if (in_array($lifecycle, ['scheduled', 'cancellation_pending'], true))
                        <div class="dropdown-divider"></div>
                        <button type="button" class="dropdown-item text-danger" data-toggle="modal" data-target="#cancelEventModal-{{ $event->id }}">
                          <i class="fas fa-ban" aria-hidden="true"></i>{{ __('Cancel event') }}
                        </button>
                      @endif
                      <form class="deleteForm" action="{{ route('admin.event_management.delete_event', ['id' => $event->id]) }}" method="post">
                        @csrf
                        <button type="submit" class="dropdown-item text-danger deleteBtn" data-action="delete-event">
                          <i class="fas fa-trash-alt" aria-hidden="true"></i>{{ __('Delete event') }}
                        </button>
                      </form>
                    </div>
                  </div>
                @else
                  <a class="ae-icon-btn" target="_blank" rel="noopener" href="{{ route('admin.event.preview', ['slug' => $event->slug, 'id' => $event->id]) }}" title="{{ __('Preview') }}">
                    <i class="fas fa-eye" aria-hidden="true"></i><span>{{ __('View') }}</span>
                  </a>
                @endunless
              </div>
            </div>
          @endforeach
        </div>

        @foreach ($events as $event)
          @if (!$event->isArchived() && in_array($event->lifecycle_status ?: 'scheduled', ['scheduled', 'cancellation_pending'], true))
            @include('shared.event-cancellation-dialog', ['cancelUrl' => route('admin.event_cancellations.store', $event->id)])
          @endif
        @endforeach
      @endif

      @if ($events->hasPages())
        <div class="admin-events__footer">{{ $events->withQueryString()->links() }}</div>
      @endif
    </section>
  </div>
@endsection
