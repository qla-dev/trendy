@extends('layouts/contentLayoutMaster')

@section('title', 'SaraAI | eNalog.app')

@section('navigation-items')
  <li class="navigation-header">
    <span>Opcije</span>
    <i data-feather="more-horizontal"></i>
  </li>
  <li class="nav-item">
    <a class="d-flex align-items-center" href="{{ route('dashboard-ecommerce', [], false) }}" aria-label="Povratak na dashboard">
      <i data-feather="arrow-left" aria-hidden="true"></i>
      <span class="menu-title text-truncate">Povratak</span>
    </a>
  </li>
  <li class="nav-item" id="sara-ai-new-conversation" data-sara-ai-conversation></li>
  <li class="navigation-header">
    <span>Razgovori</span>
    <i data-feather="more-horizontal"></i>
  </li>
@endsection

@section('page-style')
  <style>
    .sara-ai-frame {
      display: block;
      width: 100%;
      height: 100%;
      min-height: 15rem;
      border: 0;
    }

    .main-menu[data-menu-hover="false"] .navigation .sara-ai-nav-status {
      padding: .5rem 1.6rem;
      overflow-wrap: anywhere;
    }

    @media (min-width: 1200px) {
      .menu-collapsed .main-menu[data-menu-hover="false"] .navbar-header .modern-nav-toggle {
        display: block;
      }
      .menu-collapsed .main-menu[data-menu-hover="false"] .navbar-header .navbar-brand {
        margin-left: 0;
      }
      .menu-collapsed .main-menu[data-menu-hover="false"] .navigation .sara-ai-nav-status {
        display: none;
      }
    }
  </style>
@endsection

@section('content')
  <div class="kanban-wrapper">
    <iframe class="sara-ai-frame" title="Razgovor s SaraAI" src="{{ route('sara-ai.frame', [], false) }}"></iframe>
  </div>
@endsection
