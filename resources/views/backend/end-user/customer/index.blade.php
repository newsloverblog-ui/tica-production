@extends('backend.layout')

@section('style')
  <link rel="stylesheet" href="{{ asset('assets/tica-ui/css/admin-directory.css') }}?v={{ tica_asset_version('assets/tica-ui/css/admin-directory.css') }}">
@endsection

@section('content')
  <div class="tica-directory-page tica-directory-page--customers">
    <div class="directory-overview">
      <header class="organizer-overview-header">
        <div>
          <h1>{{ __('Customers') }}</h1>
          <p>{{ __('Manage customer accounts, verification and booking access.') }}</p>
        </div>
        <div class="directory-header-actions">
          <a class="directory-btn directory-btn--quiet" href="{{ route('admin.broadcast.index', ['audience' => 'customers']) }}"><i class="far fa-paper-plane" aria-hidden="true"></i>{{ __('Message all customers') }}</a>
          <a class="directory-btn directory-btn--primary" href="{{ route('admin.organizer_management.add_customer') }}"><i class="fas fa-plus" aria-hidden="true"></i>{{ __('Add customer') }}</a>
        </div>
      </header>
      <nav class="organizer-tools" aria-label="{{ __('Customer tools') }}">
        <a href="{{ route('admin.customer_privacy_requests.index') }}"><i class="fas fa-user-shield" aria-hidden="true"></i>{{ __('Privacy requests') }}</a>
        <a href="{{ route('admin.directory_exports.index', ['directory' => 'customers']) }}"><i class="fas fa-clock" aria-hidden="true"></i>{{ __('Export history') }}</a>
      </nav>
    </div>

    <dl class="organizer-summary" aria-label="{{ __('Customer summary') }}">
      @foreach ([
        ['total', __('All customers'), 'fas fa-users'],
        ['active', __('Active'), 'fas fa-user-check'],
        ['verified', __('Email verified'), 'fas fa-envelope'],
        ['with_orders', __('With bookings'), 'fas fa-ticket-alt'],
      ] as [$key, $label, $icon])
        <div class="organizer-summary__metric">
          <i class="{{ $icon }}" aria-hidden="true"></i>
          <dt>{{ $label }}</dt>
          <dd>{{ number_format($summary[$key]) }}</dd>
        </div>
      @endforeach
    </dl>

    <section class="directory-surface">
      <div class="directory-toolbar">
        <form class="directory-filter" action="{{ route('admin.organizer_management.registered_customer') }}" method="GET">
          <label class="directory-search"><i class="fas fa-search" aria-hidden="true"></i><input name="info" type="search" value="{{ request('info') }}" placeholder="{{ __('Search name, username or email') }}"></label>
          <select name="status" aria-label="{{ __('Account status') }}"><option value="">{{ __('All accounts') }}</option><option value="1" @selected(request('status') === '1')>{{ __('Active') }}</option><option value="0" @selected(request('status') === '0')>{{ __('Inactive') }}</option></select>
          <select name="verified" aria-label="{{ __('Email verification') }}"><option value="">{{ __('Any verification') }}</option><option value="1" @selected(request('verified') === '1')>{{ __('Email verified') }}</option><option value="0" @selected(request('verified') === '0')>{{ __('Not verified') }}</option></select>
          <select name="sort" aria-label="{{ __('Sort') }}"><option value="">{{ __('Newest first') }}</option><option value="oldest" @selected(request('sort') === 'oldest')>{{ __('Oldest first') }}</option><option value="az" @selected(request('sort') === 'az')>{{ __('Name A–Z') }}</option><option value="za" @selected(request('sort') === 'za')>{{ __('Name Z–A') }}</option></select>
          <button class="directory-btn directory-btn--quiet" type="submit">{{ __('Filter') }}</button>
          @if(request()->hasAny(['info','status','verified','sort']))<a class="directory-clear" href="{{ route('admin.organizer_management.registered_customer') }}">{{ __('Clear') }}</a>@endif
        </form>
        <form class="directory-export" method="POST" action="{{ route('admin.customer_management.export') }}">@csrf<input type="hidden" name="search" value="{{ request('info') }}"><input type="hidden" name="status" value="{{ request('status') }}"><input type="hidden" name="verified" value="{{ request('verified') }}"><select name="format" aria-label="{{ __('Export format') }}"><option value="csv">CSV</option><option value="xlsx">Excel</option></select><button class="directory-btn directory-btn--quiet" type="submit"><i class="fas fa-file-export" aria-hidden="true"></i>{{ __('Export customers') }}</button></form>
      </div>

      <div class="directory-table-wrap"><table class="directory-table directory-table--people"><thead><tr><th><input type="checkbox" class="bulk-check" data-val="all" aria-label="{{ __('Select all customers') }}"></th><th>{{ __('Customer') }}</th><th>{{ __('Contact') }}</th><th>{{ __('Account') }}</th><th>{{ __('Verification') }}</th><th><span class="sr-only">{{ __('Actions') }}</span></th></tr></thead><tbody>
      @forelse($customers as $customer)
        @php $customerName = trim($customer->fname.' '.$customer->lname) ?: $customer->username; $initials = mb_strtoupper(mb_substr($customer->fname ?: $customer->username ?: 'C',0,1).mb_substr($customer->lname ?: '',0,1)); @endphp
        <tr>
          <td data-label=""><input type="checkbox" class="bulk-check" data-val="{{ $customer->id }}" aria-label="{{ __('Select :name',['name'=>$customerName]) }}"></td>
          <td data-label="{{ __('Customer') }}"><div class="directory-person"><span class="directory-avatar directory-avatar--customer"><span>{{ $initials }}</span>@if($customer->photo)<img src="{{ asset('assets/admin/img/customer-profile/'.$customer->photo) }}" alt="">@endif</span><span><strong>{{ $customerName }}</strong><small>{{ '@'.$customer->username }}</small></span></div></td>
          <td data-label="{{ __('Contact') }}"><strong>{{ $customer->email }}</strong><small>{{ $customer->phone ?: __('No phone added') }}</small></td>
          <td data-label="{{ __('Account') }}"><span class="directory-status directory-status--{{ (int)$customer->status === 1 ? 'ready' : 'muted' }}">{{ (int)$customer->status === 1 ? __('Active') : __('Suspended') }}</span></td>
          <td data-label="{{ __('Verification') }}"><form action="{{ route('admin.customer_management.customer.update_email_status',['id'=>$customer->id]) }}" method="post">@csrf<select class="directory-state-select" name="email_status" onchange="this.form.submit()"><option value="1" @selected($customer->email_verified_at)>{{ __('Verified') }}</option><option value="0" @selected(!$customer->email_verified_at)>{{ __('Not verified') }}</option></select></form></td>
          <td class="directory-table-action"><div class="dropdown"><button class="directory-more" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" aria-label="{{ __('Actions for :name',['name'=>$customerName]) }}"><i class="fas fa-ellipsis-h" aria-hidden="true"></i></button><div class="dropdown-menu dropdown-menu-right">
            <a class="dropdown-item" href="{{ route('admin.customer_management.customer_details',['id'=>$customer->id,'language'=>$defaultLang->code]) }}"><i class="fas fa-chart-bar" aria-hidden="true"></i>{{ __('Bookings and details') }}</a>
            <a class="dropdown-item" href="{{ route('admin.customer_management.customer_edit',['id'=>$customer->id]) }}"><i class="fas fa-pen" aria-hidden="true"></i>{{ __('Edit customer') }}</a>
            <button class="dropdown-item" type="button" data-toggle="modal" data-target="#customerMessageModal" data-customer-message data-customer-name="{{ $customerName }}" data-message-url="{{ route('admin.customer_management.customer.message',['id'=>$customer->id]) }}"><i class="fas fa-envelope" aria-hidden="true"></i>{{ __('Message customer') }}</button>
            <a class="dropdown-item" href="{{ route('admin.customer_management.customer.change_password',['id'=>$customer->id]) }}"><i class="fas fa-key" aria-hidden="true"></i>{{ __('Reset access') }}</a>
            <form method="post" action="{{ route('admin.customer_management.secret_login', ['id'=>$customer->id], absolute: false) }}">@csrf<button class="dropdown-item" type="submit"><i class="fas fa-user-shield" aria-hidden="true"></i>{{ __('Sign in as customer') }}</button></form>
            <div class="dropdown-divider"></div>
            <form action="{{ route('admin.customer_management.customer.update_account_status',['id'=>$customer->id]) }}" method="post" data-confirm="{{ (int)$customer->status === 1 ? __('Suspend this customer? They will lose access until reactivated.') : __('Reactivate this customer and restore account access?') }}">@csrf<input type="hidden" name="account_status" value="{{ (int)$customer->status === 1 ? 0 : 1 }}"><button type="submit" class="dropdown-item"><i class="fas fa-{{ (int)$customer->status === 1 ? 'pause-circle' : 'check-circle' }}" aria-hidden="true"></i>{{ (int)$customer->status === 1 ? __('Suspend customer') : __('Reactivate customer') }}</button></form>
            <form action="{{ route('admin.customer_management.customer_delete',['id'=>$customer->id]) }}" method="post" data-confirm="{{ __('Delete this customer’s access? Booking, order and support history will stay preserved.') }}">@csrf<button type="submit" class="dropdown-item text-danger"><i class="fas fa-trash-alt" aria-hidden="true"></i>{{ __('Delete customer') }}</button></form>
          </div></div></td>
        </tr>
      @empty
        <tr><td colspan="6"><div class="directory-empty"><i class="fas fa-user-friends" aria-hidden="true"></i><strong>{{ __('No customers match these filters') }}</strong><span>{{ __('Try a broader search or clear the filters.') }}</span></div></td></tr>
      @endforelse
      </tbody></table></div>
      <div class="directory-footer"><button class="directory-btn directory-btn--quiet d-none bulk-delete" data-action="archive" data-href="{{ route('admin.customer_management.bulk_delete_customer') }}"><i class="fas fa-archive" aria-hidden="true"></i>{{ __('Archive selected') }}</button><div class="directory-pagination">{{ $customers->links() }}</div></div>
    </section>
  </div>

  <div class="modal fade customer-message-modal" id="customerMessageModal" tabindex="-1" role="dialog" aria-labelledby="customerMessageTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
      <div class="modal-content">
        <form id="customerMessageForm" method="POST" action="">
          @csrf
          <div class="modal-header">
            <div><h2 class="modal-title" id="customerMessageTitle">{{ __('Message customer') }}</h2><p>{{ __('To') }} <strong id="customerMessageRecipient">—</strong></p></div>
            <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('Close') }}"><span aria-hidden="true">&times;</span></button>
          </div>
          <div class="modal-body">
            <label for="customerMessageSubject">{{ __('Subject') }}</label>
            <input id="customerMessageSubject" name="subject" type="text" maxlength="160" required autocomplete="off">
            <label for="customerMessageBody">{{ __('Message') }}</label>
            <textarea id="customerMessageBody" name="message" rows="7" maxlength="5000" required></textarea>
          </div>
          <div class="modal-footer">
            <button type="button" class="directory-btn directory-btn--quiet" data-dismiss="modal">{{ __('Cancel') }}</button>
            <button type="submit" class="directory-btn directory-btn--primary"><i class="fas fa-paper-plane" aria-hidden="true"></i>{{ __('Queue message') }}</button>
          </div>
        </form>
      </div>
    </div>
  </div>
@endsection

@section('script')
  <script>
    document.addEventListener('click', function (event) {
      var trigger = event.target.closest('[data-customer-message]');
      if (!trigger) return;
      document.getElementById('customerMessageForm').action = trigger.dataset.messageUrl;
      document.getElementById('customerMessageRecipient').textContent = trigger.dataset.customerName;
      document.getElementById('customerMessageSubject').value = '';
      document.getElementById('customerMessageBody').value = '';
    });

    document.addEventListener('submit', function (event) {
      var message = event.target.dataset.confirm;
      if (message && !window.confirm(message)) event.preventDefault();
    });
  </script>
@endsection
