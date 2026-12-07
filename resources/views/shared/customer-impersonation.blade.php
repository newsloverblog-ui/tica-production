@php
  $impersonatedCustomer = session('secret_login') ? Auth::guard('customer')->user() : null;
  $impersonatorId = (int) session('impersonator_admin_id');
  $impersonationTargetId = session('impersonation_customer_id');
@endphp
@if (session('secret_login') && $impersonatedCustomer && $impersonatorId > 0 && $impersonatorId === (int) Auth::guard('admin')->id()
    && ($impersonationTargetId === null || (int) $impersonatedCustomer->id === (int) $impersonationTargetId))
  <div class="tica-customer-impersonation">
    <span>{{ __('Viewing the customer account for :name', ['name' => trim($impersonatedCustomer->fname . ' ' . $impersonatedCustomer->lname) ?: $impersonatedCustomer->username]) }}</span>
    <form method="POST" action="{{ route('customer.impersonation.return', absolute: false) }}">
      @csrf
      <button type="submit">{{ __('Return to admin') }}</button>
    </form>
  </div>
@endif
