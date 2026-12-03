@extends('backend.layout')

@section('style')
  <link rel="stylesheet"
    href="{{ asset('assets/tica-ui/css/admin-promotions.css') }}?v={{ tica_asset_version('assets/tica-ui/css/admin-promotions.css') }}">
@endsection

@section('content')
  <div @class(['tica-promotion-center promotion-offers', 'promotion-offers--catalog' => $section !== 'editor'])>
    @if ($errors->any())
      <div class="promotion-alert" role="alert">
        <i class="fas fa-exclamation-circle" aria-hidden="true"></i>
        <div>
          <strong>{{ __('Review the promotion details.') }}</strong>
          <ul>
            @foreach ($errors->all() as $error)
              <li>{{ $error }}</li>
            @endforeach
          </ul>
        </div>
      </div>
    @endif
    @if (session('success'))
      <div class="pm-flash" role="status">{{ session('success') }}</div>
    @endif

    @if ($section === 'editor')
      @include('backend.tica.promotions.editor')
    @else
      @include('backend.tica.promotions.catalog')
      @include('backend.tica.promotions.approvals')
    @endif
  </div>
@endsection

@section('script')
  <script>
    (function () {
      'use strict';
      var editor = document.querySelector('[data-package-editor]');
      if (!editor) return;

      var fields = editor.elements;
      var options = editor.querySelector('[data-placement-options]');
      var custom = editor.querySelector('#po-custom-placement');
      var message = editor.querySelector('[data-placement-message]');
      var priceFormat = new Intl.NumberFormat(document.documentElement.lang || 'en', {
        style: 'currency', currency: editor.dataset.currency, currencyDisplay: 'code'
      });
      function preview(name) {
        return editor.querySelector('[data-preview="' + name + '"]');
      }
      function updatePreview() {
        var days = Number(fields.duration_days.value);
        var description = fields.description.value.trim();
        preview('name').textContent = fields.name.value.trim() || @json(__('Package name'));
        preview('price').textContent = priceFormat.format(Number(fields.price.value));
        preview('description').textContent = description;
        preview('description').hidden = !description;
        preview('duration').textContent = days + ' ' + (days === 1 ? @json(__('day')) : @json(__('days')));
        var items = Array.from(options.querySelectorAll('input:checked'), function (input) {
          var item = document.createElement('li');
          item.textContent = input.nextElementSibling.textContent;
          return item;
        });
        preview('placements').replaceChildren.apply(preview('placements'), items);
      }
      function addPlacement() {
        var name = custom.value.trim().replace(/\s+/g, ' ');
        if (!name) {
          message.textContent = @json(__('Enter a placement name.'));
          custom.focus();
          return;
        }
        var existing = Array.from(options.querySelectorAll('input')).find(function (input) {
          return input.nextElementSibling.textContent.trim().toLowerCase() === name.toLowerCase();
        });
        if (!existing) {
          var label = document.createElement('label');
          label.className = 'po-option';
          existing = document.createElement('input');
          existing.type = 'checkbox';
          existing.name = 'placements[]';
          existing.value = 'custom:' + name;
          var text = document.createElement('span');
          text.textContent = name;
          label.append(existing, text);
          options.append(label);
        }
        existing.checked = true;
        custom.value = '';
        message.textContent = @json(__('Placement selected.'));
        custom.focus();
        updatePreview();
      }
      editor.querySelector('[data-add-placement]').addEventListener('click', addPlacement);
      custom.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
          event.preventDefault();
          addPlacement();
        }
      });
      editor.addEventListener('input', updatePreview);
      updatePreview();
    }());
  </script>
@endsection
