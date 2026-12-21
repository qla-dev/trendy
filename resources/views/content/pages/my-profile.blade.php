@extends('layouts/contentLayoutMaster')
@section('title', 'Profil')
@section('content')
<div class="card col-lg-6">
  <div class="card-body">
    <h1 class="h3">Profil</h1>
    <p>{{ $user->name }} · {{ $user->username }}</p>
    @if ($user->username === 'qla.dev')
      @php($pantheonTest = session(\App\Http\Middleware\UseTrendyTestDatabase::SESSION_KEY, false))
      <form class="mb-2 border-bottom pb-2" method="post" action="{{ route('profile.pantheon') }}">
        @csrf
        <h2 class="h5">Pantheon baza</h2>
        @if (request()->attributes->get('trendy_pantheon_unavailable'))
          <p class="text-danger" role="alert">Testna baza nije dostupna. Isključite prekidač za povratak na produkciju.</p>
        @else
          <p>Aktivna baza <strong>{{ config('database.connections.sqlsrv.database') }}</strong></p>
        @endif
        <input type="hidden" name="pantheon_database" value="production">
        <div class="form-check form-switch mb-1">
          <input class="form-check-input" type="checkbox" role="switch" id="pantheon-test"
            name="pantheon_database" value="test" @if ($pantheonTest) checked @endif>
          <label class="form-check-label" for="pantheon-test">Koristi testnu produkciju</label>
        </div>
        @error('pantheon_database')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
        <button type="submit" class="btn btn-outline-primary">Sačuvaj izbor</button>
      </form>
    @endif
    <h2 class="h5">Promjena lozinke</h2>
    @if (session('status'))<p role="status">{{ session('status') }}</p>@endif
    <form method="post" action="{{ route('profile.password') }}">
      @csrf
      @foreach (['current_password' => 'Trenutna lozinka', 'password' => 'Nova lozinka', 'password_confirmation' => 'Potvrdi novu lozinku'] as $field => $label)
        <div class="mb-1">
          <label class="form-label" for="{{ $field }}">{{ $label }}</label>
          <input class="form-control" type="password" id="{{ $field }}" name="{{ $field }}" required
            autocomplete="{{ $field === 'current_password' ? 'current-password' : 'new-password' }}">
          @error($field)<span class="text-danger" role="alert">{{ $message }}</span>@enderror
        </div>
      @endforeach
      <button type="submit" class="btn btn-primary">Promijeni lozinku</button>
    </form>
  </div>
</div>
@endsection
