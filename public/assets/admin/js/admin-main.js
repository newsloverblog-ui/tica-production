"use strict";

// bootstrap notify start
function bootnotify(message, title, type) {
  var content = {};

  content.message = message;
  content.title = title;
  content.icon = 'fa fa-bell';

  $.notify(content, {
    type: type,
    placement: {
      from: 'top',
      align: 'right'
    },
    showProgressbar: true,
    time: 1000,
    allow_dismiss: true,
    delay: 4000
  });
}
// bootstrap notify end

/*****************************************************
==========Demo code end==========
******************************************************/

if (account_status == 1 || secret_login == 1) {
  $.ajaxSetup({
    headers: {
      'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    }
  });
} else {
  $.ajaxSetup({
    beforeSend: function (jqXHR, settings) {
      if (settings.type == 'POST' && status == 0) {
        if ($(".request-loader").length > 0) {
          $(".request-loader").removeClass('show');
        }
        if ($(".modal").length > 0) {
          $(".modal").modal('hide');
        }
        if ($("button[disabled='disabled']").length > 0) {
          $("button[disabled='disabled']").removeAttr('disabled');
        }

        let content = {};

        content.message = 'Your account needs Admin approval!';
        content.title = 'Warning!';
        content.icon = 'fa fa-bell';

        $.notify(content, {
          type: 'warning',
          placement: {
            from: 'top',
            align: 'right'
          },
          showProgressbar: true,
          time: 1000,
          delay: 4000
        });

        jqXHR.abort(event);
      }
    },
    complete: function () {
      // hide progress spinner
      console.log('after ajax sent');
    }
  });
}

$(function ($) {

  // Admin navigation search: show direct destinations without rearranging the sidebar.
  (function () {
    var $input = $('#tica-admin-section-search');
    var $results = $('#tica-admin-search-results');
    if (!$input.length || !$results.length) return;

    var destinations = [];
    var seen = {};
    $('.sidebar .nav-primary a[href], .sidebar .tica-admin-search-only a[href]').each(function () {
      var $link = $(this);
      var href = String($link.attr('href') || '').trim();
      if (!href || href.charAt(0) === '#') return;

      var label = $.trim($link.find('.sub-item, p').first().text());
      if (!label) return;

      var parent = $.trim($link.closest('.nav-item').children('a').find('p').first().text())
        || $.trim(String($link.closest('[data-search-parent]').attr('data-search-parent') || ''));
      var key = href + '|' + label;
      if (seen[key]) return;
      seen[key] = true;
      destinations.push({ href: href, label: label, parent: parent !== label ? parent : '' });
    });

    var activeIndex = -1;
    function closeResults() {
      activeIndex = -1;
      $results.prop('hidden', true).empty();
      $input.attr('aria-expanded', 'false').removeAttr('aria-activedescendant');
    }

    function setActive(index) {
      var $items = $results.find('[role="option"]');
      if (!$items.length) return;
      activeIndex = Math.max(0, Math.min(index, $items.length - 1));
      $items.removeClass('is-active').attr('aria-selected', 'false');
      var $active = $items.eq(activeIndex).addClass('is-active').attr('aria-selected', 'true');
      $input.attr('aria-activedescendant', $active.attr('id'));
    }

    function renderResults() {
      var term = $.trim(String($input.val() || '')).toLowerCase();
      $results.empty();
      activeIndex = -1;
      if (!term) {
        closeResults();
        return;
      }

      var matches = destinations.filter(function (item) {
        return (item.label + ' ' + item.parent).toLowerCase().indexOf(term) !== -1;
      }).slice(0, 8);

      if (!matches.length) {
        $('<p>', { class: 'tica-admin-sidebar-search-empty', text: 'No matching sections' }).appendTo($results);
      } else {
        matches.forEach(function (item, index) {
          var $result = $('<a>', {
            id: 'tica-admin-search-result-' + index,
            class: 'tica-admin-sidebar-search-result',
            href: item.href,
            role: 'option',
            'aria-selected': 'false'
          });
          $('<span>', { text: item.label }).appendTo($result);
          if (item.parent) $('<small>', { text: item.parent }).appendTo($result);
          $result.appendTo($results);
        });
      }

      $results.prop('hidden', false);
      $input.attr('aria-expanded', 'true');
    }

    $input.on('input', renderResults).on('focus', renderResults).on('keydown', function (event) {
      var count = $results.find('[role="option"]').length;
      if (event.key === 'Escape') {
        closeResults();
      } else if (event.key === 'ArrowDown' && count) {
        event.preventDefault();
        setActive(activeIndex + 1);
      } else if (event.key === 'ArrowUp' && count) {
        event.preventDefault();
        setActive(activeIndex <= 0 ? count - 1 : activeIndex - 1);
      } else if (event.key === 'Enter' && count) {
        event.preventDefault();
        $results.find('[role="option"]').eq(activeIndex >= 0 ? activeIndex : 0)[0].click();
      }
    });
    $results.on('mousemove', '[role="option"]', function () {
      setActive($(this).index());
    });
    $(document).on('click', function (event) {
      if (!$(event.target).closest('.tica-admin-sidebar-search').length) closeResults();
    });
  })();

  var $currentAdminLink = $('.sidebar .nav-collapse li.active > a').last();
  if (!$currentAdminLink.length) $currentAdminLink = $('.sidebar .nav-primary > .nav-item.active > a').last();
  $currentAdminLink.attr('aria-current', 'page');


  // disabling default behave of form submits start
  $("#ajaxEditForm").attr('onsubmit', 'return false');
  $("#ajaxForm").attr('onsubmit', 'return false');
  $("#ajaxForm2").attr('onsubmit', 'return false');
  $("#ajaxForm2").attr('onsubmit', 'return false');
  $("#eventForm").attr('onsubmit', 'return false');
  // disabling default behave of form submits end


  // bootstrap datepicker & jQuery timepicker init start
  $('.datepicker').datepicker({
    autoclose: true
  });

  $('.timepicker').timepicker();
  // bootstrap datepicker & jQuery timepicker init end


  // fontawesome icon picker start
  $('.icp-dd').iconpicker();
  // fontawesome icon picker end


  // summernote initialization start
  $(".summernote").each(function (i) {

    tinymce.init({
      selector: '.summernote',
      plugins: 'autolink charmap emoticons image link lists media searchreplace table visualblocks wordcount',
      toolbar: 'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | link image media table mergetags | addcomment showcomments | spellcheckdialog a11ycheck typography | align lineheight | checklist numlist bullist indent outdent | emoticons charmap | removeformat',
      tinycomments_mode: 'embedded',
      tinycomments_author: 'Author name',
      promotion: false,
      mergetags_list: [
        { value: 'First.Name', title: 'First Name' },
        { value: 'Email', title: 'Email' },
      ]
    });

  });




  $(document).on('click', ".note-video-btn", function () {
    let i = $(this).index();

    if ($(".summernote").eq(i).parents(".modal").length > 0) {
      setTimeout(() => {
        $("body").addClass('modal-open');
      }, 500);
    }
  });
  // summernote initialization end


  // Form Submit with AJAX Request Start
  $("#submitBtn").on('click', function (e) {
    $(e.target).attr('disabled', true);
    $(".request-loader").addClass("show");

    if ($(".iconpicker-component").length > 0) {
      $("#inputIcon").val($(".iconpicker-component").find('i').attr('class'));
    }

    let ajaxForm = document.getElementById('ajaxForm');
    let fd = new FormData(ajaxForm);
    let url = $("#ajaxForm").attr('action');
    let method = $("#ajaxForm").attr('method');

    //if summernote has then get summernote content
    $('.form-control').each(function (i) {
      let index = i;

      let $toInput = $('.form-control').eq(index);

      if ($(this).hasClass('summernote')) {
        let tmcId = $toInput.attr('id');
        let content = tinyMCE.get(tmcId).getContent();

        fd.delete($(this).attr('name'));
        fd.append($(this).attr('name'), content);
      }
    });

    $.ajax({
      url: url,
      method: method,
      data: fd,
      contentType: false,
      processData: false,
      success: function (data) {
        $(e.target).attr('disabled', false);
        $('.request-loader').removeClass('show');

        $('.em').each(function () {
          $(this).html('');
        });

        if (data.status == 'success') {
          location.reload();
        }
      },
      error: function (error) {
        $('.em').each(function () {
          $(this).html('');
        });

        for (let x in error.responseJSON.errors) {
          document.getElementById('err_' + x).innerHTML = error.responseJSON.errors[x][0];
        }

        $('.request-loader').removeClass('show');
        $(e.target).attr('disabled', false);
      }
    });
  });
  // Form Submit with AJAX Request End

  // Form Submit with AJAX Request Start
  $("#submitBtn2").on('click', function (e) {
    $(".request-loader").addClass("show");
    if ($(".iconpicker-component").length > 0) {
      $("#inputIcon").val($(".iconpicker-component").find('i').attr('class'));
    }

    let ajaxForm = document.getElementById('ajaxForm2');
    let fd = new FormData(ajaxForm);
    let url = $("#ajaxForm2").attr('action');
    let method = $("#ajaxForm2").attr('method');

    //if summernote has then get summernote content
    $('.form-control').each(function (i) {
      let index = i;

      let $toInput = $('.form-control').eq(index);

      if ($(this).hasClass('summernote')) {
        let tmcId = $toInput.attr('id');
        let content = tinyMCE.get(tmcId).getContent();

        fd.delete($(this).attr('name'));
        fd.append($(this).attr('name'), content);
      }
    });

    $.ajax({
      url: url,
      method: method,
      data: fd,
      contentType: false,
      processData: false,
      success: function (data) {
        $(e.target).attr('disabled', false);
        $('.request-loader').removeClass('show');

        $('.em').each(function () {
          $(this).html('');
        });

        if (data.status == 'success') {
          location.reload();
        }
      },
      error: function (error) {
        $('.em').each(function () {
          $(this).html('');
        });

        for (let x in error.responseJSON.errors) {
          document.getElementById('err_' + x).innerHTML = error.responseJSON.errors[x][0];
        }

        $('.request-loader').removeClass('show');
        $(e.target).attr('disabled', false);
      }
    });
  });
  // Form Submit with AJAX Request End

  // Form Submit with AJAX Request Start
  $("#submitBtn3").on('click', function (e) {
    $(e.target).attr('disabled', true);
    $(".request-loader").addClass("show");

    if ($(".iconpicker-component").length > 0) {
      $("#inputIcon").val($(".iconpicker-component").find('i').attr('class'));
    }

    let ajaxForm = document.getElementById('ajaxForm');
    let fd = new FormData(ajaxForm);
    let url = $("#ajaxForm").attr('action');
    let method = $("#ajaxForm").attr('method');

    //if summernote has then get summernote content
    $('.form-control').each(function (i) {
      if ($(this).hasClass('summernote')) {
        let content = tinyMCE.activeEditor.getContent();

        fd.delete($(this).attr('name'));
        fd.append($(this).attr('name'), content);
      }
    });

    $.ajax({
      url: url,
      method: method,
      data: fd,
      contentType: false,
      processData: false,
      success: function (data) {
        $(e.target).attr('disabled', false);
        $('.request-loader').removeClass('show');

        $('.em').each(function () {
          $(this).html('');
        });

        if (data.status == 'success') {
          location.reload();
        }
      },
      error: function (error) {
        $('.em').each(function () {
          $(this).html('');
        });

        for (let x in error.responseJSON.errors) {
          document.getElementById('err_' + x).innerHTML = error.responseJSON.errors[x][0];
        }

        $('.request-loader').removeClass('show');
        $(e.target).attr('disabled', false);
      }
    });
  });
  // Form Submit with AJAX Request End


  // Form Prepopulate After Clicking Edit Button Start
  $(".editBtn").on('click', function () {
    let datas = $(this).data();
    delete datas['toggle'];

    for (let x in datas) {
      if ($("#in_" + x).hasClass('summernote')) {
        tinyMCE.activeEditor.setContent(datas[x])
      } else if ($("#in_" + x).data('role') == 'tagsinput') {
        if (datas[x].length > 0) {
          let arr = datas[x].split(" ");
          for (let i = 0; i < arr.length; i++) {
            $("#in_" + x).tagsinput('add', arr[i]);
          }
        } else {
          $("#in_" + x).tagsinput('removeAll');
        }
      } else if ($("#in_" + x).hasClass('select2')) {
        $("#in_" + x).val(datas[x]);
        $("#in_" + x).trigger('change');
      } else if ($("input[name='" + x + "']").attr('type') == 'radio') {
        $("input[name='" + x + "']").each(function (i) {
          if ($(this).val() == datas[x]) {
            $(this).prop('checked', true);
          }
        });
      } else {
        $("#in_" + x).val(datas[x]);

        if ($('.in_image').length > 0) {
          $('.in_image').attr('src', datas['image']);
        }

        if ($('#in_icon').length > 0) {
          $('#in_icon').attr('class', datas['icon']);
        }
      }
    }


    if ('edit' in datas && datas.edit === 'editAdvertisement') {
      if (datas.ad_type === 'banner') {
        if (!$('#edit-slot-input').hasClass('d-none')) {
          $('#edit-slot-input').addClass('d-none');
        }

        $('#edit-image-input').removeClass('d-none');
        $('#edit-url-input').removeClass('d-none');
      } else {
        if (!$('#edit-image-input').hasClass('d-none') && !$('#edit-url-input').hasClass('d-none')) {
          $('#edit-image-input').addClass('d-none');
          $('#edit-url-input').addClass('d-none');
        }

        $('#edit-slot-input').removeClass('d-none');
      }
    }


    // focus & blur colorpicker inputs
    setTimeout(() => {
      $(".jscolor").each(function () {
        $(this).focus();
        $(this).blur();
      });
    }, 300);
  });
  // Form Prepopulate After Clicking Edit Button End

  $('#organizerSettingBtn').on('click', function () {
    $('#organizerSettingForm').submit();
  });

  // Form Update with AJAX Request Start
  $("#updateBtn").on('click', function (e) {
    $(".request-loader").addClass("show");

    if ($(".edit-iconpicker-component").length > 0) {
      $("#editInputIcon").val($(".edit-iconpicker-component").find('i').attr('class'));
    }

    let ajaxEditForm = document.getElementById('ajaxEditForm');
    let fd = new FormData(ajaxEditForm);
    let url = $("#ajaxEditForm").attr('action');
    let method = $("#ajaxEditForm").attr('method');

    //if summernote has then get summernote content
    $('.form-control').each(function (i) {
      let index = i;

      let $toInput = $('.form-control').eq(index);

      if ($(this).hasClass('summernote')) {
        let tmcId = $toInput.attr('id');
        let content = tinyMCE.get(tmcId).getContent();

        fd.delete($(this).attr('name'));
        fd.append($(this).attr('name'), content);
      }
    });

    $.ajax({
      url: url,
      method: method,
      data: fd,
      contentType: false,
      processData: false,
      success: function (data) {
        $('.request-loader').removeClass('show');
        $(e.target).attr('disabled', false);

        $('.em').each(function () {
          $(this).html('');
        });

        if (data.status == 'success') {
          location.reload();
        }
      },
      error: function (error) {
        $('.em').each(function () {
          $(this).html('');
        });

        for (let x in error.responseJSON.errors) {
          document.getElementById('editErr_' + x).innerHTML = error.responseJSON.errors[x][0];
        }

        $('.request-loader').removeClass('show');
        $(e.target).attr('disabled', false);
      }
    });
  });

  $("#updateBtn2").on('click', function (e) {
    e.preventDefault();
    $(".request-loader").addClass("show");

    if ($(".edit-iconpicker-component").length > 0) {
      $("#editInputIcon").val($(".edit-iconpicker-component").find('i').attr('class'));
    }

    let ajaxEditForm = document.getElementById('ajaxEditForm2');
    let fd = new FormData(ajaxEditForm);
    let url = $("#ajaxEditForm2").attr('action');
    let method = $("#ajaxEditForm2").attr('method');

    //if summernote has then get summernote content
    $('.form-control').each(function (i) {
      let index = i;

      let $toInput = $('.form-control').eq(index);

      if ($(this).hasClass('summernote')) {
        let tmcId = $toInput.attr('id');
        let content = tinyMCE.get(tmcId).getContent();

        fd.delete($(this).attr('name'));
        fd.append($(this).attr('name'), content);
      }
    });

    $.ajax({
      url: url,
      method: method,
      data: fd,
      contentType: false,
      processData: false,
      success: function (data) {
        $('.request-loader').removeClass('show');
        $(e.target).attr('disabled', false);

        $('.em').each(function () {
          $(this).html('');
        });

        if (data.status == 'success') {
          location.reload();
        }
      },
      error: function (error) {
        $('.em').each(function () {
          $(this).html('');
        });

        for (let x in error.responseJSON.errors) {
          document.getElementById('editErr_' + x).innerHTML = error.responseJSON.errors[x][0];
        }

        $('.request-loader').removeClass('show');
        $(e.target).attr('disabled', false);
      }
    });
  });
  // Form Update with AJAX Request End


  // Delete Using AJAX Request Start
  $('.deleteBtn').on('click', function (e) {
    e.preventDefault();
    $(".request-loader").addClass("show");

    const action = $(this).data('action');
    const isArchive = action === 'archive';
    const isEventDelete = action === 'delete-event';
    const isRetire = action === 'retire';

    const confirmation = isEventDelete
      ? 'This moves the event to Archived and keeps its records.'
      : isArchive
        ? 'This will deactivate the record while preserving its history.'
        : isRetire
          ? 'This will remove the ticket type from future sales while preserving its history.'
          : "You won't be able to revert this!";

    swal({
      title: 'Are you sure?',
      text: confirmation,
      type: 'warning',
      buttons: {
        confirm: {
          text: isArchive ? 'Yes, archive it' : (isRetire ? 'Yes, retire it' : 'Yes, delete it'),
          className: 'btn btn-success'
        },
        cancel: {
          visible: true,
          className: 'btn btn-danger'
        }
      }
    }).then((Delete) => {
      if (Delete) {
        $(this).closest(".deleteForm").submit();
      } else {
        swal.close();
        $(".request-loader").removeClass("show");
      }
    });
  });
  // Delete Using AJAX Request End


  // update payment status Using AJAX Request Start
  $('.paymentStatusBtn').on('change', function (e) {
    e.preventDefault();
    $(".request-loader").addClass("show");

    swal({
      title: 'Are you sure?',
      text: "You won't be able to revert this!",
      type: 'warning',
      buttons: {
        confirm: {
          text: 'Yes, Change Status',
          className: 'btn btn-success'
        },
        cancel: {
          visible: true,
          className: 'btn btn-danger'
        }
      }
    }).then((Delete) => {
      if (Delete) {
        $(this).parent(".paymentStatusForm").submit();
      } else {
        swal.close();
        $(".request-loader").removeClass("show");
      }
    });
  });
  // update payment status Using AJAX Request End

  // ticket close Request Start
  $('.TicketCloseBtn').on('click', function (e) {
    e.preventDefault();
    $(".request-loader").addClass("show");

    swal({
      title: 'Are you sure?',
      type: 'warning',
      buttons: {
        confirm: {
          text: 'Yes, Close it',
          className: 'btn btn-success'
        },
        cancel: {
          visible: true,
          className: 'btn btn-danger'
        }
      }
    }).then((Delete) => {
      if (Delete) {
        $(this).parent(".closeForm").submit();
      } else {
        swal.close();
        $(".request-loader").removeClass("show");
      }
    });
  });
  // ticket close Request End

  //withdraw request start
  $('.confirmBtn').on('click', function (e) {
    e.preventDefault();
    swal({
      title: 'Are you sure?',
      type: 'warning',
      buttons: {
        confirm: {
          text: 'Yes',
          className: 'btn btn-success'
        },
        cancel: {
          visible: true,
          className: 'btn btn-danger'
        }
      }
    }).then((Delete) => {
      if (Delete) {
        let location = $(this).attr('href');
        window.location.replace(location);
      } else {
        swal.close();
      }
    });
  });
  //withdraw request start end


  // Bulk Delete Using AJAX Request Start
  $(".bulk-check").on('change', function () {
    let val = $(this).data('val');
    let checked = $(this).prop('checked');

    // if selected checkbox is 'all' then check all the checkboxes
    if (val == 'all') {
      if (checked) {
        $(".bulk-check").each(function () {
          $(this).prop('checked', true);
        });
      } else {
        $(".bulk-check").each(function () {
          $(this).prop('checked', false);
        });
      }
    }

    // if any checkbox is checked then flag = 1, otherwise flag = 0
    let flag = 0;

    $(".bulk-check").each(function () {
      let status = $(this).prop('checked');

      if (status) {
        flag = 1;
      }
    });

    // if any checkbox is checked then show the delete button
    if (flag == 1) {
      $(".bulk-delete").addClass('d-inline-block');
      $(".bulk-delete").removeClass('d-none');
    } else {
      // if no checkbox is checked then hide the delete button
      $(".bulk-delete").removeClass('d-inline-block');
      $(".bulk-delete").addClass('d-none');
    }
  });

  $('.bulk-delete').on('click', function () {
    const action = $(this).data('action');
    const isArchive = action === 'archive';
    const isEventDelete = action === 'delete-event';
    const isRetire = action === 'retire';
    const isWithdrawalCancellation = action === 'cancel-withdrawal';
    const confirmation = isEventDelete
      ? 'This moves the selected events to Archived and keeps their records.'
      : isArchive
        ? 'This will deactivate the selected records while preserving their history.'
        : isRetire
          ? 'This will remove the selected ticket types from future sales while preserving their history.'
          : isWithdrawalCancellation
            ? 'This will cancel the selected pending withdrawal requests and restore their reserved balances.'
            : "You won't be able to revert this";
    swal({
      title: 'Are you sure?',
      text: confirmation,
      type: 'warning',
      buttons: {
        confirm: {
          text: isArchive
            ? 'Yes, archive them'
            : (isRetire
              ? 'Yes, retire them'
              : (isWithdrawalCancellation ? 'Yes, cancel them' : 'Yes, delete them')),
          className: 'btn btn-success'
        },
        cancel: {
          visible: true,
          className: 'btn btn-danger'
        }
      }
    }).then((Delete) => {
      if (Delete) {
        $(".request-loader").addClass('show');
        let href = $(this).data('href');
        let ids = [];

        // take ids of checked one's
        $(".bulk-check:checked").each(function () {
          if ($(this).data('val') != 'all') {
            ids.push($(this).data('val'));
          }
        });

        let fd = new FormData();
        for (let i = 0; i < ids.length; i++) {
          fd.append('ids[]', ids[i]);
        }

        $.ajax({
          url: href,
          method: 'POST',
          data: fd,
          dataType: 'json',
          contentType: false,
          processData: false,
          success: function (data) {
            $(".request-loader").removeClass('show');

            if (data.status == "success") {
              location.reload();
            }
          },
          error: function (response) {
            $(".request-loader").removeClass('show');
            const data = response.responseJSON;
            const errors = data && data.errors ? Object.values(data.errors) : [];
            swal('Action could not be completed', errors[0]?.[0] || data?.message || 'Please try again.', 'error');
          }
        });
      } else {
        swal.close();
      }
    });
  });
  // Bulk Delete Using AJAX Request End


  // DataTable Start
  $('#basic-datatables').DataTable({
    ordering: false,
    responsive: true
  });
  // DataTable End


  // Uploaded Image Preview Start
  $('.img-input').on('change', function (event) {
    let file = event.target.files[0];
    let reader = new FileReader();

    reader.onload = function (e) {
      $('.uploaded-img').attr('src', e.target.result);
    };

    reader.readAsDataURL(file);
  });
  // Uploaded Image Preview End

  // Uploaded Image Preview 2 Start
  $('.img-input2').on('change', function (event) {
    let file = event.target.files[0];
    let reader = new FileReader();

    reader.onload = function (e) {
      $('.uploaded-img2').attr('src', e.target.result);
    };

    reader.readAsDataURL(file);
  });
  // Uploaded Image Preview 2 End

  // Uploaded Image Preview 3 Start
  $('.img-input3').on('change', function (event) {
    let file = event.target.files[0];
    let reader = new FileReader();

    reader.onload = function (e) {
      $('.uploaded-img3').attr('src', e.target.result);
    };

    reader.readAsDataURL(file);
  });
  // Uploaded Image Preview 3 End


  // Uploaded Background Image Preview Start
  $('.background-img-input').on('change', function (event) {
    let file = event.target.files[0];
    let reader = new FileReader();

    reader.onload = function (e) {
      $('.uploaded-background-img').attr('src', e.target.result);
    };

    reader.readAsDataURL(file);
  });
  // Uploaded Background Image Preview End


  // Change Input Direction Start
  $('select[name="language_id"]').on('change', function () {
    $('.request-loader').addClass('show');

    let rtlURL = baseUrl + "/admin/language-management/" + $(this).val() + "/check-rtl";

    // send ajax request to check whether the selected language is 'rtl' or not
    $.get(rtlURL, function (response) {
      $('.request-loader').removeClass('show');

      if ('successData' in response) {
        if (response.successData == 1) {
          $('form.create input').each(function () {
            if (!$(this).hasClass('ltr')) {
              $(this).addClass('rtl');
            }
          });

          $('form.create select').each(function () {
            if (!$(this).hasClass('ltr')) {
              $(this).addClass('rtl');
            }
          });

          $('form.create textarea').each(function () {
            if (!$(this).hasClass('ltr')) {
              $(this).addClass('rtl');
            }
          });

          $('form.create .note-editor.note-frame .note-editing-area .note-editable').each(function () {
            if (!$(this).hasClass('ltr')) {
              $(this).addClass('rtl');
            }
          });
        } else {
          $('form.create input, form.create select, form.create textarea, form.create .note-editor.note-frame .note-editing-area .note-editable').removeClass('rtl');
        }
      } else {
        alert(response.errorData);
      }
    });
  });
  // Change Input Direction End


  // select2
  if ($('.select2').length > 0) {
    $('.select2').select2();
  }
  if ($('.select2_2').length > 0) {
    $('.select2_2').select2();
  }

  /*------------------------
   Highlight Js
  -------------------------- */
  hljs.initHighlightingOnLoad();
});

function cloneInput(fromId, toId, event) {
  let $target = $(event.target);

  if ($target.is(':checked')) {
    $('#' + fromId + ' .form-control').each(function (i) {
      let index = i;
      let val = $(this).val();

      let $toInput = $('#' + toId + ' .form-control').eq(index);

      if ($(this).hasClass('summernote')) {
        let val = tinyMCE.activeEditor.getContent();
        let tmcId = $toInput.attr('id');
        tinyMCE.get(tmcId).setContent(val);

      } else if ($(this).data('role') == 'tagsinput') {
        if (val.length > 0) {
          let tags = val.split(',');
          tags.forEach(tag => {
            $toInput.tagsinput('add', tag);
          });
        } else {
          $toInput.tagsinput('removeAll');
        }
      } else {
        $toInput.val(val);
      }
    });
  } else {
    $('#' + toId + ' .form-control').each(function (i) {
      let index = i;

      let $toInput = $('#' + toId + ' .form-control').eq(index);

      if ($(this).hasClass('summernote')) {
        let tmcId = $toInput.attr('id');
        tinyMCE.get(tmcId).setContent('');

      } else if ($(this).data('role') == 'tagsinput') {
        $toInput.tagsinput('removeAll');
      } else {
        $toInput.val('');
      }
    });
  }
}



// Form Submit with AJAX Request Start
$("#EventSubmit").on('click', function (e) {
  $(e.target).attr('disabled', true);
  $(".request-loader").addClass("show");

  if ($(".iconpicker-component").length > 0) {
    $("#inputIcon").val($(".iconpicker-component").find('i').attr('class'));
  }

  let eventForm = document.getElementById('eventForm');
  let fd = new FormData(eventForm);
  let url = $("#eventForm").attr('action');
  let method = $("#eventForm").attr('method');

  //if summernote has then get summernote content
  $('.form-control').each(function (i) {
    let index = i;

    let $toInput = $('.form-control').eq(index);

    if ($(this).hasClass('summernote')) {
      let tmcId = $toInput.attr('id');
      let content = tinyMCE.get(tmcId).getContent();

      fd.delete($(this).attr('name'));
      fd.append($(this).attr('name'), content);
    }
  });

  $.ajax({
    url: url,
    method: method,
    data: fd,
    contentType: false,
    processData: false,
    success: function (data) {
      $(e.target).attr('disabled', false);
      $('.request-loader').removeClass('show');

      $('.em').each(function () {
        $(this).html('');
      });

      if (data.status == 'success') {
        if (typeof data.redirect === 'string' && data.redirect.length > 0) {
          window.location.assign(data.redirect);
        } else {
          location.reload();
        }
      }
    },
    error: function (error) {
      let errors = ``;

      for (let x in error.responseJSON.errors) {
        errors += `<li>
                <p class="text-danger mb-0">${error.responseJSON.errors[x][0]}</p>
              </li>`;
      }

      $('#eventErrors ul').html(errors);
      $('#eventErrors').show();

      $('.request-loader').removeClass('show');

      $('html, body').animate({
        scrollTop: $('#eventErrors').offset().top - 100
      }, 1000);
    }

  });
  $(e.target).attr('disabled', false);
});
// Form Submit with AJAX Request End

function storeLesson(event, moduleId) {
  event.preventDefault();
  $('.request-loader').addClass('show');

  let lessonForm = $('#lessonForm-' + moduleId)[0];
  let fd = new FormData(lessonForm);
  let url = $('#lessonForm-' + moduleId).attr('action');
  let type = $('#lessonForm-' + moduleId).attr('method');

  $.ajax({
    url: url,
    type: type,
    data: fd,
    contentType: false,
    processData: false,
    dataType: 'json',
    success: function (data) {
      $('.request-loader').removeClass('show');

      $('.em').each(function () {
        $(this).html('');
      });

      if (data.status == 'success') {
        location.reload();
      }
    },
    error: function (error) {
      $('.em').each(function () {
        $(this).html('');
      });

      for (let x in error.responseJSON.errors) {
        $('#err_' + x + '-' + moduleId).text(error.responseJSON.errors[x][0]);
      }

      $('.request-loader').removeClass('show');
    }
  });
}




//modal form add and edit

// Form Submit with AJAX Request Start
$("#modalSubmit").on('click', function (e) {

  if ($(".iconpicker-component").length > 0) {
    $("#inputIcon").val($(".iconpicker-component").find('i').attr('class'));
  }

  let modalForm = document.getElementById('modalForm');
  let fd = new FormData(modalForm);
  let url = $("#modalForm").attr('action');
  let method = $("#modalForm").attr('method');

  //if summernote has then get summernote content
  $('.form-control').each(function (i) {
    let index = i;

    let $toInput = $('.form-control').eq(index);

    if ($(this).hasClass('summernote')) {
      let tmcId = $toInput.attr('id');
      let content = tinyMCE.get(tmcId).getContent();

      fd.delete($(this).attr('name'));
      fd.append($(this).attr('name'), content);
    }
  });

  $.ajax({
    url: url,
    method: method,
    data: fd,
    contentType: false,
    processData: false,
    success: function (data) {
      $('.request-loader').removeClass('show');

      $('.em').each(function () {
        $(this).html('');
      });

      if (data.status == 'success') {
        location.reload();
      }
    },
    error: function (error) {
      $('.em').each(function () {
        $(this).html('');
      });

      for (let x in error.responseJSON.errors) {
        $('#err_' + x).text(error.responseJSON.errors[x][0]);
      }

      $('.request-loader').removeClass('show');
    }
  });
  $(e.target).attr('disabled', false);
});
//country_id
$('body').on('change', '#country_id', function () {
  $('.request-loader').addClass('show');
  $.get(baseUrl + '/admin/get-state-city/' + $(this).val(), function (data, status) {
    $('#city option').remove();
    $('#state option').remove();
    $.each(data.city, function (key, value) {
      $("#city").append($('<option></option>').val(value.id).html(value.name));
    });
    $.each(data.state, function (key, value) {
      $("#state").append($('<option></option>').val(value.id).html(value.name));
    });
    $('.request-loader').removeClass('show');
  });
});

$('body').on('change', '#fileType', function () {
  var val = $(this).val();
  if (val == 'link') {
    $('#downloadFile').addClass('d-none');
    $('#downloadLink').removeClass('d-none');
  } else if (val == 'upload') {
    $('#downloadFile').removeClass('d-none');
    $('#downloadLink').addClass('d-none');
  }
});

//
let elem = document.querySelector(".messages-container")
if (elem) {
  elem.scrollTop = elem.scrollHeight;
}

//

$(document).ready(function () {
  $("#organizer_admin_approval").click(function () {
    if ($('#organizer_admin_approval').is(":checked")) {
      $('.admin_approval_notice').removeClass('d-none');
    } else {
      $('.admin_approval_notice').addClass('d-none');
    }
  });
})

$(window).on('load', function () {
  $(".summernote").each(function (i) {
    let $this = $(this);
    if ($this.parents(".form-group.rtl").length > 0) {
      $("#" + $this.attr('id') + "_ifr").contents().find('html').attr('dir', 'rtl');
      $("#" + $this.attr('id') + "_ifr").contents().find('body').css('text-align', 'right');
      $("#" + $this.attr('id') + "_ifr").contents().find('body *').css('text-align', 'right');
    }
  });
});
