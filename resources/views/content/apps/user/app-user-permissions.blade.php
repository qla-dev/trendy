@extends('layouts/contentLayoutMaster')

@section('title', 'Permisije korisnika')

@section('content_header_right')
  <a class="btn btn-outline-secondary" href="{{ route('app-user-list') }}">Nazad na korisnike</a>
@endsection

@section('content')
  <a class="btn btn-outline-secondary d-md-none mb-1" href="{{ route('app-user-list') }}">Nazad na korisnike</a>
  <div class="card">
    <div class="card-body">
      <h4 class="card-title">CNC ponude</h4>
      <p>{{ $user->name }} · {{ $user->username }}</p>
      @if(session('status'))<p class="text-success" role="status">{{ session('status') }}</p>@endif
      @if(!$available)
        <p class="mb-0">CNC povezivanje trenutno nije dostupno.</p>
      @elseif($profile?->isAdmin())
        <p class="mb-0">Ovaj korisnik ima zaštićeni administratorski CNC profil.</p>
      @else
        <form method="post" action="{{ route('app-user-permissions.update', $user) }}">
          @csrf
          @method('PUT')
          <input type="hidden" name="enabled" value="0">
          <div class="form-check form-switch mb-1">
            <input class="form-check-input" type="checkbox" role="switch" id="cnc-enabled" name="enabled" value="1" @checked(old('enabled', $profile?->aktivan))>
            <label class="form-check-label" for="cnc-enabled">Dozvoli pristup CNC ponudama</label>
          </div>
          @if($profile)
            <p class="text-muted">Povezani CNC profil: {{ $profile->ime_prezime }}</p>
          @else
            @if($unlinkedProfiles->isNotEmpty())
              <div class="mb-1">
                <label class="form-label" for="cnc-profile">CNC profil</label>
                <select class="form-select" name="cnc_profile_id" id="cnc-profile">
                  <option value="">Kreiraj novi CNC profil</option>
                  @foreach($unlinkedProfiles as $unlinkedProfile)
                    <option value="{{ $unlinkedProfile->id }}" @selected(old('cnc_profile_id') == $unlinkedProfile->id)>{{ $unlinkedProfile->ime_prezime }} · {{ $unlinkedProfile->email }}</option>
                  @endforeach
                </select>
              </div>
            @endif
            <p class="text-muted">Novi CNC profil dobija dozvolu za pregled ponuda. Dodatne dozvole uređuju se u CNC ponudama.</p>
          @endif
          @foreach($errors->all() as $error)
            <p class="text-danger" role="alert">{{ $error }}</p>
          @endforeach
          <button class="btn btn-primary" type="submit">Sačuvaj permisije</button>
        </form>
      @endif
    </div>
  </div>
@endsection
