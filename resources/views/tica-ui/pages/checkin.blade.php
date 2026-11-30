<section class="page" data-page="checkin">
  <div class="ck">
    <div class="wrap ck-wrap">
      <header class="t-page-head ck-head">
        <div><h1>Gate check-in</h1><p>Scan tickets at the door and see check-ins as they happen.</p></div>
        @if(auth('organizer')->check() && \App\Support\TeamPermissions::can('checkin.run'))
          <div class="or-actions">
            <a class="t-btn t-btn--secondary" href="/organizer/check-in-ledger/exports">Check-in ledger</a>
            <a class="t-btn t-btn--secondary" href="/organizer/pwa">{{ \App\Support\TeamPermissions::isOwner() ? __('Gate staff and devices') : __('Gate devices') }}</a>
          </div>
        @endif
      </header>
      <div class="ck-top">
        <div class="ck-ev"><label for="ck-event">Checking in for</label><select id="ck-event" disabled><option value="">Loading events…</option></select></div>
        <p class="ck-sync" role="status"><i aria-hidden="true"></i><span id="ck-sync-text">Loading events…</span></p>
      </div>
      <div class="ck-state ck-setup" id="ck-state">
        <p id="ck-state-message" role="status">Loading events…</p>
        <button class="t-btn t-btn--secondary" id="ck-retry" type="button" hidden>Try again</button>
      </div>
      <div class="ck-grid" id="ck-grid" hidden>
        <div class="ck-scan-col" id="ck-scan-col">
          <div class="ck-cam" aria-hidden="true"><div id="ck-reader" class="ck-reader"></div><div class="ck-frame"><b></b><b></b><b></b><b></b><span class="ck-line"></span></div><p>Start scanning to open your camera.</p></div>
          <div class="ck-res" id="ck-res" role="status" aria-live="assertive"><p class="ck-idle">Scan a ticket to see the result here.</p></div>
          <div class="ck-sim"><div><button class="btn btn-hot" type="button" id="ck-cam-go" disabled>Start scanning</button><button class="btn btn-ghost2" type="button" id="ck-cam-stop" hidden>Stop camera</button></div></div>
          <form class="ck-manual" id="ck-manual" novalidate><label for="ck-code">Or type the ticket code</label><div><input id="ck-code" type="text" autocomplete="off" placeholder="TICA-123456-1" autocapitalize="characters"><button class="btn btn-ghost2" type="submit">Check</button></div></form><form class="ck-manual ck-find" id="ck-find" role="search" novalidate><label for="ck-q">Can't scan? Find the guest</label><div><input id="ck-q" type="search" autocomplete="off" placeholder="Name, email or booking ID" maxlength="100"><button class="btn btn-ghost2" type="submit">Search</button></div></form><ul class="ck-found" id="ck-found" aria-live="polite"></ul>
        </div>
        <div class="ck-side">
          <div class="ck-stat"><div><span>Checked in</span><b><span id="ck-in">0</span> <small>of <span id="ck-total">0</span></small></b></div><div class="ck-bar" aria-hidden="true"><i id="ck-bar"></i></div><p id="ck-left"></p></div>
          <div class="ck-log"><h2>Recent check-ins</h2><ul id="ck-log"></ul></div>
          @if(auth('organizer')->check() && \App\Support\TeamPermissions::can('overview.view'))
            <a class="ck-back" href="/dashboard">Back to dashboard</a>
          @endif
        </div>
      </div>
    </div>
  </div>
</section>

<!-- AUTH -->
