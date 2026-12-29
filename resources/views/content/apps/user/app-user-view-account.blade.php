@extends('layouts/contentLayoutMaster')

@section('title')
  {{ __('profile.title', [], 'bs') }}@unless($ownProfile) · {{ $user->name }} ({{ $user->username }})@endunless
@endsection

@section('page-style')
  <style>
    .profile-tabs .nav-link {
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 44px;
    }

    .profile-tabs {
      width: 100%;
      flex-shrink: 0;
    }

    .profile-panel[hidden] {
      display: none !important;
    }

    @media (min-width: 768px) {
      .profile-columns--independent {
        height: var(--profile-columns-height, calc(100vh - 180px));
        min-height: 240px;
        align-items: stretch;
      }

      .profile-columns--independent > .profile-column {
        height: 100%;
        display: flex;
        flex-direction: column;
        min-height: 0;
        min-width: 0;
      }

      .profile-columns--independent .profile-tab-content {
        flex: 1 1 auto;
        min-height: 0;
      }

      .profile-columns--independent .profile-identity,
      .profile-columns--independent .profile-tab-content {
        overflow-y: auto;
        scrollbar-width: none;
        -ms-overflow-style: none;
        overscroll-behavior-y: contain;
      }

      .profile-columns--independent .profile-identity::-webkit-scrollbar,
      .profile-columns--independent .profile-tab-content::-webkit-scrollbar {
        display: none;
      }

      .profile-columns--independent .profile-identity > .card {
        flex: 0 0 auto;
      }

      .profile-columns--independent .profile-identity > .card:last-child,
      .profile-columns--independent .profile-panel > .card:last-child {
        margin-bottom: 0;
      }
    }
  </style>
@endsection

@section('content')
@php
  $tabIcons = $fullProfile
      ? ['account' => 'user', 'security' => 'lock', 'notifications' => 'bell', 'connections' => 'link']
      : ['account' => 'user'];
  $profileRoute = $ownProfile ? 'profile.show' : 'app-user-view-account';
  $profileParams = $ownProfile ? [] : ['id' => $user->id];
  $canEditIdentity = !$user->canManageRoles();
  $avatarImage = strtolower((string) $user->username) === 'admin' ? 'avatar-s-22.jpg' : 'avatar-s-11.jpg';
