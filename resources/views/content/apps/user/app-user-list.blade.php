@extends('layouts/contentLayoutMaster')

@section('title', 'Lista Korisnika')

@section('vendor-style')
  {{-- Page Css files --}}
  <link rel="stylesheet" href="{{ asset(mix('vendors/css/forms/select/select2.min.css')) }}">
  <link rel="stylesheet" href="{{ asset(mix('vendors/css/tables/datatable/dataTables.bootstrap5.min.css')) }}">
  <link rel="stylesheet" href="{{ asset(mix('vendors/css/tables/datatable/responsive.bootstrap5.min.css')) }}">
  <link rel="stylesheet" href="{{ asset(mix('vendors/css/tables/datatable/buttons.bootstrap5.min.css')) }}">
  <link rel="stylesheet" href="{{ asset(mix('vendors/css/tables/datatable/rowGroup.bootstrap5.min.css')) }}">
@endsection

@section('page-style')
  {{-- Page Css files --}}
  <link rel="stylesheet" href="{{ asset(mix('css/base/plugins/forms/form-validation.css')) }}">
  <style>
    .content-header {
      margin-top: -6px;
      margin-bottom: 4px;
    }

    .content-header-title {
      margin-top: 5px;
    }

    .user-list-table.table tbody tr:hover > * {
      background-color: #f8f8fc;
    }

    .user-list-action-cell {
      width: 1% !important;
      position: sticky !important;
      right: 0 !important;
      z-index: 10 !important;
      background: #ffffff !important;
      background-color: #ffffff !important;
      background-clip: border-box !important;
      opacity: 1 !important;
      isolation: isolate !important;
      box-shadow: none !important;
      border-left: 1px solid #ebe9f1 !important;
      white-space: nowrap;
    }

    .user-list-table thead .user-list-action-cell {
      z-index: 11 !important;
      background: #f8f8fa !important;
      background-color: #f8f8fa !important;
      box-shadow: none !important;
    }

    .user-list-table.table tbody tr:hover > .user-list-action-cell {
      background: #f8f8fc !important;
      background-color: #f8f8fc !important;
      box-shadow: none !important;
    }

    .dark-layout .user-list-table.table tbody tr:hover > *,
    .semi-dark-layout .user-list-table.table tbody tr:hover > * {
      background-color: #36405a !important;
    }

    .dark-layout .user-list-table .user-list-action-cell,
    .semi-dark-layout .user-list-table .user-list-action-cell,
    body.dark-layout .user-list-table .user-list-action-cell,
    body.semi-dark-layout .user-list-table .user-list-action-cell {
      background: #283046 !important;
      background-color: #283046 !important;
      border-left-color: rgba(184, 190, 220, 0.22) !important;
    }

    .dark-layout .user-list-table thead .user-list-action-cell,
    .semi-dark-layout .user-list-table thead .user-list-action-cell,
    body.dark-layout .user-list-table thead .user-list-action-cell,
    body.semi-dark-layout .user-list-table thead .user-list-action-cell {
      background: #2f3854 !important;
      background-color: #2f3854 !important;
    }

    .dark-layout .user-list-table.table tbody tr:hover > .user-list-action-cell,
    .semi-dark-layout .user-list-table.table tbody tr:hover > .user-list-action-cell,
    body.dark-layout .user-list-table.table tbody tr:hover > .user-list-action-cell,
    body.semi-dark-layout .user-list-table.table tbody tr:hover > .user-list-action-cell {
      background: #36405a !important;
      background-color: #36405a !important;
    }

    .user-role-change:hover,
    .user-role-change:focus-visible {
      text-decoration: underline;
    }
  </style>
@endsection

@section('content_header_right')
  <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
    <i data-feather="plus" class="me-50"></i> Dodaj Korisnika
  </button>
@endsection

