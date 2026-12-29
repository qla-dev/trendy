<div class="card plan-refresh-status mb-75">
  <div class="app-list-controls d-flex align-items-center flex-wrap gap-50" role="status" aria-live="polite">
    <span>Zadnje osvježenje: <time id="{{ $timestampId }}">—</time></span>
    @if(isset($noticeId))
      <span id="{{ $noticeId }}" class="d-none text-warning">
        <span id="production-plan-refresh-message"></span>
        <button type="button" class="btn btn-sm btn-outline-warning ms-50" id="production-plan-refresh-retry">Pokušaj ponovo</button>
      </span>
    @endif
  </div>
</div>