@endphp
<section class="app-user-view-account">
  @if(session('success'))
    <div class="alert alert-success p-1" role="status">{{ session('success') }}</div>
  @endif
  @if(session('error'))
    <div class="alert alert-danger p-1" role="alert">{{ session('error') }}</div>
  @endif
  @section('profile-tabs')
  <ul class="nav nav-pills nav-fill profile-tabs mb-2" aria-label="{{ __('profile.title', [], 'bs') }}">
    @foreach($tabIcons as $key => $icon)
      <li class="nav-item">
        <a class="nav-link {{ $tab === $key ? 'active' : '' }}" data-profile-tab="{{ $key }}" href="{{ route($profileRoute, array_merge($profileParams, ['tab' => $key])) }}" @if($tab === $key) aria-current="page" @endif>
          <i data-feather="{{ $icon }}" class="font-medium-3 me-50"></i><span class="fw-bold">{{ __('profile.' . $key, [], 'bs') }}</span>
        </a>
      </li>
    @endforeach
  </ul>
  @endsection
  @unless($fullProfile)
    @yield('profile-tabs')
  @endunless
  <div class="row {{ $fullProfile ? 'profile-columns--independent' : '' }}">
    <div class="profile-column profile-identity {{ $fullProfile ? 'col-xl-4 col-lg-5 col-md-5 order-1 order-md-0' : 'col-12 col-lg-7 col-xl-6 mx-auto' }}" @if($fullProfile) tabindex="0" role="region" aria-label="{{ __('profile.details', [], 'bs') }}" @endif>
      <div class="card">
        <div class="card-body">
          <div class="user-avatar-section">
            <div class="d-flex align-items-center flex-column">
              <img class="img-fluid rounded mt-3 mb-2" src="{{ asset('images/portrait/small/' . $avatarImage) }}" height="110" width="110" alt="{{ __('profile.avatar', [], 'bs') }}">
              <div class="user-info text-center">
                <h4>{{ $user->name }}</h4>
                <span class="badge bg-light-{{ $user->isAdmin() ? 'danger' : 'primary' }}">{{ $roleOptions[$user->role] ?? $user->role }}</span>
              </div>
            </div>
          </div>
          @if($fullProfile)
          <div class="d-flex justify-content-around my-2 pt-75">
            @foreach (['tasks' => 'check', 'projects' => 'briefcase'] as $metric => $icon)
              <div class="d-flex align-items-start">
                <span class="badge bg-light-primary p-75 rounded"><i data-feather="{{ $icon }}" class="font-medium-2"></i></span>
                <div class="ms-75"><h4 class="mb-0">—</h4><small>{{ __('profile.' . $metric, [], 'bs') }}</small></div>
              </div>
            @endforeach
          </div>
          @endif
          <h4 class="fw-bolder border-bottom pb-50 mb-1">{{ __('profile.details', [], 'bs') }}</h4>
          <form action="{{ $ownProfile ? route('profile.update') : route('app-user-update', $user->id) }}" method="POST">
            @csrf
            @method('PUT')
            <div class="info-container">
              @foreach (['name', 'username', 'email'] as $field)
                <div class="mb-2">
                  <label for="profile-{{ $field }}" class="form-label fw-bolder">{{ __('profile.' . $field, [], 'bs') }}</label>
                  <input id="profile-{{ $field }}" type="{{ $field === 'email' ? 'email' : 'text' }}" class="form-control" name="{{ $field }}"
                         value="{{ old($field, $user->{$field}) }}" @if($field !== 'email') required @endif
                         @if(($field !== 'email' && !$canEditIdentity) || ($ownProfile && $field !== 'name')) readonly @endif>
                  @error($field)<div class="text-danger small">{{ $message }}</div>@enderror
                </div>
              @endforeach
              <div class="mb-2">
                <label for="profile-role" class="form-label fw-bolder">{{ __('profile.role', [], 'bs') }}</label>
                @if($canManageRoles)
                  <select id="profile-role" class="form-select" name="role" required>
                    @foreach($roleOptions as $value => $label)
                      <option value="{{ $value }}" @selected(old('role', $user->role) === $value)>{{ $label }}</option>
                    @endforeach
                  </select>
                @else
                  <input id="profile-role" type="text" class="form-control" value="{{ $roleOptions[$user->role] ?? $user->role }}" readonly>
                @endif
                @error('role')<div class="text-danger small">{{ $message }}</div>@enderror
              </div>
              <div class="mb-2">
                <span class="form-label fw-bolder">{{ __('profile.status', [], 'bs') }}</span>
                <span class="badge bg-light-success">{{ __('profile.active', [], 'bs') }}</span>
              </div>
              <div class="mb-2">
                <span class="form-label fw-bolder">{{ __('profile.created', [], 'bs') }}</span>
                <span>{{ $user->created_at?->format('d.m.Y H:i') ?? '—' }}</span>
              </div>
            </div>
            <div class="d-flex flex-wrap justify-content-center gap-50 pt-1">
              <button type="submit" class="btn btn-primary" @disabled($ownProfile && !$canEditIdentity)>
                <i data-feather="save" class="me-25"></i>{{ __('profile.save', [], 'bs') }}
              </button>
              @unless($ownProfile)
                <a href="{{ route('app-user-list') }}" class="btn btn-outline-secondary">
                  <i data-feather="arrow-left" class="me-25"></i>{{ __('profile.back', [], 'bs') }}
                </a>
              @endunless
            </div>
          </form>
        </div>
      </div>
    </div>

    @if($fullProfile)
    <div class="profile-column col-xl-8 col-lg-7 col-md-7 order-0 order-md-1">
      @yield('profile-tabs')
      <div class="profile-tab-content" tabindex="0" role="region" aria-label="{{ __('profile.title', [], 'bs') }}">
      @if($ownProfile && $user->username === 'qla.dev')
        <div class="card">
          <div class="card-body">
            @php($pantheonTest = session(\App\Http\Middleware\UseTrendyTestDatabase::SESSION_KEY, false))
            <form method="post" action="{{ route('profile.pantheon') }}">
              @csrf
              <h4 class="card-title">{{ __('profile.pantheon', [], 'bs') }}</h4>
              @if(request()->attributes->get('trendy_pantheon_unavailable'))
                <p class="text-danger" role="alert">{{ __('profile.pantheon_unavailable', [], 'bs') }}</p>
              @else
                <p>{{ __('profile.active_database', [], 'bs') }} <strong>{{ config('database.connections.sqlsrv.database') }}</strong></p>
              @endif
              <input type="hidden" name="pantheon_database" value="production">
              <div class="form-check form-switch mb-1">
                <input class="form-check-input" type="checkbox" role="switch" id="pantheon-test" name="pantheon_database" value="test" @checked($pantheonTest)>
                <label class="form-check-label" for="pantheon-test">{{ __('profile.test_database', [], 'bs') }}</label>
              </div>
              @error('pantheon_database')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
              <button type="submit" class="btn btn-outline-primary">{{ __('profile.save_selection', [], 'bs') }}</button>
            </form>
          </div>
        </div>
      @endif
      <section class="profile-panel" data-profile-panel="account" @if($tab !== 'account') hidden @endif>
        <div class="card">
          <h4 class="card-header">{{ __('profile.project_list', [], 'bs') }}</h4>
          <div class="table-responsive">
            <table class="table datatable-project">
              <thead><tr>
                <th></th><th>{{ __('profile.project', [], 'bs') }}</th><th class="text-nowrap">{{ __('profile.total_tasks', [], 'bs') }}</th>
                <th>{{ __('profile.progress', [], 'bs') }}</th><th>{{ __('profile.hours', [], 'bs') }}</th>
              </tr></thead>
              <tbody><tr><td colspan="5" class="text-center text-muted py-2">{{ __('profile.no_projects', [], 'bs') }}</td></tr></tbody>
            </table>
          </div>
        </div>
        <div class="card">
          <h4 class="card-header">{{ __('profile.timeline', [], 'bs') }}</h4>
          <div class="card-body pt-1">
            <ul class="timeline ms-50">
              @if($user->updated_at && (!$user->created_at || $user->updated_at->gt($user->created_at)))
                <li class="timeline-item">
                  <span class="timeline-point timeline-point-info timeline-point-indicator"></span>
                  <div class="timeline-event"><h6>{{ __('profile.last_updated', [], 'bs') }}</h6><span class="timeline-event-time">{{ $user->updated_at->format('d.m.Y H:i') }}</span></div>
                </li>
              @endif
              @if($user->created_at)
                <li class="timeline-item">
                  <span class="timeline-point timeline-point-indicator"></span>
                  <div class="timeline-event"><h6>{{ __('profile.account_created', [], 'bs') }}</h6><span class="timeline-event-time">{{ $user->created_at->format('d.m.Y H:i') }}</span></div>
                </li>
              @else
                <li class="text-muted">{{ __('profile.no_activity', [], 'bs') }}</li>
              @endif
            </ul>
          </div>
        </div>
      </section>
      <section class="profile-panel" data-profile-panel="security" @if($tab !== 'security') hidden @endif>
        <div class="card">
          <div class="card-body">
            <h4 class="card-title">{{ __('profile.password_change', [], 'bs') }}</h4>
            @if(session('status'))<p class="text-success" role="status">{{ session('status') }}</p>@endif
            @if($ownProfile)
              <form method="post" action="{{ route('profile.password') }}">
                @csrf
                @foreach(['current_password', 'password', 'password_confirmation'] as $field)
                  <div class="mb-1">
                    <label class="form-label" for="{{ $field }}">{{ __('profile.' . $field, [], 'bs') }}</label>
                    <input class="form-control" type="password" id="{{ $field }}" name="{{ $field }}" required autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}">
                    @error($field)<span class="text-danger" role="alert">{{ $message }}</span>@enderror
                  </div>
                @endforeach
                <button type="submit" class="btn btn-primary">{{ __('profile.change_password', [], 'bs') }}</button>
              </form>
            @else
              <p class="text-muted mb-0">{{ __('profile.only_self_password', [], 'bs') }}</p>
            @endif
          </div>
        </div>
        <div class="card">
          <h4 class="card-header">{{ __('profile.recent_devices', [], 'bs') }}</h4>
          <div class="table-responsive"><table class="table">
            <thead><tr>@foreach(['browser', 'device', 'ip_address', 'recent_activity'] as $key)<th>{{ __('profile.' . $key, [], 'bs') }}</th>@endforeach</tr></thead>
            <tbody>
              @forelse($recentDevices as $device)
                <tr>
                  <td>{{ $device['browser'] }}</td>
                  <td>{{ $device['device'] }}</td>
                  <td>{{ $device['ip'] ?: '—' }}</td>
                  <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($device['last_seen_at'])->format('d.m.Y H:i') }}</td>
                </tr>
              @empty
                <tr><td colspan="4" class="text-center text-muted py-2">{{ __('profile.no_devices', [], 'bs') }}</td></tr>
              @endforelse
            </tbody>
          </table></div>
        </div>
      </section>
      <section class="profile-panel" data-profile-panel="notifications" @if($tab !== 'notifications') hidden @endif>
        <div class="card"><div class="card-body"><h4 class="card-title">{{ __('profile.notification_preferences', [], 'bs') }}</h4><p class="text-muted mb-0">{{ __('profile.unavailable', [], 'bs') }}</p></div></div>
      </section>
      <section class="profile-panel" data-profile-panel="connections" @if($tab !== 'connections') hidden @endif>
        <div class="card">
          <div class="card-body">
            <h4 class="card-title">{{ __('profile.connected_accounts', [], 'bs') }}</h4>
            @unless($ownProfile)
              <p class="text-muted">Veze za račun <strong>{{ $user->username }}</strong>. <a href="{{ route('profile.show', ['tab' => 'connections']) }}">Otvori moje konekcije</a></p>
            @endunless
            @foreach(['google' => 'google_id', 'apple' => 'apple_id', 'nfc' => 'nfc_card_uid'] as $provider => $attribute)
              @php($linked = filled($user->getAttribute($attribute)))
              @php($hasStatus = array_key_exists($attribute, $user->getAttributes()))
              <div class="d-flex align-items-center justify-content-between flex-wrap gap-50 border-bottom py-1">
                <span>{{ __('profile.' . $provider, [], 'bs') }}</span>
                @if($ownProfile && $user->isEnalogSuperadmin() && !$linked && in_array($provider, ['google', 'apple'], true))
                  @if($hasStatus && config("services.{$provider}.web_client_id"))
                    <div data-social-provider="{{ $provider }}" data-link-url="{{ route('profile.social.link', $provider) }}">
                      <button type="button" class="btn btn-outline-primary btn-sm" aria-label="Poveži {{ __('profile.' . $provider, [], 'bs') }}">Poveži</button>
                    </div>
                  @else
                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="collapse"
                      data-bs-target="#profile-{{ $provider }}-link-notice" aria-expanded="false" aria-controls="profile-{{ $provider }}-link-notice"
                      aria-label="Poveži {{ __('profile.' . $provider, [], 'bs') }}">
                      Poveži
                    </button>
                    <div class="collapse w-100" id="profile-{{ $provider }}-link-notice">
                      <p class="text-muted small mb-0">
                        @if(!$hasStatus)
                          Povezivanje nije dostupno jer ova baza nema podršku za povezane račune.
                        @else
                          Povezivanje s ovim servisom još nije konfigurirano za web.
                        @endif
                      </p>
                    </div>
                  @endif
                @elseif(!$hasStatus)
                  <span class="badge bg-light-secondary">{{ __('profile.unavailable', [], 'bs') }}</span>
                @else
                  <span class="badge bg-light-{{ $linked ? 'success' : 'secondary' }}">{{ __('profile.' . ($linked ? 'linked' : 'not_linked'), [], 'bs') }}</span>
                @endif
              </div>
            @endforeach
            @php($cncProfile = $user->availableCncProfile())
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-50 border-bottom py-1">
              <span>CNC ponude</span>
              @if($cncProfile?->aktivan)
                <span class="badge bg-light-success">Povezano</span>
              @elseif($cncProfile)
                <span class="badge bg-light-warning">Povezano · pristup isključen</span>
              @else
                <span class="badge bg-light-secondary">Nije povezano</span>
              @endif
            </div>
            <p id="profile-social-status" class="small text-muted mt-1 mb-0" role="status"></p>
          </div>
        </div>
        @include('content.apps.user.profile-pantheon-account')
      </section>
      </div>
    </div>
    @endif
  </div>
