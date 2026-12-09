@extends('layouts/contentLayoutMaster')
@section('title', 'Moj profil')
@section('content')
<div class="card col-lg-6"><div class="card-body">
  <h1 class="h3">Moj profil</h1>
  <p>{{ $user->name }} · {{ $user->username }}</p>
  @if ($user->isAdmin())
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
  @endif
</div></div>
@endsection