@section('content')
<!-- users list start -->
<section class="app-user-list">
  <div class="row">
    <div class="col-lg-3 col-sm-6">
      <div class="card">
        <div class="card-body d-flex align-items-center justify-content-between">
          <div>
            <h3 class="fw-bolder mb-75">{{ $users->count() }}</h3>
            <span>Ukupno Korisnika</span>
          </div>
          <div class="avatar bg-light-primary p-50">
            <span class="avatar-content">
              <i data-feather="user" class="font-medium-4"></i>
            </span>
          </div>
        </div>
      </div>
    </div>
    <div class="col-lg-3 col-sm-6">
      <div class="card">
        <div class="card-body d-flex align-items-center justify-content-between">
          <div>
            <h3 class="fw-bolder mb-75">{{ $users->where('role', 'admin')->count() }}</h3>
            <span>Administratori</span>
          </div>
          <div class="avatar bg-light-danger p-50">
            <span class="avatar-content">
              <i data-feather="user-check" class="font-medium-4"></i>
            </span>
          </div>
        </div>
      </div>
    </div>
    <div class="col-lg-3 col-sm-6">
      <div class="card">
        <div class="card-body d-flex align-items-center justify-content-between">
          <div>
            <h3 class="fw-bolder mb-75">{{ $users->where('role', 'user')->count() }}</h3>
            <span>Korisnici</span>
          </div>
          <div class="avatar bg-light-success p-50">
            <span class="avatar-content">
              <i data-feather="users" class="font-medium-4"></i>
            </span>
          </div>
        </div>
      </div>
    </div>
    <div class="col-lg-3 col-sm-6">
      <div class="card">
        <div class="card-body d-flex align-items-center justify-content-between">
          <div>
            <h3 class="fw-bolder mb-75">{{ $users->where('created_at', '>=', now()->subMonth())->count() }}</h3>
            <span>Novi ovaj mjesec</span>
          </div>
          <div class="avatar bg-light-warning p-50">
            <span class="avatar-content">
              <i data-feather="user-plus" class="font-medium-4"></i>
            </span>
          </div>
        </div>
      </div>
    </div>
  </div>
  <!-- list and filter start -->
  <div class="card">
    <div class="card-header border-bottom">
      <h4 class="card-title">Lista Korisnika</h4>
    </div>
    <div class="card-datatable table-responsive pt-0">
      <table class="user-list-table table" data-profile-url="{{ url('app/user/view/account') }}" data-permissions-url="{{ url('app/user') }}">
        <thead class="table-light">
          <tr>
            <th>Avatar</th>
            <th>Ime i Prezime</th>
            <th>Korisničko ime</th>
            <th>Email</th>
            <th>Uloga</th>
            <th>Datum Kreiranja</th>
            <th class="text-end user-list-action-cell">Akcije</th>
          </tr>
        </thead>
        <tbody>
          <!-- Data will be loaded via DataTables -->
        </tbody>
      </table>
    </div>
  </div>
  <!-- list and filter end -->
</section>
<!-- users list ends -->

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="addUserModalLabel">Dodaj Novog Korisnika</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <form id="addUserForm" action="{{ route('app-user-store') }}" method="POST" autocomplete="off">
        @csrf
        <div class="modal-body">
          <div class="row">
            <div class="col-md-6 mb-1">
              <label class="form-label" for="name">Ime i Prezime</label>
              <input type="text" class="form-control @error('name') is-invalid @enderror" id="name" name="name" value="{{ old('name') }}" autocomplete="off" required>
              @error('name')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>
            <div class="col-md-6 mb-1">
              <label class="form-label" for="username">Korisničko ime</label>
              <input type="text" class="form-control @error('username') is-invalid @enderror" id="username" name="username" value="{{ old('username') }}" autocomplete="off" required>
              @error('username')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>
          </div>
          <div class="row">
            <div class="col-md-12 mb-1">
              <label class="form-label" for="email">Email</label>
              <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email') }}" autocomplete="off">
              @error('email')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>
          </div>
          <div class="row">
            <div class="col-md-6 mb-1">
              <label class="form-label" for="password">Lozinka</label>
              <input type="password" class="form-control @error('password') is-invalid @enderror" id="password" name="password" autocomplete="new-password" required>
              @error('password')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>
            <div class="col-md-6 mb-1">
              <label class="form-label" for="password_confirmation">Potvrdi Lozinku</label>
              <input type="password" class="form-control" id="password_confirmation" name="password_confirmation" autocomplete="new-password" required>
              <div class="form-text d-none" id="password-match-feedback"></div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-12 mb-1">
              <label class="form-label" for="role">Uloga</label>
              @if($canManageRoles)
                <select class="form-select @error('role') is-invalid @enderror" id="role" name="role" required>
                  <option value="">Odaberite ulogu</option>
                  @foreach($roleOptions as $value => $label)
                    <option value="{{ $value }}" {{ old('role') === $value ? 'selected' : '' }}>{{ $label }}</option>
                  @endforeach
                </select>
              @else
                <input type="text" class="form-control" value="Korisnik" disabled>
              @endif
              @error('role')
                <div class="invalid-feedback">{{ $message }}</div>
              @enderror
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Odustani</button>
          <button type="submit" class="btn btn-primary">Dodaj Korisnika</button>
        </div>
      </form>
    </div>
  </div>
