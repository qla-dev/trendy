@php
  $showAiHistoryQuickLink = Auth::check()
    && method_exists(Auth::user(), 'canAccessAiOrderModule')
    && Auth::user()->canAccessAiOrderModule();
  $aiTokenNavCountDisplay = (string) ($aiTokenNavbarCountDisplay ?? '0');
  $showSaraAi = Auth::user()?->canAccessSaraAi() === true;
@endphp

<style>
  .navbar-ai-token-link {
    padding-left: 0.2rem !important;
    padding-right: 0.2rem !important;
  }

  .navbar-ai-token-pill {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    min-height: 2.7rem;
    padding: 0.38rem 0.8rem;
    border-radius: 1rem;
    background: rgba(255, 255, 255, 0.95);
    box-shadow: 0 10px 24px rgba(34, 41, 47, 0.08);
    transition: transform 0.16s ease, box-shadow 0.16s ease;
  }

  .navbar-ai-token-pill:hover,
  .navbar-ai-token-link:focus .navbar-ai-token-pill {
    transform: translateY(-1px);
    box-shadow: 0 14px 28px rgba(34, 41, 47, 0.12);
  }

  .navbar-ai-token-pill.is-updating {
    animation: navbar-ai-token-pill-pulse 0.45s ease;
  }

  .navbar-ai-token-pill__icon {
    position: relative;
    display: inline-grid;
    width: 1.3rem;
    height: 1.35rem;
    place-items: center;
    flex: 0 0 auto;
  }

  .navbar-ai-token-pill__label,
  .navbar-ai-token-pill__divider {
    display: inline-flex;
    align-items: center;
    line-height: 1;
    color: #6e7f91;
    font-size: 0.92rem;
    font-weight: 600;
  }

  .navbar-ai-token-pill__divider {
    opacity: 0.7;
  }

  .navbar-ai-token-pill__value {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2.2rem;
    font-size: 1rem;
    font-weight: 700;
    line-height: 1;
    color: #4b5d78;
  }

  .navbar-ai-token-pill__delta {
    position: absolute;
    right: 0.7rem;
    top: -0.1rem;
    pointer-events: none;
    color: #16a34a;
    font-size: 0.86rem;
    font-weight: 700;
    line-height: 1;
    opacity: 0;
    text-shadow: 0 3px 10px rgba(22, 163, 74, 0.18);
    animation: navbar-ai-token-delta-float 1.1s ease-out forwards;
  }

  .navbar-ai-token-coin {
    position: absolute;
    width: 0.95rem;
    height: 0.42rem;
    border-radius: 999px;
    background: linear-gradient(180deg, #ffd86f 0%, #f5b301 100%);
    box-shadow:
      inset 0 1px 0 rgba(255, 255, 255, 0.5),
      0 2px 4px rgba(196, 140, 0, 0.2);
  }

  .navbar-ai-token-coin::after {
    content: "";
    position: absolute;
    inset: 0.09rem 0.12rem;
    border-radius: 999px;
    border: 1px solid rgba(160, 110, 0, 0.18);
  }

  .navbar-ai-token-coin--top {
    transform: translateY(-0.34rem);
  }

  .navbar-ai-token-coin--mid {
    width: 1.05rem;
  }

  .navbar-ai-token-coin--bottom {
    transform: translateY(0.34rem);
  }

  .dark-layout .navbar-ai-token-pill,
  .semi-dark-layout .navbar-ai-token-pill {
    background: rgba(40, 48, 70, 0.92);
    box-shadow: 0 12px 24px rgba(9, 13, 23, 0.24);
  }

  .dark-layout .navbar-ai-token-pill__value,
  .semi-dark-layout .navbar-ai-token-pill__value {
    color: #ffffff;
  }

  .dark-layout .navbar-ai-token-pill__delta,
  .semi-dark-layout .navbar-ai-token-pill__delta {
    color: #4ade80;
    text-shadow: 0 3px 10px rgba(74, 222, 128, 0.22);
  }

  @keyframes navbar-ai-token-delta-float {
    0% {
      opacity: 0;
      transform: translateY(8px) scale(0.96);
    }

    15% {
      opacity: 1;
    }

    100% {
      opacity: 0;
      transform: translateY(-20px) scale(1.03);
    }
  }

  @keyframes navbar-ai-token-pill-pulse {
    0% {
      transform: translateY(0) scale(1);
    }

    50% {
      transform: translateY(-1px) scale(1.035);
    }

    100% {
      transform: translateY(0) scale(1);
    }
  }

  .dark-layout .navbar-ai-token-pill__label,
  .dark-layout .navbar-ai-token-pill__divider,
  .semi-dark-layout .navbar-ai-token-pill__label,
  .semi-dark-layout .navbar-ai-token-pill__divider {
    color: #dbe6f5;
  }

  @media (max-width: 767.98px) {
    .navbar-ai-token-link {
      padding-left: 0.1rem !important;
      padding-right: 0.1rem !important;
    }

    .navbar-ai-token-pill {
      min-height: 2.3rem;
      padding: 0.3rem 0.6rem;
      border-radius: 0.85rem;
      gap: 0.35rem;
    }

    .navbar-ai-token-pill__value {
      min-width: 0;
      font-size: 0.92rem;
    }
  }
</style>

@if ($configData['mainLayoutType'] === 'horizontal' && isset($configData['mainLayoutType']))
  <nav
    class="header-navbar navbar-expand-lg navbar navbar-fixed align-items-center navbar-shadow navbar-brand-center {{ $configData['navbarColor'] }}"
    data-nav="brand-center">
    <div class="navbar-header d-xl-block d-none">
      <ul class="nav navbar-nav">
        <li class="nav-item">
          <a class="navbar-brand" href="{{ url('/') }}">
            <span class="brand-logo">
              <svg viewbox="0 0 139 95" version="1.1" xmlns="http://www.w3.org/2000/svg"
                xmlns:xlink="http://www.w3.org/1999/xlink" height="24">
                <defs>
                  <lineargradient id="linearGradient-1" x1="100%" y1="10.5120544%" x2="50%" y2="89.4879456%">
                    <stop stop-color="#000000" offset="0%"></stop>
                    <stop stop-color="#FFFFFF" offset="100%"></stop>
                  </lineargradient>
                  <lineargradient id="linearGradient-2" x1="64.0437835%" y1="46.3276743%" x2="37.373316%" y2="100%">
                    <stop stop-color="#EEEEEE" stop-opacity="0" offset="0%"></stop>
                    <stop stop-color="#FFFFFF" offset="100%"></stop>
                  </lineargradient>
                </defs>
                <g id="Page-1" stroke="none" stroke-width="1" fill="none" fill-rule="evenodd">
                  <g id="Artboard" transform="translate(-400.000000, -178.000000)">
                    <g id="Group" transform="translate(400.000000, 178.000000)">
                      <path class="text-primary" id="Path"
                        d="M-5.68434189e-14,2.84217094e-14 L39.1816085,2.84217094e-14 L69.3453773,32.2519224 L101.428699,2.84217094e-14 L138.784583,2.84217094e-14 L138.784199,29.8015838 C137.958931,37.3510206 135.784352,42.5567762 132.260463,45.4188507 C128.736573,48.2809251 112.33867,64.5239941 83.0667527,94.1480575 L56.2750821,94.1480575 L6.71554594,44.4188507 C2.46876683,39.9813776 0.345377275,35.1089553 0.345377275,29.8015838 C0.345377275,24.4942122 0.230251516,14.560351 -5.68434189e-14,2.84217094e-14 Z"
                        style="fill:currentColor"></path>
                      <path id="Path1"
                        d="M69.3453773,32.2519224 L101.428699,1.42108547e-14 L138.784583,1.42108547e-14 L138.784199,29.8015838 C137.958931,37.3510206 135.784352,42.5567762 132.260463,45.4188507 C128.736573,48.2809251 112.33867,64.5239941 83.0667527,94.1480575 L56.2750821,94.1480575 L32.8435758,70.5039241 L69.3453773,32.2519224 Z"
                        fill="url(#linearGradient-1)" opacity="0.2"></path>
                      <polygon id="Path-2" fill="#000000" opacity="0.049999997"
                        points="69.3922914 32.4202615 32.8435758 70.5039241 54.0490008 16.1851325"></polygon>
                      <polygon id="Path-21" fill="#000000" opacity="0.099999994"
                        points="69.3922914 32.4202615 32.8435758 70.5039241 58.3683556 20.7402338"></polygon>
                      <polygon id="Path-3" fill="url(#linearGradient-2)" opacity="0.099999994"
                        points="101.428699 0 83.0667527 94.1480575 130.378721 47.0740288"></polygon>
                    </g>
                  </g>
                </g>
              </svg></span>
            <h2 class="brand-text mb-0 {{ in_array($configData['theme'] ?? 'light', ['dark', 'semi-dark']) ? 'text-white' : '' }}">eNalog.app</h2>
          </a>
        </li>
      </ul>
    </div>
  @else
    <nav
      class="header-navbar navbar navbar-expand-lg align-items-center {{ $configData['navbarClass'] }} navbar-light navbar-shadow {{ $configData['navbarColor'] }} {{ $configData['layoutWidth'] === 'boxed' && $configData['verticalMenuNavbarType'] === 'navbar-floating'? '': '' }}">
@endif
<div class="navbar-container d-flex content">
  <div class="bookmark-wrapper d-flex align-items-center">
    <ul class="nav navbar-nav d-xl-none align-items-center">
      <li class="nav-item"><a class="nav-link menu-toggle" href="javascript:void(0);"><i class="ficon"
            data-feather="menu"></i></a></li>
      <li class="nav-item d-md-none">
        <a class="nav-link" href="{{ url('app/invoice/preview') }}"
          data-bs-toggle="tooltip" data-bs-placement="bottom" title="Skeniraj nalog" aria-label="Skeniraj nalog"><i class="ficon"
            data-feather="camera"></i></a>
      </li>
    </ul>
    <ul class="nav navbar-nav bookmark-icons">
      @if (Auth::check() && Auth::user()->role === 'admin')
        <li class="nav-item d-none d-md-block"><a class="nav-link" href="{{ url('/') }}"
            data-bs-toggle="tooltip" data-bs-placement="bottom" title="Dashboard"><i class="ficon"
              data-feather="home"></i></a></li>
      @endif
      @if (!(Auth::check() && (Auth::user()->hasRegularUserJurisdiction() || Auth::user()->hasRole(\App\Models\User::ROLE_SUPPLIER))))
        <li class="nav-item d-none d-md-block"><a class="nav-link" href="{{ url('app/calendar') }}"
            data-bs-toggle="tooltip" data-bs-placement="bottom" title="Kalendar"><i class="ficon"
              data-feather="calendar"></i></a></li>
      @endif
      @if (!Auth::check() || !Auth::user()->hasRole(\App\Models\User::ROLE_SUPPLIER))
      <li class="nav-item d-none d-md-block"><a class="nav-link" href="{{ url('app/invoice/preview') }}"
          data-bs-toggle="tooltip" data-bs-placement="bottom" title="Skeniraj nalog"><i class="ficon"
            data-feather="camera"></i></a></li>
      @endif
    </ul>
  </div>
  <ul class="nav navbar-nav align-items-center ms-auto">
    @if ($showSaraAi)
      <li class="nav-item">
        <a id="sara-ai-launcher" class="nav-link navbar-ai-token-link" href="{{ route('sara-ai.index') }}"
          title="Pitaj SaraAI" aria-label="Pitaj SaraAI" @if (request()->routeIs('sara-ai.index')) aria-current="page" @endif>
          <span class="navbar-ai-token-pill">
            <span class="navbar-ai-token-pill__icon" aria-hidden="true">
              <svg class="navbar-ai-token-pill__label" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M12 8V4H8"/><rect x="4" y="8" width="16" height="12" rx="2"/><path d="M2 14h2m16 0h2m-7-1v2m-6-2v2"/>
              </svg>
            </span>
            <span class="navbar-ai-token-pill__label d-none d-md-inline-flex text-nowrap">Pitaj SaraAI</span>
          </span>
        </a>
      </li>
    @endif
    @if ($showAiHistoryQuickLink)
      <li class="nav-item">
        <a
          class="nav-link navbar-ai-token-link"
          href="{{ route('app-ai-token-history') }}"
          data-bs-toggle="tooltip"
          data-bs-placement="bottom"
          title="Historija potrošnje"
          aria-label="Historija potrošnje">
          <span class="navbar-ai-token-pill">
            <span class="navbar-ai-token-pill__label">Tokeni</span>
            <span class="navbar-ai-token-pill__icon" aria-hidden="true">
              <span class="navbar-ai-token-coin navbar-ai-token-coin--top"></span>
              <span class="navbar-ai-token-coin navbar-ai-token-coin--mid"></span>
              <span class="navbar-ai-token-coin navbar-ai-token-coin--bottom"></span>
            </span>
            <span class="navbar-ai-token-pill__divider" aria-hidden="true">|</span>
            <span
              class="navbar-ai-token-pill__value"
              data-ai-token-count="{{ (int) ($aiTokenNavbarCount ?? 0) }}"
              aria-live="polite">{{ $aiTokenNavCountDisplay }}</span>
          </span>
        </a>
      </li>
    @endif
    <li class="nav-item d-none d-md-block"><a class="nav-link nav-link-style"><i class="ficon"
          data-feather="{{ $configData['theme'] === 'dark' ? 'sun' : 'moon' }}"></i></a></li>
    @if (!(Auth::check() && (Auth::user()->hasRegularUserJurisdiction() || Auth::user()->hasRole(\App\Models\User::ROLE_SUPPLIER))))
      <li class="nav-item nav-search"><a class="nav-link nav-link-search"><i class="ficon"
          data-feather="search"></i></a>
      <div class="search-input">
        <div class="search-input-icon"><i data-feather="search"></i></div>
        <input class="form-control input" type="text" placeholder="Istraži eNalog.app..." tabindex="-1" data-search="search">
        <div class="search-input-close"><i data-feather="x"></i></div>
        <ul class="search-list search-list-main"></ul>
      </div>
      </li>
    @endif
    <li class="nav-item dropdown dropdown-user">
      <a class="nav-link dropdown-toggle dropdown-user-link" id="dropdown-user" href="javascript:void(0);"
        data-bs-toggle="dropdown" aria-haspopup="true">
        <div class="user-nav d-sm-flex d-none">
          <span class="user-name fw-bolder">
            @if (Auth::check())
              {{ Auth::user()->name }}
            @else
              John Doe
            @endif
          </span>
          <span class="user-status">
          @if(Auth::user()->role === 'admin')
            ADMIN
          @elseif(Auth::user()->role === 'user')
            KORISNIK
          @else
            {{ strtoupper(Auth::user()->role ?? '') }}
          @endif
          </span>
        </div>
        @php
          $navbarAvatarImage = strtolower((string) optional(Auth::user())->username) === 'admin'
            ? 'avatar-s-22.jpg'
            : 'avatar-s-11.jpg';
        @endphp
        <span class="avatar">
          <img class="round"
            src="{{ asset('images/portrait/small/' . $navbarAvatarImage) }}"
            alt="avatar" height="40" width="40">
          <span class="avatar-status-online"></span>
        </span>
      </a>
      <div class="dropdown-menu dropdown-menu-end" aria-labelledby="dropdown-user">
        <div class="dropdown-header d-sm-none py-75">
          <div class="fw-bolder text-body">{{ optional(Auth::user())->name ?: optional(Auth::user())->username ?: 'Korisnik' }}</div>
        </div>
        <h6 class="dropdown-header d-none d-sm-block">Upravljanje profilom</h6>
        <div class="dropdown-divider"></div>
        @if (Auth::user()?->canAccessApplication('enalog'))
          <a class="dropdown-item" href="{{ route('profile.show') }}">
            <i class="me-50" data-feather="user"></i> Profil
          </a>
        @endif

        @if (Auth::check())
          <a class="dropdown-item" href="{{ route('auth.logout') }}"
            onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
            <i class="me-50" data-feather="power"></i> Odjavi se
          </a>
          <form method="POST" id="logout-form" action="{{ route('auth.logout') }}">
            @csrf
          </form>
        @else
          <a class="dropdown-item" href="{{ route('auth-login-cover') }}">
            <i class="me-50" data-feather="log-in"></i> Prijavi se
          </a>
        @endif
      </div>
    </li>
  </ul>
</div>
</nav>

<script>
  (function () {
    const valueNode = document.querySelector('.navbar-ai-token-pill__value[data-ai-token-count]');

    if (!valueNode) {
      return;
    }

    const pill = valueNode.closest('.navbar-ai-token-pill');

    function formatTokenCount(value) {
      return String(Math.max(0, Math.round(Number(value) || 0))).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    function readCurrentTokenCount() {
      const rawValue = Number(valueNode.dataset.aiTokenCount);

      if (Number.isFinite(rawValue)) {
        return Math.max(0, Math.round(rawValue));
      }

      const textValue = Number(String(valueNode.textContent || '').replace(/[^\d]/g, ''));

      return Number.isFinite(textValue) ? Math.max(0, Math.round(textValue)) : 0;
    }

    function animateDelta(delta) {
      if (!pill || delta <= 0) {
        return;
      }

      const deltaNode = document.createElement('span');
      deltaNode.className = 'navbar-ai-token-pill__delta';
      deltaNode.textContent = '+' + formatTokenCount(delta);
      pill.appendChild(deltaNode);

      window.setTimeout(function () {
        deltaNode.remove();
      }, 1150);
    }

    function pulsePill() {
      if (!pill) {
        return;
      }

      pill.classList.remove('is-updating');
      void pill.offsetWidth;
      pill.classList.add('is-updating');

      window.setTimeout(function () {
        pill.classList.remove('is-updating');
      }, 500);
    }

    function applyAiTokenNavbarUpdate(detail) {
      const payload = detail && typeof detail === 'object' ? detail : {};
      const currentValue = readCurrentTokenCount();
      const hasExplicitValue = payload.value !== null
        && payload.value !== undefined
        && payload.value !== ''
        && Number.isFinite(Number(payload.value));
      const nextValueRaw = hasExplicitValue ? Number(payload.value) : null;
      const deltaRaw = Number(payload.delta);
      const delta = Number.isFinite(deltaRaw) ? Math.max(0, Math.round(deltaRaw)) : 0;
      const nextValue = hasExplicitValue
        ? Math.max(0, Math.round(nextValueRaw))
        : currentValue + delta;

      if (nextValue === currentValue && delta <= 0) {
        return;
      }

      valueNode.dataset.aiTokenCount = String(nextValue);
      valueNode.textContent = formatTokenCount(nextValue);
      pulsePill();
      animateDelta(delta > 0 ? delta : Math.max(0, nextValue - currentValue));
    }

    window.updateAiTokenNavbar = applyAiTokenNavbarUpdate;
    window.addEventListener('ai-token-navbar:update', function (event) {
      applyAiTokenNavbarUpdate(event.detail || {});
    });
  })();
</script>

@php
if (!function_exists('flatten_sidebar_menu_items')) {
    function flatten_sidebar_menu_items($items)
    {
        $pages = [];
        foreach ($items as $item) {
            $url = $item->url ?? null;
            if ($url && $url !== '#') {
                $pages[] = [
                    'name' => $item->name ?? '',
                    'url' => url($url),
                    'icon' => $item->icon ?? 'circle',
                ];
            }
            if (isset($item->submenu) && is_array($item->submenu)) {
                $pages = array_merge($pages, flatten_sidebar_menu_items($item->submenu));
            }
        }
        return $pages;
    }
}
$sidebarPages = isset($menuData[0]) ? flatten_sidebar_menu_items($menuData[0]->menu ?? []) : [];
@endphp
<script>
  window.sidebarSearchPages = {!! json_encode($sidebarPages) !!};
</script>

{{-- Search Start Here --}}
<ul class="main-search-list-defaultlist d-none">
      <li class="d-flex align-items-center">
        <a href="javascript:void(0);">
          <h6 class="section-label mt-75 mb-0">Moji dokumenti</h6>
        </a>
      </li>
  <li class="auto-suggestion">
    <a class="d-flex align-items-center justify-content-between w-100" href="{{ url('drive/cloud-docs') }}">
      <div class="d-flex">
        <div class="me-75">
          <img src="{{ asset('images/icons/xls.png') }}" alt="png" height="32">
        </div>
        <div class="search-data">
          <p class="search-data-title mb-0">Two new item submitted</p>
          <small class="text-muted">Marketing Manager</small>
        </div>
      </div>
      <small class="search-data-size me-50 text-muted">&apos;17kb</small>
    </a>
  </li>
  <li class="auto-suggestion">
    <a class="d-flex align-items-center justify-content-between w-100" href="{{ url('drive/cloud-docs') }}">
      <div class="d-flex">
        <div class="me-75">
          <img src="{{ asset('images/icons/jpg.png') }}" alt="png" height="32">
        </div>
        <div class="search-data">
          <p class="search-data-title mb-0">52 JPG file Generated</p>
          <small class="text-muted">FontEnd Developer</small>
        </div>
      </div>
      <small class="search-data-size me-50 text-muted">&apos;11kb</small>
    </a>
  </li>
  <li class="auto-suggestion">
    <a class="d-flex align-items-center justify-content-between w-100" href="{{ url('drive/cloud-docs') }}">
      <div class="d-flex">
        <div class="me-75">
          <img src="{{ asset('images/icons/pdf.png') }}" alt="png" height="32">
        </div>
        <div class="search-data">
          <p class="search-data-title mb-0">25 PDF File Uploaded</p>
          <small class="text-muted">Digital Marketing Manager</small>
        </div>
      </div>
      <small class="search-data-size me-50 text-muted">&apos;150kb</small>
    </a>
  </li>
  <li class="auto-suggestion">
    <a class="d-flex align-items-center justify-content-between w-100" href="{{ url('drive/cloud-docs') }}">
      <div class="d-flex">
        <div class="me-75">
          <img src="{{ asset('images/icons/doc.png') }}" alt="png" height="32">
        </div>
        <div class="search-data">
          <p class="search-data-title mb-0">Anna_Strong.doc</p>
          <small class="text-muted">Web Designer</small>
        </div>
      </div>
      <small class="search-data-size me-50 text-muted">&apos;256kb</small>
    </a>
  </li>
</ul>

{{-- if main search not found! --}}
<ul class="main-search-list-defaultlist-other-list d-none">
  <li class="auto-suggestion justify-content-between">
    <a class="d-flex align-items-center justify-content-between w-100 py-50">
      <div class="d-flex justify-content-start">
        <span class="me-75" data-feather="alert-circle"></span>
        <span>Nema rezultata.</span>
      </div>
    </a>
  </li>
</ul>
{{-- Search Ends --}}
<!-- END: Header-->
@if (request()->attributes->get(\App\Http\Middleware\UseTrendyTestDatabase::SESSION_KEY))
  <a href="{{ route('profile.show') }}" class="position-fixed bottom-0 start-0 m-1 badge bg-warning text-dark" style="z-index: 1050">
    Pantheon · BA_TRENDY_TESTNA
  </a>
@endif
