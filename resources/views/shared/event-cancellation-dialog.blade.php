<div class="modal fade" id="cancelEventModal-{{ $event->id }}" tabindex="-1" role="dialog"
  aria-labelledby="cancelEventTitle-{{ $event->id }}" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <div class="modal-content">
      <form method="post" action="{{ $cancelUrl }}">
        @csrf
        <div class="modal-header">
          <h5 class="modal-title" id="cancelEventTitle-{{ $event->id }}">{{ __('Cancel event') }}</h5>
          <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
          <p class="font-weight-bold">{{ $event->title }}</p>
          <p>{{ __('This immediately closes ticket sales and queues attendee notices and eligible refunds.') }}</p>
          <div class="form-group mb-0">
            <label for="cancelEventReason-{{ $event->id }}">{{ __('Why is this event being cancelled?') }}</label>
            <textarea class="form-control" name="reason" id="cancelEventReason-{{ $event->id }}" rows="4" maxlength="2000" required aria-describedby="cancelEventReasonHelp-{{ $event->id }}"></textarea>
            <small class="form-text" id="cancelEventReasonHelp-{{ $event->id }}">{{ __('Customers will see this reason in their cancellation email.') }}</small>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-dismiss="modal">{{ __('Keep event') }}</button>
          <button type="submit" class="btn btn-danger">{{ __('Cancel event') }}</button>
        </div>
      </form>
    </div>
  </div>
</div>