</div>

@if($canManageRoles)
<div class="modal fade" id="changeUserRoleModal" tabindex="-1" aria-labelledby="changeUserRoleModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="changeUserRoleModalLabel">Promijeni ulogu korisnika</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
      </div>
      <form id="changeUserRoleForm" method="POST">
        @csrf
        @method('PATCH')
        <div class="modal-body">
          <p class="mb-1">Korisnik: <strong id="changeUserRoleName"></strong></p>
          <label class="form-label" for="changeUserRoleSelect">Uloga</label>
          <select class="form-select" id="changeUserRoleSelect" name="role" required>
            @foreach($roleOptions as $value => $label)
              <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
          </select>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Odustani</button>
          <button type="submit" class="btn btn-primary">Sačuvaj ulogu</button>
        </div>
      </form>
    </div>
  </div>
</div>
@endif

<!-- Delete User Form -->
<form id="deleteUserForm" method="POST" style="display: none;">
  @csrf
  @method('DELETE')
</form>
@endsection

@section('vendor-script')
  {{-- Vendor js files --}}
  <script src="{{ asset(mix('vendors/js/forms/select/select2.full.min.js')) }}"></script>
  <script src="{{ asset(mix('vendors/js/tables/datatable/jquery.dataTables.min.js')) }}"></script>
  <script src="{{ asset(mix('vendors/js/tables/datatable/dataTables.bootstrap5.min.js')) }}"></script>
  <script src="{{ asset(mix('vendors/js/tables/datatable/dataTables.responsive.min.js')) }}"></script>
  <script src="{{ asset(mix('vendors/js/tables/datatable/responsive.bootstrap5.js')) }}"></script>
  <script src="{{ asset(mix('vendors/js/tables/datatable/datatables.buttons.min.js')) }}"></script>
  <script src="{{ asset(mix('vendors/js/tables/datatable/buttons.bootstrap5.min.js')) }}"></script>
  <script src="{{ asset(mix('vendors/js/tables/datatable/datatables.checkboxes.min.js')) }}"></script>
  <script src="{{ asset(mix('vendors/js/tables/datatable/buttons.html5.min.js')) }}"></script>
  <script src="{{ asset(mix('vendors/js/tables/datatable/buttons.print.min.js')) }}"></script>
  <script src="{{ asset(mix('vendors/js/tables/datatable/dataTables.rowGroup.min.js')) }}"></script>
  <script src="{{ asset(mix('vendors/js/forms/validation/jquery.validate.min.js')) }}"></script>
@endsection

@section('page-script')
  {{-- Page js files --}}
  <script src="{{ asset(mix('js/scripts/pages/app-user-list.js')) }}?v=7"></script>
  <script>
    function deleteUser(userId) {
      if (confirm('Da li ste sigurni da želite obrisati ovog korisnika? Ova akcija se ne može poništiti.')) {
        const form = document.getElementById('deleteUserForm');
        form.action = '{{ url("app/user") }}/' + userId;
        form.submit();
      }
    }

    // Auto-open modal if there are validation errors
    @if($errors->any())
      $(document).ready(function() {
        $('#addUserModal').modal('show');
      });
    @endif

    @if($canManageRoles)
      document.getElementById('changeUserRoleModal').addEventListener('show.bs.modal', function(event) {
        const button = event.relatedTarget;
        if (!button) return;
        document.getElementById('changeUserRoleName').textContent = button.dataset.userName || '';
        document.getElementById('changeUserRoleSelect').value = button.dataset.currentRole || '';
        document.getElementById('changeUserRoleForm').action = @json(url('app/user')) + '/' + encodeURIComponent(button.dataset.userId) + '/role';
      });
    @endif

    // Pass users data from Blade to JavaScript
    window.usersData = @json($usersData);
    window.userRoleLabels = @json($roleOptions);
    window.canManageRoles = @json($canManageRoles);
  </script>
@endsection