</section>
@endsection

@if($fullProfile)
@section('page-script')
@if($ownProfile && $socialChallenge)
  @include('content.apps.user.profile-social-script')
@endif
  <script>
    (function () {
      const columns = document.querySelector('.profile-columns--independent');
      if (!columns) return;

      const tabs = [...columns.querySelectorAll('[data-profile-tab]')];
      const panels = [...columns.querySelectorAll('[data-profile-panel]')];
      const content = columns.querySelector('.profile-tab-content');
      const scrollAreas = [columns.querySelector('.profile-identity'), content];
      const desktop = window.matchMedia('(min-width: 768px)');

      function atBottom(area) {
        return area.scrollHeight - area.clientHeight - area.scrollTop <= 2;
      }

      function updateScrollBehavior() {
        const complete = scrollAreas.every(atBottom);
        scrollAreas.forEach(area => {
          area.style.overscrollBehaviorY = desktop.matches && !complete ? 'contain' : 'auto';
        });
      }

      function scrollTogether(delta) {
        if (delta < 0 && window.scrollY > 0) {
          const pageDelta = Math.max(delta, -window.scrollY);
          window.scrollBy(0, pageDelta);
          delta -= pageDelta;
        }

        const consumed = Math.max(...scrollAreas.map(area => {
          const previous = area.scrollTop;
          area.scrollTop += delta;
          return Math.abs(area.scrollTop - previous);
        }));

        if (delta > 0 && scrollAreas.every(atBottom) && consumed < delta) {
          window.scrollBy(0, delta - consumed);
        }
        updateScrollBehavior();
      }

      function resizeColumns() {
        const top = columns.getBoundingClientRect().top + window.scrollY;
        columns.style.setProperty('--profile-columns-height', Math.max(240, window.innerHeight - top) + 'px');
        updateScrollBehavior();
      }

      function activateTab(key) {
        if (!panels.some(panel => panel.dataset.profilePanel === key)) return;
        panels.forEach(panel => { panel.hidden = panel.dataset.profilePanel !== key; });
        tabs.forEach(tab => {
          const active = tab.dataset.profileTab === key;
          tab.classList.toggle('active', active);
          if (active) tab.setAttribute('aria-current', 'page');
          else tab.removeAttribute('aria-current');
        });
        content.scrollTop = 0;
        window.scrollTo(0, 0);
        resizeColumns();
      }

      tabs.forEach(tab => tab.addEventListener('click', event => {
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (!tab.classList.contains('active')) {
          window.history.pushState(null, '', tab.href);
          activateTab(tab.dataset.profileTab);
        }
      }));

      window.addEventListener('popstate', () => {
        activateTab(new URL(window.location.href).searchParams.get('tab') || 'account');
      });

      scrollAreas.forEach(area => {
        area.addEventListener('scroll', updateScrollBehavior, { passive: true });
        area.addEventListener('wheel', event => {
          if (!desktop.matches || !event.cancelable || event.ctrlKey || event.deltaY === 0 || Math.abs(event.deltaX) > Math.abs(event.deltaY)) return;
          const unit = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? area.clientHeight : 1;
          event.preventDefault();
          scrollTogether(event.deltaY * unit);
        }, { passive: false });
        area.addEventListener('keydown', event => {
          if (!desktop.matches || event.target !== area || event.ctrlKey || event.metaKey || event.altKey) return;
          const page = area.clientHeight;
          const distances = { ArrowDown: 40, ArrowUp: -40, PageDown: page, PageUp: -page };
          if (!(event.key in distances)) return;
          event.preventDefault();
          scrollTogether(distances[event.key]);
        });
      });

      resizeColumns();
      window.addEventListener('resize', resizeColumns);
      window.addEventListener('load', resizeColumns);
    })();
  </script>
@endsection
@endif
