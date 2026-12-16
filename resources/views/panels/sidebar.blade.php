@php
$configData = Helper::applClasses();
@endphp
<div
  class="main-menu menu-fixed {{ $configData['theme'] === 'dark' || $configData['theme'] === 'semi-dark' ? 'menu-dark' : 'menu-light' }} menu-accordion menu-shadow"
  data-scroll-to-active="true" @hasSection('navigation-items') data-menu-hover="false" @endif>
  <div class="navbar-header">
    <ul class="nav navbar-nav flex-row">
      <li class="nav-item me-auto">
        <a class="navbar-brand d-flex align-items-center" href="{{ url('/') }}">
          <span class="brand-logo">
            <img src="{{ asset('/images/logo/TrendyCNC.png') }}" alt="eNalog.app" height="auto" width="36">
          </span>
          <h2 class="brand-text mb-0 ms-50">eNalog.app</h2>
        </a>
      </li>
      <li class="nav-item nav-toggle">
        <a class="nav-link modern-nav-toggle pe-0" data-toggle="collapse">
          <i class="d-block d-xl-none text-primary toggle-icon font-medium-4" data-feather="x"></i>
          <i class="d-none d-xl-block collapse-toggle-icon font-medium-4 text-primary" data-feather="disc"
            data-ticon="disc"></i>
        </a>
      </li>
    </ul>
  </div>
  <div class="shadow-bottom"></div>
  <div class="main-menu-content">
    <ul class="navigation navigation-main" id="main-menu-navigation" data-menu="menu-navigation">
      {{-- Foreach menu item starts --}}
      @hasSection('navigation-items')
        @yield('navigation-items')
      @elseif (isset($menuData[0]))
        @foreach ($menuData[0]->menu as $menu)
          @if (isset($menu->navheader))
            <li class="navigation-header">
              <span>{{ $menu->navheader }}</span>
              <i data-feather="more-horizontal"></i>
            </li>
          @else
            {{-- Add Custom Class with nav-item --}}
            @php
              $custom_classes = '';
              if (isset($menu->classlist)) {
                  $custom_classes = $menu->classlist;
              }
              $menuIcon = (string) ($menu->icon ?? '');
              $isFontAwesomeIcon = \Illuminate\Support\Str::startsWith($menuIcon, ['fa ', 'fa-', 'fas ', 'far ', 'fal ', 'fab ']);
              $menuIconClass = \Illuminate\Support\Str::startsWith($menuIcon, 'fa-') ? 'fas ' . $menuIcon : $menuIcon;
            @endphp
            <li
              class="nav-item {{ $custom_classes }} {{ ($menu->active ?? (Route::currentRouteName() === $menu->slug)) ? 'active' : '' }}">
              <a href="{{ isset($menu->rawUrl) ? $menu->rawUrl : (isset($menu->url) ? url($menu->url) : 'javascript:void(0)') }}" class="d-flex align-items-center"
                target="{{ isset($menu->newTab) ? '_blank' : '_self' }}">
                @if ($isFontAwesomeIcon)
                  <i class="{{ trim($menuIconClass) }} fa-fw" aria-hidden="true"></i>
                @elseif (($menu->slug ?? '') === 'app-scrap-receipt-documents')
                  <span class="position-relative d-inline-flex align-items-center" aria-hidden="true">
                    <i data-feather="package"></i>
                    <i data-feather="alert-triangle" style="position:absolute;right:-5px;bottom:-5px;width:11px;height:11px"></i>
                  </span>
                @else
                  <i data-feather="{{ $menu->icon }}"></i>
                @endif
                <span class="menu-title text-truncate">{{ $menu->name }}</span>
                @if (isset($menu->badge))
                  <?php $badgeClasses = 'badge rounded-pill badge-light-primary ms-auto me-1'; ?>
                  <span
                    class="{{ isset($menu->badgeClass) ? $menu->badgeClass : $badgeClasses }}">{{ $menu->badge }}</span>
                @endif
              </a>
              @if (isset($menu->submenu))
                @include('panels/submenu', ['menu' => $menu->submenu])
              @endif
            </li>
          @endif
        @endforeach
      @endif
      {{-- Foreach menu item ends --}}
    </ul>
  </div>
</div>
<!-- END: Main Menu-->
