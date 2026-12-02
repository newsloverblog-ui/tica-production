@extends('backend.layout')

@section('style')
  <style>
    .tica-builder-hero { display: flex; align-items: flex-end; justify-content: space-between; gap: 24px; margin: 8px 0 22px; padding: 24px 26px; border: 1px solid #dfe7f0; border-radius: 20px; background: linear-gradient(125deg, #fff 0%, #f6f8fc 72%, #fff7ed 100%); box-shadow: 0 10px 30px rgba(11, 36, 71, .05); }
    .tica-builder-hero h1 { margin: 0 0 7px; color: #0b2447; font-size: clamp(27px, 3vw, 38px); font-weight: 800; letter-spacing: -.035em; }
    .tica-builder-hero p { max-width: 720px; margin: 0; color: #667085; font-size: 14.5px; line-height: 1.6; }
    .tica-builder-type { display: inline-flex; flex: none; align-items: center; gap: 9px; min-height: 42px; padding: 0 14px; border: 1px solid #d5e0f7; border-radius: 10px; background: #fff; color: var(--tica-primary); font-weight: 700; text-decoration: none !important; }
    .tica-builder-type:hover { border-color: #9bb8e5; color: #174da8; }
    .tica-admin-builder-row > .col-md-12 > .card { overflow: visible; border: 1px solid #dfe7f0; border-radius: 20px; box-shadow: 0 12px 36px rgba(11, 36, 71, .06); }
    .tica-admin-builder-row > .col-md-12 > .card > .card-header { display: none; }
    .tica-admin-builder-row .card-body { padding: 28px; }
    .tica-admin-builder-row .col-lg-8.offset-lg-2 { max-width: 1060px; flex: 0 0 100%; margin: 0 auto; }
    .tica-builder-section-title { display: flex; align-items: center; gap: 11px; margin: 30px 0 18px; padding-top: 27px; border-top: 1px solid #e5eaf1; color: #0b2447; font-size: 18px; font-weight: 800; }
    .tica-builder-section-title.first { margin-top: 0; padding-top: 0; border-top: 0; }
    .tica-builder-section-title span { display: grid; width: 32px; height: 32px; place-items: center; border-radius: 9px; background: #eef3fd; color: var(--tica-primary); font-size: 13px; }
    .tica-admin-controls { padding: 18px 18px 2px; border: 1px solid #f2d3b6; border-radius: 15px; background: linear-gradient(135deg, #fffaf5, #fff); }
    .tica-admin-controls .tica-builder-section-title { margin-top: 0; padding-top: 0; border: 0; }
    .tica-admin-controls .tica-builder-section-title span { background: #fff1e6; color: #c45a0b; }
    .tica-admin-controls .text-warning { margin: 6px 0 0; color: #8a5a32 !important; font-size: 12px; }
    .tica-admin-builder-row label { color: #24324a; font-size: 13px; font-weight: 700; }
    .tica-admin-builder-row .form-control,
    .tica-admin-builder-row .select2-container .select2-selection { min-height: 46px; border: 1px solid #d9e1eb !important; border-radius: 11px !important; background: #fff !important; box-shadow: none !important; }
    .tica-admin-builder-row textarea.form-control { min-height: 112px; }
    .tica-admin-builder-row .form-control:focus { border-color: var(--tica-primary) !important; box-shadow: 0 0 0 3px var(--tica-primary-focus) !important; }
    .tica-admin-builder-row .selectgroup-button { min-height: 44px; padding: 11px 16px; border-color: #d9e1eb; border-radius: 10px !important; font-weight: 700; }
    .tica-admin-builder-row .selectgroup-input:checked + .selectgroup-button { border-color: var(--tica-primary) !important; background: var(--tica-primary) !important; color: #fff !important; }
    .tica-admin-builder-row .dropzone { min-height: 165px !important; border: 1.5px dashed #aebdd0 !important; border-radius: 15px !important; background: #f8fafd !important; }
    .tica-admin-builder-row .thumb-preview { overflow: hidden; width: 190px; height: 125px; border-radius: 14px; background: #f3f6fb; }
    .tica-admin-builder-row .thumb-preview img { width: 100%; height: 100%; object-fit: cover; }
    .tica-admin-builder-row .version { overflow: hidden; margin-bottom: 14px; border: 1px solid #dfe7f0 !important; border-radius: 14px !important; }
    .tica-admin-builder-row .version-header { background: #f7f9fc !important; }
    .tica-admin-builder-row .version-header .btn { color: #0b2447 !important; font-weight: 800; }
    .tica-admin-builder-row .version-body { padding: 22px !important; }
    .tica-admin-builder-row > .col-md-12 > .card > .card-footer { position: sticky; z-index: 10; bottom: 12px; margin: 0 28px 20px; padding: 13px !important; border: 1px solid #dfe7f0 !important; border-radius: 14px !important; background: rgba(255, 255, 255, .95) !important; box-shadow: 0 12px 32px rgba(11, 36, 71, .12); backdrop-filter: blur(12px); }
    .tica-admin-builder-row #EventSubmit { min-width: 210px; min-height: 46px; border: 0; border-radius: 10px; background: var(--tica-primary) !important; color: #fff !important; font-weight: 800; }
    @media (max-width: 767px) { .tica-builder-hero { align-items: flex-start; flex-direction: column; padding: 20px; } .tica-admin-builder-row .card-body { padding: 18px; } .tica-admin-builder-row > .col-md-12 > .card > .card-footer { margin: 0 12px 12px; } .tica-admin-builder-row #EventSubmit { width: 100%; } .tica-admin-builder-row #multiple_dates { overflow-x: auto; } .tica-admin-builder-row #multiple_dates table { min-width: 760px; } }
    @media (prefers-reduced-motion: reduce) { .tica-builder-type { transition: none; } }
  </style>
@endsection

@section('content')
  <div class="page-header">
    <h4 class="page-title">{{ __('Create Event') }}</h4>
    <ul class="breadcrumbs">
      <li class="nav-home">
        <a href="{{ route('admin.dashboard') }}">
          <i class="flaticon-home"></i>
        </a>
      </li>
      <li class="separator">
        <i class="flaticon-right-arrow"></i>
      </li>
      <li class="nav-item">
        <a href="#">{{ __('Events Management') }}</a>
      </li>
      <li class="separator">
        <i class="flaticon-right-arrow"></i>
      </li>
      <li class="nav-item">
        <a
          href="{{ route('admin.choose-event-type', ['language' => $defaultLang->code]) }}">{{ __('Choose Event Type') }}</a>
      </li>
      <li class="separator">
        <i class="flaticon-right-arrow"></i>
      </li>
      <li class="nav-item">
        <a href="#">{{ __('Create Event') }}</a>
      </li>
    </ul>
  </div>

  <section class="tica-builder-hero" aria-labelledby="event-builder-title">
    <div>
      <h1 id="event-builder-title">{{ request()->input('type') === 'online' ? __('Create an online event') : __('Create an in-person event') }}</h1>
      <p>{{ __('Keep every admin control while following the same event format, details, access and publishing flow used by organizers.') }}</p>
    </div>
    <a class="tica-builder-type" href="{{ route('admin.choose-event-type', ['language' => $defaultLang->code]) }}"><i class="fal fa-exchange-alt" aria-hidden="true"></i>{{ __('Change event type') }}</a>
  </section>

  <div class="row tica-admin-builder-row">
    <div class="col-md-12">
      <div class="card">
        <div class="card-header">
          <div class="card-title d-inline-block">{{ __('Create Event') }}</div>
          <a class="btn btn-info btn-sm float-right d-inline-block"
            href="{{ route('admin.event_management.event', ['language' => $defaultLang->code]) }}">
            <span class="btn-label">
              <i class="fas fa-backward"></i>
            </span>
            {{ __('Back') }}
          </a>
        </div>

        <div class="card-body">
          <div class="row">
            <div class="col-lg-8 offset-lg-2">
              <div class="alert alert-danger pb-1 dis-none" id="eventErrors">
                <button type="button" class="close" data-dismiss="alert">×</button>
                <ul></ul>
              </div>
              <h2 class="tica-builder-section-title first"><span>1</span>{{ __('Event media') }}</h2>
              <div class="col-lg-12">
                <label for="" class="mb-2"><strong>{{ __('Gallery images') }}</strong></label>
                <form action="{{ route('admin.event.imagesstore') }}" id="my-dropzone" enctype="multipart/formdata"
                  class="dropzone create">
                  @csrf
                  <div class="fallback">
                    <input name="file" type="file" multiple />
                  </div>
                </form>
                <div class=" mb-0" id="errpreimg">

                </div>
                <p class="text-warning">{{ __('Upload one or more JPG or PNG images.') }}</p>
              </div>
              <form id="eventForm" action="{{ route('admin.event_management.store_event') }}" method="POST"
                enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="event_type" value="{{ request()->input('type') }}">
                <div class="form-group">
                  <label for="">{{ __('Thumbnail Image') . '*' }}</label>
                  <br>
                  <div class="thumb-preview">
                    <img src="{{ asset('assets/admin/img/noimage.jpg') }}" alt="..." class="uploaded-img">
                  </div>

                  <div class="mt-3">
                    <div role="button" class="btn btn-primary btn-sm upload-btn">
                      {{ __('Choose Image') }}
                      <input type="file" class="img-input" name="thumbnail">
                    </div>
                  </div>
                  <p class="text-warning">{{ __('Use a clear event cover image.') }}</p>
                </div>

                <section class="tica-admin-controls" aria-labelledby="admin-event-controls">
                  <h2 class="tica-builder-section-title" id="admin-event-controls"><span>2</span>{{ __('Admin controls') }}</h2>
                  <div class="row">
                    <div class="col-lg-4">
                      <div class="form-group">
                        <label>{{ __('Publishing status') . '*' }}</label>
                        <select name="status" class="form-control">
                          <option value="0">{{ __('Draft / inactive') }}</option>
                          <option value="1">{{ __('Active') }}</option>
                        </select>
                      </div>
                    </div>
                    <div class="col-lg-4">
                      <div class="form-group">
                        <label>{{ __('Featured placement') . '*' }}</label>
                        <select name="is_featured" class="form-control">
                          <option value="no">{{ __('Not featured') }}</option>
                          <option value="yes">{{ __('Featured') }}</option>
                        </select>
                      </div>
                    </div>
                    <div class="col-lg-4">
                      <div class="form-group">
                        <label>{{ __('Event owner') }}</label>
                        <select name="organizer_id" class="form-control js-example-basic-single">
                          <option value="">{{ __('TICA managed') }}</option>
                          @foreach ($organizers as $organizer)
                            <option value="{{ $organizer->id }}">{{ $organizer->username }} · {{ $organizer->email }}</option>
                          @endforeach
                        </select>
                        <p class="text-warning">{{ __('Leave as TICA managed or assign an organizer to manage the event.') }}</p>
                      </div>
                    </div>
                  </div>
                </section>

                <h2 class="tica-builder-section-title"><span>3</span>{{ __('Schedule and publishing') }}</h2>

                <div class="row">
                  <div class="col-lg-12">
                    <div class="form-group mt-1">
                      <label for="">{{ __('Date Type') . '*' }}</label>
                      <div class="selectgroup w-100">
                        <label class="selectgroup-item">
                          <input type="radio" name="date_type" value="single" class="selectgroup-input eventDateType"
                            checked>
                          <span class="selectgroup-button">{{ __('Single') }}</span>
                        </label>

                        <label class="selectgroup-item">
                          <input type="radio" name="date_type" value="multiple" class="selectgroup-input eventDateType">
                          <span class="selectgroup-button">{{ __('Multiple') }}</span>
                        </label>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="row countDownStatus">
                  <div class="col-lg-12">
                    <div class="form-group mt-1">
                      <label for="">{{ __('Countdown Status') . '*' }}</label>
                      <div class="selectgroup w-100">
                        <label class="selectgroup-item">
                          <input type="radio" name="countdown_status" value="1" class="selectgroup-input" checked>
                          <span class="selectgroup-button">{{ __('Active') }}</span>
                        </label>

                        <label class="selectgroup-item">
                          <input type="radio" name="countdown_status" value="0" class="selectgroup-input">
                          <span class="selectgroup-button">{{ __('Inactive') }}</span>
                        </label>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="row" id="single_dates">
                  <div class="col-lg-3">
                    <div class="form-group">
                      <label>{{ __('Start Date') . '*' }}</label>
                      <input type="date" name="start_date" placeholder="Enter Start Date" class="form-control">
                    </div>
                  </div>

                  <div class="col-lg-3">
                    <div class="form-group">
                      <label for="">{{ __('Start Time') . '*' }}</label>
                      <input type="time" name="start_time" class="form-control">
                    </div>
                  </div>
                  <div class="col-lg-3">
                    <div class="form-group">
                      <label>{{ __('End Date') . '*' }}</label>
                      <input type="date" name="end_date" placeholder="Enter End Date" class="form-control">
                    </div>
                  </div>

                  <div class="col-lg-3">
                    <div class="form-group">
                      <label for="">{{ __('End Time') . '*' }}</label>
                      <input type="time" name="end_time" class="form-control">
                    </div>
                  </div>
                </div>

                <div class="row">
                  <div class="col-lg-12 d-none" id="multiple_dates">
                    <div class="form-group">
                      <table class="table table-bordered ">
                        <thead>
                          <tr>
                            <th>{{ __('Start Date') }}</th>
                            <th>{{ __('Start Time') }}</th>
                            <th>{{ __('End Date') }}</th>
                            <th>{{ __('End Time') }}</th>
                            <th><a href="javascrit:void(0)" class="btn btn-success addDateRow"><i
                                  class="fas fa-plus-circle"></i></a></th>
                          </tr>
                        <tbody>
                          <tr>
                            <td>
                              <div class="form-group">
                                <label for="">{{ __('Start Date') . '*' }}</label>
                                <input type="date" name="m_start_date[]" class="form-control">
                              </div>
                            </td>
                            <td>
                              <div class="form-group">
                                <label for="">{{ __('Start Time') . '*' }}</label>
                                <input type="time" name="m_start_time[]" class="form-control">
                              </div>
                            </td>
                            <td>
                              <div class="form-group">
                                <label for="">{{ __('End Date') . '*' }} </label>
                                <input type="date" name="m_end_date[]" class="form-control">
                              </div>
                            </td>
                            <td>
                              <div class="form-group">
                                <label for="">{{ __('End Time') . '*' }} </label>
                                <input type="time" name="m_end_time[]" class="form-control">
                              </div>
                            </td>
                            <td>
                              <a href="javascript:void(0)" class="btn btn-danger deleteDateRow">
                                <i class="fas fa-minus"></i></a>
                            </td>
                          </tr>
                        </tbody>
                        </thead>
                      </table>
                    </div>
                  </div>
                </div>

                @if (request()->input('type') == 'online')
                  {{-- /*****--Ticekt limtit & ticket for each customer start--****** --}}

                  <h2 class="tica-builder-section-title"><span>4</span>{{ __('Tickets and online access') }}</h2>
                  <div class="row">
                    <div class="col-lg-12">
                      <div class="form-group">
                        <label>{{ __('Private online join link') . '*' }}</label>
                        <input type="url" name="online_join_url" value="{{ old('online_join_url') }}"
                          placeholder="https://zoom.us/j/..." class="form-control" autocomplete="off">
                        <small class="form-text text-muted">{{ __('Kept private and emailed to paid attendees shortly before the event.') }}</small>
                      </div>
                    </div>
                    <div class="col-lg-6">
                      <div class="form-group mt-1">
                        <label for="">{{ __('Total Number of Available Tickets') . '*' }}</label>
                        <div class="selectgroup w-100">
                          <label class="selectgroup-item">
                            <input type="radio" name="ticket_available_type" value="unlimited"
                              class="selectgroup-input" checked>
                            <span class="selectgroup-button">{{ __('Unlimited') }}</span>
                          </label>

                          <label class="selectgroup-item">
                            <input type="radio" name="ticket_available_type" value="limited"
                              class="selectgroup-input">
                            <span class="selectgroup-button">{{ __('Limited') }}</span>
                          </label>
                        </div>
                      </div>
                    </div>
                    <div class="col-lg-6 d-none" id="ticket_available">
                      <div class="form-group">
                        <label>{{ __('Enter total number of available tickets') . '*' }}</label>
                        <input type="number" name="ticket_available"
                          placeholder="Enter total number of available tickets" class="form-control">
                      </div>
                    </div>
                    @if ($websiteInfo->event_guest_checkout_status != 1)
                      <div class="col-lg-6">
                        <div class="form-group mt-1">
                          <label for="">{{ __('Maximum number of tickets for each customer') . '*' }}</label>
                          <div class="selectgroup w-100">
                            <label class="selectgroup-item">
                              <input type="radio" name="max_ticket_buy_type" value="unlimited"
                                class="selectgroup-input" checked>
                              <span class="selectgroup-button">{{ __('Unlimited') }}</span>
                            </label>

                            <label class="selectgroup-item">
                              <input type="radio" name="max_ticket_buy_type" value="limited"
                                class="selectgroup-input">
                              <span class="selectgroup-button">{{ __('Limited') }}</span>
                            </label>
                          </div>
                        </div>
                      </div>
                    @else
                      <input type="hidden" name="max_ticket_buy_type" value="unlimited">
                    @endif

                    <div class="col-lg-6 d-none" id="max_buy_ticket">
                      <div class="form-group">
                        <label>{{ __('Enter Maximum number of tickets for each customer') . '*' }}</label>
                        <input type="number" name="max_buy_ticket"
                          placeholder="Enter Maximum number of tickets for each customer" class="form-control">
                      </div>
                    </div>

                    <div class="col-lg-6">
                      <div class="">
                        <div class="form-group">
                          <label for="">{{ __('Price') }} ({{ $getCurrencyInfo->base_currency_text }}) *
                          </label>
                          <input type="number" name="price" id="ticket-pricing" class="form-control"
                            placeholder="Enter Ticket Price">
                        </div>
                      </div>
                      <div class="form-group">
                        <input type="checkbox" name="pricing_type" value="free" class="" id="free_ticket">
                        <label for="free_ticket">{{ __('Tickets are Free') }}</label>
                      </div>
                    </div>
                  </div>
                  <div class="row" id="early_bird_discount_free">
                    <div class="col-lg-12">
                      <div class="form-group mt-1">
                        <label for="">{{ __('Early Bird Discount') . '*' }}</label>
                        <div class="selectgroup w-100">
                          <label class="selectgroup-item">
                            <input type="radio" name="early_bird_discount_type" value="disable"
                              class="selectgroup-input" checked>
                            <span class="selectgroup-button">{{ __('Disable') }}</span>
                          </label>

                          <label class="selectgroup-item">
                            <input type="radio" name="early_bird_discount_type" value="enable"
                              class="selectgroup-input">
                            <span class="selectgroup-button">{{ __('Enable') }}</span>
                          </label>
                        </div>
                      </div>
                    </div>
                    <div class="col-lg-12 d-none" id="early_bird_dicount">
                      <div class="row">
                        <div class="col-lg-3">
                          <div class="form-group">
                            <label for="">{{ __('Discount') }} * </label>
                            <select name="discount_type" class="form-control">
                              <option disabled>{{ __('Select Discount Type') }}</option>
                              <option value="fixed">{{ __('Fixed') }}</option>
                              <option value="percentage">{{ __('Percentage') }}</option>
                            </select>
                          </div>
                        </div>
                        <div class="col-lg-3">
                          <div class="form-group">
                            <label for="">{{ __('Amount') }} * </label>
                            <input type="number" name="early_bird_discount_amount" class="form-control">
                          </div>
                        </div>
                        <div class="col-lg-3">
                          <div class="form-group">
                            <label for="">{{ __('Discount End Date') }} *</label>
                            <input type="date" name="early_bird_discount_date" class="form-control">
                          </div>
                        </div>
                        <div class="col-lg-3">
                          <div class="form-group">
                            <label for="">{{ __('Discount End Time') }} *</label>
                            <input type="time" name="early_bird_discount_time" class="form-control">
                          </div>
                        </div>

                      </div>
                    </div>
                  </div>
                @endif

                <h2 class="tica-builder-section-title"><span>{{ request()->input('type') === 'online' ? '5' : '4' }}</span>{{ __('Event details and languages') }}</h2>
                <div id="accordion">
                  @foreach ($languages as $language)
                    <div class="version">
                      <div class="version-header" id="heading{{ $language->id }}">
                        <h5 class="mb-0">
                          <button type="button" class="btn btn-link" data-toggle="collapse"
                            data-target="#collapse{{ $language->id }}"
                            aria-expanded="{{ $language->is_default == 1 ? 'true' : 'false' }}"
                            aria-controls="collapse{{ $language->id }}">
                            {{ $language->name . __(' Language') }} {{ $language->is_default == 1 ? '(Default)' : '' }}
                          </button>
                        </h5>
                      </div>

                      <div id="collapse{{ $language->id }}"
                        class="collapse {{ $language->is_default == 1 ? 'show' : '' }}"
                        aria-labelledby="heading{{ $language->id }}" data-parent="#accordion">
                        <div class="version-body">
                          <div class="row">
                            <div class="col-lg-6">
                              <div class="form-group {{ $language->direction == 1 ? 'rtl text-right' : '' }}">
                                <label>{{ __('Event Title') . '*' }}</label>
                                <input type="text" class="form-control" name="{{ $language->code }}_title"
                                  placeholder="Enter Event Name">
                              </div>
                            </div>

                            <div class="col-lg-6">
                              <div class="form-group {{ $language->direction == 1 ? 'rtl text-right' : '' }}">
                                @php
                                  $categories = DB::table('event_categories')
                                      ->where('language_id', $language->id)
                                      ->where('status', 1)
                                      ->orderBy('serial_number', 'asc')
                                      ->get();
                                @endphp

                                <label for="">{{ __('Category') . '*' }}</label>
                                <select name="{{ $language->code }}_category_id" class="form-control">
                                  <option selected disabled>{{ __('Select Category') }}</option>

                                  @foreach ($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                  @endforeach
                                </select>
                              </div>
                            </div>
                          </div>

                          @if (request()->input('type') == 'venue')
                            <div class="row">
                              <div class="col-lg-8">
                                <div class="form-group">
                                  <label for="">{{ __('Address') . '*' }}</label>
                                  <input type="text" name="{{ $language->code }}_address"
                                    class="form-control {{ $language->direction == 1 ? 'rtl text-right' : '' }}"
                                    placeholder="Enter Address">
                                </div>
                              </div>
                              <div class="col-lg-4">
                                <div class="form-group">
                                  <label for="">{{ __('Country') . '*' }}</label>
                                  <input type="text" name="{{ $language->code }}_country"
                                    placeholder="Enter Country"
                                    class="form-control {{ $language->direction == 1 ? 'rtl text-right' : '' }}">
                                </div>
                              </div>
                              <div class="col-lg-4">
                                <div class="form-group">
                                  <label for="">{{ __('State') }}</label>
                                  <input type="text" name="{{ $language->code }}_state"
                                    class="form-control {{ $language->direction == 1 ? 'rtl text-right' : '' }}"
                                    placeholder="Enter State">
                                </div>
                              </div>
                              <div class="col-lg-4">
                                <div class="form-group">
                                  <label for="">{{ __('City') . '*' }}</label>
                                  <input type="text" name="{{ $language->code }}_city"
                                    class="form-control {{ $language->direction == 1 ? 'rtl text-right' : '' }}"
                                    placeholder="Enter City">
                                </div>
                              </div>
                              <div class="col-lg-4">
                                <div class="form-group">
                                  <label for="">{{ __('Zip/Post Code ') }}</label>
                                  <input type="text" placeholder="Enter Zip/Post Code"
                                    name="{{ $language->code }}_zip_code"
                                    class="form-control {{ $language->direction == 1 ? 'rtl text-right' : '' }}">
                                </div>
                              </div>
                            </div>
                          @endif

                          <div class="row">
                            <div class="col">
                              <div class="form-group {{ $language->direction == 1 ? 'rtl text-right' : '' }}">
                                <label>{{ __('Description') . '*' }}</label>
                                <textarea id="descriptionTmce{{ $language->id }}" class="form-control summernote"
                                  name="{{ $language->code }}_description" data-height="300"></textarea>
                              </div>
                            </div>
                          </div>

                          <div class="row">
                            <div class="col-lg-12">
                              <div class="form-group {{ $language->direction == 1 ? 'rtl text-right' : '' }}">
                                <label>{{ __('Refund Policy') }}</label>
                                <textarea class="form-control" name="{{ $language->code }}_refund_policy" rows="5"
                                  placeholder="Enter Refund Policy"></textarea>
                              </div>
                            </div>
                          </div>

                          <div class="row">
                            <div class="col-lg-12">
                              <div class="form-group {{ $language->direction == 1 ? 'rtl text-right' : '' }}">
                                <label>{{ __('Event Meta Keywords') }}</label>
                                <input class="form-control" name="{{ $language->code }}_meta_keywords"
                                  placeholder="Enter Meta Keywords" data-role="tagsinput">
                              </div>
                            </div>
                          </div>

                          <div class="row">
                            <div class="col-lg-12">
                              <div class="form-group {{ $language->direction == 1 ? 'rtl text-right' : '' }}">
                                <label>{{ __('Event Meta Description') }}</label>
                                <textarea class="form-control" name="{{ $language->code }}_meta_description" rows="5"
                                  placeholder="Enter Meta Description"></textarea>
                              </div>
                            </div>
                          </div>

                          <div class="row">
                            <div class="col">
                              @php $currLang = $language; @endphp

                              @foreach ($languages as $language)
                                @continue($language->id == $currLang->id)

                                <div class="form-check py-0">
                                  <label class="form-check-label">
                                    <input class="form-check-input" type="checkbox"
                                      onchange="cloneInput('collapse{{ $currLang->id }}', 'collapse{{ $language->id }}', event)">
                                    <span class="form-check-sign">{{ __('Clone for') }} <strong
                                        class="text-capitalize text-secondary">{{ $language->name }}</strong>
                                      {{ __('language') }}</span>
                                  </label>
                                </div>
                              @endforeach
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>
                  @endforeach
                </div>

                <div id="sliders"></div>
              </form>
            </div>
          </div>
        </div>

        <div class="card-footer">
          <div class="row">
            <div class="col-12 text-center">
              <button type="submit" id="EventSubmit" class="btn btn-success">
                {{ __('Save event') }}
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
@endsection

@section('script')
  @php
    $languages = App\Models\Language::get();
  @endphp
  <script>
    let languages = "{{ $languages }}";
  </script>
  <script type="text/javascript" src="{{ asset('assets/admin/js/admin-partial.js') }}"></script>
  <script src="{{ asset('assets/admin/js/admin_dropzone.js') }}"></script>
  <script>
    $(document).ready(function() {
      $('.js-example-basic-single').select2();
    });
  </script>
@endsection

@section('variables')
  <script>
    "use strict";
    var storeUrl = "{{ route('admin.event.imagesstore') }}";
    var removeUrl = "{{ route('admin.event.imagermv') }}";
    var loadImgs = 0;
  </script>
@endsection
