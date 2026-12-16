@extends('layouts/contentLayoutMaster')

@section('title', 'Lista Radnih Naloga')

@php
  $canDeleteWorkOrders = (bool) ($canDeleteWorkOrders ?? false);
  $priorityOptions = $priorityOptions ?? app(\App\Services\WorkOrder\DeliveryPriorityOptions::class)->all();
  $invoiceListConfig = [
      'canDeleteWorkOrders' => $canDeleteWorkOrders,
      'deleteUrlTemplate' => (string) ($destroyWorkOrderUrlTemplate ?? ''),
  ];
@endphp

@section('vendor-style')
<link rel="stylesheet" href="{{asset('vendors/css/tables/datatable/dataTables.bootstrap5.min.css')}}">
<link rel="stylesheet" href="{{asset('vendors/css/tables/datatable/extensions/dataTables.checkboxes.css')}}">
<link rel="stylesheet" href="{{asset('vendors/css/tables/datatable/responsive.bootstrap5.min.css')}}">
<link rel="stylesheet" href="{{asset('vendors/css/pickers/flatpickr/flatpickr.min.css')}}">
@endsection

@section('page-style')
<link rel="stylesheet" href="{{asset('css/base/pages/app-invoice-list.css')}}">
<link rel="stylesheet" href="{{asset('css/base/plugins/forms/pickers/form-flat-pickr.css')}}">
<style>
  .invoice-list-wrapper {
    --wo-table-scroll-track: var(--app-scroll-track);
    --wo-table-scroll-thumb: var(--app-scroll-thumb-flat);
    --wo-table-scroll-thumb-hover: var(--app-scroll-thumb-flat-hover);
    --wo-table-scroll-thumb-active: var(--app-scroll-thumb-flat-active);
    --wo-table-scroll-thumb-border: var(--app-scroll-thumb-border);
  }

  body.dark-layout .invoice-list-wrapper,
  body.semi-dark-layout .invoice-list-wrapper,
  .dark-layout .invoice-list-wrapper,
  .semi-dark-layout .invoice-list-wrapper {
    --wo-table-scroll-track: var(--app-scroll-track);
    --wo-table-scroll-thumb: var(--app-scroll-thumb-flat);
    --wo-table-scroll-thumb-hover: var(--app-scroll-thumb-flat-hover);
    --wo-table-scroll-thumb-active: var(--app-scroll-thumb-flat-active);
    --wo-table-scroll-thumb-border: var(--app-scroll-thumb-border);
  }

  .content-header {
    margin-top: -6px;
    margin-bottom: 4px;
  }
  .content-header-title {
    margin-top: 5px;
  }

  .invoice-list-wrapper .card-datatable {
    scrollbar-width: thin;
    scrollbar-color: var(--wo-table-scroll-thumb) var(--wo-table-scroll-track);
    scrollbar-gutter: stable;
  }

  .invoice-list-wrapper .card-datatable::-webkit-scrollbar {
    width: 8px;
    height: 8px;
  }

  .invoice-list-wrapper .card-datatable::-webkit-scrollbar-track {
    background: var(--wo-table-scroll-track);
    border-radius: 999px;
  }

  .invoice-list-wrapper .card-datatable::-webkit-scrollbar-thumb {
    background: var(--wo-table-scroll-thumb);
    border-radius: 999px;
    border: 1px solid var(--wo-table-scroll-thumb-border);
  }

  .invoice-list-wrapper .card-datatable::-webkit-scrollbar-thumb:hover {
    background: var(--wo-table-scroll-thumb-hover);
  }

  .invoice-list-wrapper .card-datatable::-webkit-scrollbar-thumb:active {
    background: var(--wo-table-scroll-thumb-active);
  }

  .invoice-list-wrapper .card-datatable::-webkit-scrollbar-corner {
    background: var(--wo-table-scroll-track);
  }
</style>
@endsection

@section('content')
<section class="invoice-list-wrapper">
  <!-- Main Title -->
  <div class="content-header row">
    <div class="content-header-left col-md-8 col-12 mb-2">
      <div class="row breadcrumbs-top">
        <div class="col-12">
          <h2 class="content-header-title float-start mb-0">Radni nalozi</h2>
        </div>
      </div>
    </div>
    <div class="content-header-right text-md-end col-md-4 col-12 d-md-block d-none">
      <div class="mb-1 breadcrumb-right">
        <button type="button" class="btn btn-primary" id="btn-add">
          <i data-feather="plus" class="me-50"></i> Dodaj radni nalog
        </button>
      </div>
    </div>
  </div>

  <!-- Status Cards Section -->
  <div class="row mb-2">
    <div class="col-12">
      <div class="d-flex status-cards-wrapper">
        <div class="status-card" data-status="svi">
          <div class="status-card-body">
            <div class="status-label">Svi</div>
            <div class="status-count">{{ $statusStats['svi'] ?? 0 }}</div>
          </div>
        </div>
        <div class="status-card" data-status="planiran">
          <div class="status-card-body">
            <div class="status-label">Planiran</div>
            <div class="status-count">{{ $statusStats['planiran'] ?? 0 }}</div>
          </div>
        </div>
        <div class="status-card" data-status="otvoren">
          <div class="status-card-body">
            <div class="status-label">Otvoren</div>
            <div class="status-count">{{ $statusStats['otvoren'] ?? 0 }}</div>
          </div>
        </div>
        <div class="status-card" data-status="rezerviran">
          <div class="status-card-body">
            <div class="status-label">Rezerviran</div>
            <div class="status-count">{{ $statusStats['rezerviran'] ?? 0 }}</div>
          </div>
        </div>
        <div class="status-card" data-status="u_radu">
          <div class="status-card-body">
            <div class="status-label">U radu</div>
            <div class="status-count">{{ $statusStats['u_radu'] ?? 0 }}</div>
          </div>
        </div>
        <div class="status-card" data-status="djelimicno_zakljucen">
          <div class="status-card-body">
            <div class="status-label">Djel. zaključen</div>
            <div class="status-count">{{ $statusStats['djelimicno_zakljucen'] ?? 0 }}</div>
          </div>
        </div>
        <div class="status-card" data-status="zakljucen">
          <div class="status-card-body">
            <div class="status-label">Zaključen</div>
            <div class="status-count">{{ $statusStats['zakljucen'] ?? 0 }}</div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Filtering Section -->
  <div class="card mb-2">
    <div class="card-header d-flex justify-content-between align-items-center">
      <h4 class="mb-0">Filter radnih naloga</h4>
      <div class="d-flex align-items-center flex-wrap gap-2 filter-header-actions">
        <div id="active-filters-container" class="active-filters-container d-none"></div>
        <div id="active-filters-divider" class="active-filters-divider d-none"></div>
        <button type="button" class="btn btn-outline-primary btn-sm" id="btn-toggle-filters" aria-expanded="true">
          <i data-feather="filter" class="me-50"></i> Sakrij filtere
        </button>
        <button type="button" class="btn btn-outline-danger btn-sm" id="btn-delete-filter">
          <i data-feather="trash-2" class="me-50"></i> Obriši filter
        </button>
      </div>
    </div>
    <div class="card-body" id="filters-body">
      <div class="row g-2 mb-2">
        <div class="col-md-3">
          <label class="form-label">Kupac</label>
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i data-feather="search"></i></span>
            <input type="text" class="form-control filter-input" id="filter-kupac" placeholder="Kupac">
          </div>
        </div>
        <div class="col-md-3">
          <label class="form-label">Primatelj</label>
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i data-feather="search"></i></span>
            <input type="text" class="form-control filter-input" id="filter-primatelj" placeholder="Primatelj">
          </div>
        </div>
        <div class="col-md-3">
          <label class="form-label">Proizvod</label>
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i data-feather="search"></i></span>
            <input type="text" class="form-control filter-input" id="filter-proizvod" placeholder="Proizvod">
          </div>
        </div>
        <div class="col-md-3">
          <label class="form-label">Plan. početak od</label>
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i data-feather="calendar"></i></span>
            <input type="text" class="form-control filter-input filter-date-input" id="filter-plan-pocetak-od" placeholder="dd.mm.gggg" autocomplete="off">
          </div>
        </div>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-md-3">
          <label class="form-label">Plan. početak do</label>
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i data-feather="calendar"></i></span>
            <input type="text" class="form-control filter-input filter-date-input" id="filter-plan-pocetak-do" placeholder="dd.mm.gggg" autocomplete="off">
          </div>
        </div>
        <div class="col-md-3">
          <label class="form-label">Plan. kraj od</label>
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i data-feather="calendar"></i></span>
            <input type="text" class="form-control filter-input filter-date-input" id="filter-plan-kraj-od" placeholder="dd.mm.gggg" autocomplete="off">
          </div>
        </div>
        <div class="col-md-3">
          <label class="form-label">Plan. kraj do</label>
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i data-feather="calendar"></i></span>
            <input type="text" class="form-control filter-input filter-date-input" id="filter-plan-kraj-do" placeholder="dd.mm.gggg" autocomplete="off">
          </div>
        </div>
        <div class="col-md-3">
          <label class="form-label">Datum od</label>
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i data-feather="calendar"></i></span>
            <input type="text" class="form-control filter-input filter-date-input" id="filter-datum-od" placeholder="dd.mm.gggg" autocomplete="off">
          </div>
        </div>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-md-3">
          <label class="form-label">RN datum do</label>
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i data-feather="calendar"></i></span>
            <input type="text" class="form-control filter-input filter-date-input" id="filter-datum-do" placeholder="dd.mm.gggg" autocomplete="off">
          </div>
        </div>
        <div class="col-md-3">
          <label class="form-label">Vezni dok.</label>
          <div class="input-group input-group-merge">
            <span class="input-group-text"><i data-feather="search"></i></span>
            <input type="text" class="form-control filter-input" id="filter-vezni-dok" placeholder="Vezni dok.">
          </div>
        </div>
        <div class="col-md-3">
          <label class="form-label">Prioritet</label>
          <select class="form-select filter-input" id="filter-prioritet">
            <option value="">Svi prioriteti</option>
            @foreach (($priorityOptions ?? []) as $priorityOption)
              <option value="{{ $priorityOption['code'] }}">{{ $priorityOption['label'] }}</option>
            @endforeach
          </select>
        </div>
        <div class="col-md-3 d-flex align-items-end">
          <button type="button" class="btn btn-primary w-100" id="btn-filter">
            <i data-feather="filter" class="me-50"></i> Filter
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- Table Section -->
  <div class="card">
    @if(isset($error))
      <div class="alert alert-danger">
        {{ $error }}
      </div>
    @endif
    <div class="card-datatable table-responsive invoice-table-initial-loading">
      <table class="invoice-list-table table">
        <thead>
          <tr>
            <th>#</th>
            <th>Narudžba</th>
            <th>Naziv</th>
            <th>Šifra</th>
            <th>Qty</th>
            <th>Klijent</th>
            <th class="text-truncate">Datum</th>
            <th>Status</th>
            <th>Prioritet</th>
            @if($canDeleteWorkOrders)
              <th class="wo-invoice-list-action-col">Akcija</th>
            @endif
          </tr>
        </thead>
        <tbody>
          <tr class="invoice-table-loading-spacer-row" aria-hidden="true">
            <td colspan="{{ $canDeleteWorkOrders ? 10 : 9 }}"></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</section>

<!-- Pass data to JavaScript -->
<script>
  window.radniNaloziData = @json($radniNalozi ?? []);
  window.statusStats = @json($statusStats ?? []);
  window.invoiceListConfig = @json($invoiceListConfig);
</script>

<!-- Status Cards Styles -->
<style>
  .status-cards-wrapper {
    display: flex;
    flex-wrap: nowrap;
    gap: 14px;
    width: 100%;
    align-items: stretch;
    margin: 0;
    padding: 0;
  }

  .status-card {
    flex: 1 1 0;
    min-width: 0;
    max-width: none;
    background: #fff;
    border: 1px solid #ebe9f1;
    border-radius: 5px;
    cursor: pointer;
    transition: all 0.2s ease;
    box-shadow: none;
  }

  .status-card:hover {
    background-color: #f8f8f8;
  }

  /* Keep original border colors on hover */
  .status-card[data-status="svi"]:hover,
  .status-card[data-status="planiran"]:hover,
  .status-card[data-status="otvoren"]:hover,
  .status-card[data-status="rezerviran"]:hover,
  .status-card[data-status="raspisan"]:hover,
  .status-card[data-status="u_radu"]:hover,
  .status-card[data-status="djelimicno_zakljucen"]:hover,
  .status-card[data-status="zakljucen"]:hover {
    border-color: inherit;
  }

  .status-card-active {
    border-color: #495B73;
    background-color: #fff;
    box-shadow: 0 4px 24px 0 rgba(34, 41, 47, 0.1);
  }

  .status-card-active:hover {
    border-color: #495B73;
    background-color: #f8f8f8;
    box-shadow: 0 4px 24px 0 rgba(34, 41, 47, 0.15);
  }

  /* Specific colors for each status card */
  .status-card[data-status="svi"] {
    border-color: #6e6b7b;
  }

  .status-card[data-status="svi"]:hover {
    border-color: #6e6b7b;
  }

  .status-card[data-status="planiran"] {
    border-color: #00cfe8;
  }

  .status-card[data-status="planiran"]:hover {
    border-color: #00cfe8;
  }

  .status-card[data-status="otvoren"] {
    border-color: #28c76f;
  }

  .status-card[data-status="otvoren"]:hover {
    border-color: #28c76f;
  }

  .status-card[data-status="rezerviran"] {
    border-color: #ff9f43;
  }

  .status-card[data-status="rezerviran"]:hover {
    border-color: #ff9f43;
  }

  .status-card[data-status="raspisan"] {
    border-color: #495B73;
  }

  .status-card[data-status="raspisan"]:hover {
    border-color: #495B73;
  }

  .status-card[data-status="u_radu"] {
    border-color: #ffc107;
  }

  .status-card[data-status="u_radu"]:hover {
    border-color: #ffc107;
  }

  .status-card[data-status="djelimicno_zakljucen"] {
    border-color: #fd7e14;
  }

  .status-card[data-status="djelimicno_zakljucen"]:hover {
    border-color: #fd7e14;
  }

  .status-card[data-status="zakljucen"] {
    border-color: #ea5455;
  }

  .status-card[data-status="zakljucen"]:hover {
    border-color: #ea5455;
  }

  .status-card-body {
    padding: 10px 15px;
    text-align: center;
  }

  .status-label {
    font-size: 13px;
    font-weight: 500;
    margin-bottom: 5px;
    color: #6e6b7b;
    white-space: nowrap;
  }

  /* Status label colors matching border colors */
  .status-card[data-status="svi"] .status-label {
    color: #6e6b7b;
  }

  .status-card[data-status="planiran"] .status-label {
    color: #00cfe8;
  }

  .status-card[data-status="otvoren"] .status-label {
    color: #28c76f;
  }

  .status-card[data-status="rezerviran"] .status-label {
    color: #ff9f43;
  }

  .status-card[data-status="raspisan"] .status-label {
    color: #495B73;
  }

  .status-card[data-status="u_radu"] .status-label {
    color: #ffc107;
  }

  .status-card[data-status="djelimicno_zakljucen"] .status-label {
    color: #fd7e14;
  }

  .status-card[data-status="zakljucen"] .status-label {
    color: #ea5455;
  }

  .status-count {
    font-size: 1.5rem;
    font-weight: 700;
    color: #5e5873;
    line-height: 1;
  }

  @media (max-width: 1147.98px) {
    .status-cards-wrapper {
      overflow-x: auto;
      overflow-y: hidden;
      padding-bottom: 4px;
      -webkit-overflow-scrolling: touch;
      scrollbar-width: thin;
    }

    .status-card {
      flex: 0 0 152px;
      min-width: 152px;
    }
  }

  .status-badge {
    font-weight: 500;
  }

  .status-badge-default {
    background-color: rgba(110, 107, 123, 0.12) !important;
    color: #6e6b7b !important;
  }

  .status-badge-planiran {
    background-color: rgba(0, 207, 232, 0.12) !important;
    color: #00cfe8 !important;
  }

  .status-badge-otvoren {
    background-color: rgba(40, 199, 111, 0.12) !important;
    color: #28c76f !important;
  }

  .status-badge-rezerviran {
    background-color: rgba(255, 159, 67, 0.12) !important;
    color: #ff9f43 !important;
  }

  .status-badge-raspisan {
    background-color: rgba(73, 91, 115, 0.12) !important;
    color: #495B73 !important;
  }

  .status-badge-u-radu {
    background-color: rgba(255, 193, 7, 0.16) !important;
    color: #b38600 !important;
  }

  .status-badge-djelimicno-zakljucen {
    background-color: rgba(253, 126, 20, 0.12) !important;
    color: #fd7e14 !important;
  }

  .status-badge-zakljucen {
    background-color: rgba(234, 84, 85, 0.12) !important;
    color: #ea5455 !important;
  }

  .avatar.avatar-status.status-avatar-default {
    background-color: rgba(110, 107, 123, 0.12);
    color: #6e6b7b;
  }

  .avatar.avatar-status.status-avatar-planiran {
    background-color: rgba(0, 207, 232, 0.12);
    color: #00cfe8;
  }

  .avatar.avatar-status.status-avatar-otvoren {
    background-color: rgba(40, 199, 111, 0.12);
    color: #28c76f;
  }

  .avatar.avatar-status.status-avatar-rezerviran {
    background-color: rgba(255, 159, 67, 0.12);
    color: #ff9f43;
  }

  .avatar.avatar-status.status-avatar-raspisan {
    background-color: rgba(73, 91, 115, 0.12);
    color: #495B73;
  }

  .avatar.avatar-status.status-avatar-u-radu {
    background-color: rgba(255, 193, 7, 0.16);
    color: #b38600;
  }

  .avatar.avatar-status.status-avatar-djelimicno-zakljucen {
    background-color: rgba(253, 126, 20, 0.12);
    color: #fd7e14;
  }

  .avatar.avatar-status.status-avatar-zakljucen {
    background-color: rgba(234, 84, 85, 0.12);
    color: #ea5455;
  }

  .filter-input {
    font-size: 14px;
  }

  .filter-date-input,
  .filter-date-input.flatpickr-input,
  .filter-date-input + .flatpickr-input,
  .filter-date-input[readonly],
  .flatpickr-input[readonly] {
    cursor: pointer;
  }

  .filter-header-actions {
    row-gap: 8px;
  }

  .active-filters-container {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
  }

  .active-filters-divider {
    width: 1px;
    height: 28px;
    background-color: #d8d6de;
    margin-right: 2px;
  }

  .active-filter-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border: 1px solid #d8d6de;
    border-radius: 999px;
    background-color: #f8f8f8;
    font-size: 12px;
    line-height: 1;
  }

  .active-filter-chip-label {
    color: #6e6b7b;
    font-weight: 500;
  }

  .active-filter-chip-value {
    color: #5e5873;
    font-weight: 600;
  }

  .active-filter-remove {
    border: 0;
    background: transparent;
    color: #ea5455;
    cursor: pointer;
    font-size: 14px;
    line-height: 1;
    padding: 0;
  }

  #btn-toggle-filters:focus,
  #btn-toggle-filters:active,
  #btn-delete-filter:focus,
  #btn-delete-filter:active {
    box-shadow: none !important;
  }

  #btn-toggle-filters:not(:hover):not(:active),
  #btn-delete-filter:not(:hover):not(:active) {
    background-color: transparent;
  }

  .filter-input::placeholder {
    padding-left: 8px;
  }

  .input-group-text {
    background: #f8f8f8;
    border-right: none;
  }

  .content-header-right {
    display: flex;
    justify-content: flex-end;
    align-items: center;
  }

  .content-header-right .breadcrumb-right {
    width: 100%;
    display: flex;
    justify-content: flex-end;
  }

  .invoice-list-table tbody tr {
    cursor: pointer;
    transition: background-color 0.2s ease, color 0.2s ease;
  }

  .invoice-list-table tbody tr td a,
  .invoice-list-table tbody tr td button,
  .invoice-list-table tbody tr td .wo-eye-action,
  .invoice-list-table tbody tr td .wo-delete-action {
    cursor: pointer;
  }

  .invoice-list-table.table tbody tr:hover > * {
    background-color: #f8f8fc;
  }

  .invoice-list-wrapper .invoice-list-table .wo-invoice-list-action-col {
    position: sticky;
    right: 0;
    z-index: 2;
    background-color: #ffffff;
    box-shadow: none;
    border-left: 1px solid #ebe9f1;
  }

  .invoice-list-wrapper .invoice-list-table thead .wo-invoice-list-action-col {
    z-index: 3;
    background-color: #f8f8fa;
  }

  .invoice-list-wrapper .invoice-list-table.table tbody tr:hover > .wo-invoice-list-action-col {
    background-color: #f8f8fc;
  }

  @if($canDeleteWorkOrders)
  .invoice-list-wrapper .invoice-list-table thead tr > th:last-child,
  .invoice-list-wrapper .invoice-list-table tbody tr > td:last-child {
    position: sticky;
    right: 0;
    z-index: 2;
    background-color: #ffffff;
    box-shadow: none;
    border-left: 1px solid #ebe9f1;
  }

  .invoice-list-wrapper .invoice-list-table thead tr > th:last-child {
    z-index: 3;
    background-color: #f8f8fa;
  }

  .invoice-list-wrapper .invoice-list-table.table tbody tr:hover > td:last-child {
    background-color: #f8f8fc;
  }
  @endif

  .invoice-list-wrapper .invoice-list-table {
    min-width: {{ $canDeleteWorkOrders ? '1180px' : '1100px' }};
  }

  .invoice-list-table tbody .invoice-table-loading-spacer-row > td {
    height: 250px;
    padding: 0 !important;
    border-top: 0 !important;
    border-bottom: 0 !important;
    background: transparent !important;
  }

  .invoice-list-wrapper .card-datatable.table-responsive {
    overflow-x: visible;
  }

  .card-datatable.invoice-table-initial-loading .dataTables_wrapper > .row:last-child {
    display: none;
  }

  .invoice-list-wrapper .card-datatable .dataTables_wrapper > .row:last-child {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-start;
    align-items: center;
  }

  .invoice-list-wrapper .card-datatable .dataTables_wrapper > .row:last-child > div:first-child {
    flex: 0 0 auto !important;
    width: auto !important;
    max-width: none !important;
  }

  .invoice-list-wrapper .card-datatable .dataTables_wrapper > .row:last-child > div:last-child {
    display: flex !important;
    flex: 0 0 auto !important;
    width: auto !important;
    max-width: none !important;
    margin-left: auto !important;
    justify-content: flex-end !important;
  }

  .invoice-list-wrapper .card-datatable .dataTables_wrapper > .row:last-child .dataTables_paginate {
    display: flex !important;
    width: auto !important;
    justify-content: flex-end !important;
    margin-left: auto !important;
    text-align: right !important;
  }

  .invoice-list-wrapper .card-datatable .dataTables_wrapper > .row:last-child .dataTables_paginate .pagination {
    margin-left: auto !important;
    justify-content: flex-end !important;
  }

  .invoice-list-wrapper .card-datatable .pagination {
    margin-bottom: 1rem !important;
  }

  .invoice-list-wrapper .card-datatable .dataTables_info {
    padding-top: 0 !important;
  }

  .invoice-list-wrapper .card-datatable .dataTables_wrapper > .row:nth-child(2) {
    margin-left: 0;
    margin-right: 0;
  }

  .invoice-list-wrapper .card-datatable .dataTables_wrapper > .row:nth-child(2) > [class*='col-'] {
    padding-left: 0;
    padding-right: 0;
    overflow: visible;
  }

  .invoice-list-wrapper .invoice-table-body-scroll {
    display: block;
    width: 100%;
    max-width: 100%;
    min-width: 0;
    box-sizing: border-box;
    overflow-x: auto;
    overflow-y: hidden;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: thin;
    scrollbar-color: var(--wo-table-scroll-thumb) var(--wo-table-scroll-track);
  }

  .invoice-list-wrapper .invoice-table-body-cell {
    flex: 0 0 100%;
    width: 100%;
    max-width: 100%;
    min-width: 0;
    padding-left: 0 !important;
    padding-right: 0 !important;
    overflow: visible !important;
  }

  .invoice-list-wrapper .invoice-table-body-scroll::-webkit-scrollbar {
    width: 8px;
    height: 8px;
  }

  .invoice-list-wrapper .invoice-table-body-scroll::-webkit-scrollbar-track {
    background: var(--wo-table-scroll-track);
    border-radius: 999px;
  }

  .invoice-list-wrapper .invoice-table-body-scroll::-webkit-scrollbar-thumb {
    background: var(--wo-table-scroll-thumb);
    border-radius: 999px;
    border: 1px solid var(--wo-table-scroll-thumb-border);
  }

  .invoice-list-wrapper .invoice-table-body-scroll::-webkit-scrollbar-thumb:hover {
    background: var(--wo-table-scroll-thumb-hover);
  }

  .invoice-list-wrapper .invoice-table-body-scroll::-webkit-scrollbar-thumb:active {
    background: var(--wo-table-scroll-thumb-active);
  }

  .invoice-list-wrapper .invoice-table-body-scroll::-webkit-scrollbar-corner {
    background: var(--wo-table-scroll-track);
  }

  .invoice-table-overlay-host {
    position: relative;
  }

  .invoice-table-loading-overlay {
    position: absolute;
    display: none;
    align-items: center;
    justify-content: center;
    background: rgba(255, 255, 255, 0.74);
    backdrop-filter: blur(1px);
    z-index: 9;
    pointer-events: none;
  }

  .invoice-table-loading-overlay.is-visible {
    display: flex;
  }

  .invoice-table-loading-overlay-content {
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.65rem;
    text-align: center;
  }

  .invoice-table-loading-spinner {
    width: 2rem;
    height: 2rem;
    border-width: 0.2em;
    color: #495b73;
  }

  .invoice-table-loading-message {
    font-size: 0.95rem;
    font-weight: 600;
    color: #5e5873;
    letter-spacing: 0.01em;
  }

  @can('vedo-preview')
  @include('content.apps.invoice.partials.order-list-action-style')
  @else
  .wo-eye-action {
    width: 32px;
    height: 32px;
    border: 1px solid #96a0b5;
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #6e6b7b;
    background-color: transparent;
    transition: all 0.2s ease;
  }

  .wo-eye-action svg {
    width: 16px;
    height: 16px;
  }

  .wo-eye-action svg * {
    stroke: currentColor;
  }

  .wo-eye-action:hover,
  .wo-eye-action:focus {
    color: #42526e;
    border-color: #42526e;
    background-color: rgba(66, 82, 110, 0.08);
  }

  .wo-eye-action:focus-visible {
    outline: none;
    box-shadow: 0 0 0 0.2rem rgba(66, 82, 110, 0.18);
  }
  @endcan

  .wo-delete-action {
    width: 32px;
    height: 32px;
    border: 1px solid rgba(234, 84, 85, 0.45);
    border-radius: 8px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    color: #ea5455;
    background-color: transparent;
    transition: all 0.2s ease;
  }

  .wo-delete-action svg {
    width: 16px;
    height: 16px;
  }

  .wo-delete-action svg * {
    stroke: currentColor;
  }

  .wo-delete-action:hover,
  .wo-delete-action:focus {
    color: #fff;
    border-color: #ea5455;
    background-color: rgba(234, 84, 85, 0.92);
  }

  .wo-delete-action:focus-visible {
    outline: none;
    box-shadow: 0 0 0 0.2rem rgba(234, 84, 85, 0.18);
  }

  div.dataTables_wrapper div.dataTables_filter {
    text-align: right;
    float: right;
  }

  div.dataTables_wrapper div.dataTables_filter label {
    margin-top: 0;
    margin-bottom: 0;
    text-align: right;
    float: right;
    display: inline-flex;
    align-items: center;
  }

  div.dataTables_wrapper div.dataTables_filter input {
    text-align: left;
  }

  .invoice-search-label-wrap {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    margin-right: 0.5rem;
    color: #6e6b7b;
    font-weight: 500;
    line-height: 1;
    white-space: nowrap;
  }

  .invoice-search-header-spinner {
    width: 0.9rem;
    height: 0.9rem;
    border-width: 0.15em;
    color: #495b73;
    display: none;
  }

  .invoice-search-header-spinner.is-visible {
    display: inline-block;
  }

  div.dataTables_wrapper div.dataTables_length select,
  div.dataTables_wrapper .dataTables_length .form-select {
    cursor: pointer;
  }

  .dark-layout .status-card .status-count {
    color: #fff;
  }

  .dark-layout .invoice-search-label-wrap,
  .semi-dark-layout .invoice-search-label-wrap {
    color: #d6dcec;
  }

  .dark-layout .invoice-search-header-spinner,
  .semi-dark-layout .invoice-search-header-spinner {
    color: #d6dcec;
  }

  .dark-layout .invoice-list-table tbody td:nth-child(1) a,
  .dark-layout .invoice-list-table tbody td:nth-child(1) a:visited,
  .dark-layout .invoice-list-table tbody td:nth-child(1) a:hover,
  .dark-layout .invoice-list-table tbody td:nth-child(1) a:focus {
    color: #fff !important;
  }

  .dark-layout .invoice-list-table.table tbody tr:hover > *,
  .semi-dark-layout .invoice-list-table.table tbody tr:hover > * {
    background-color: #36405a !important;
    color: #fff !important;
  }

  body.dark-layout .invoice-list-wrapper .invoice-list-table .wo-invoice-list-action-col,
  body.semi-dark-layout .invoice-list-wrapper .invoice-list-table .wo-invoice-list-action-col,
  .dark-layout .invoice-list-wrapper .invoice-list-table .wo-invoice-list-action-col,
  .semi-dark-layout .invoice-list-wrapper .invoice-list-table .wo-invoice-list-action-col {
    background-color: #283046;
    border-left-color: rgba(184, 190, 220, 0.22);
  }

  body.dark-layout .invoice-list-wrapper .invoice-list-table thead .wo-invoice-list-action-col,
  body.semi-dark-layout .invoice-list-wrapper .invoice-list-table thead .wo-invoice-list-action-col,
  .dark-layout .invoice-list-wrapper .invoice-list-table thead .wo-invoice-list-action-col,
  .semi-dark-layout .invoice-list-wrapper .invoice-list-table thead .wo-invoice-list-action-col {
    background-color: #2f3854;
  }

  body.dark-layout .invoice-list-wrapper .invoice-list-table.table tbody tr:hover > .wo-invoice-list-action-col,
  body.semi-dark-layout .invoice-list-wrapper .invoice-list-table.table tbody tr:hover > .wo-invoice-list-action-col,
  .dark-layout .invoice-list-wrapper .invoice-list-table.table tbody tr:hover > .wo-invoice-list-action-col,
  .semi-dark-layout .invoice-list-wrapper .invoice-list-table.table tbody tr:hover > .wo-invoice-list-action-col {
    background-color: #36405a !important;
  }

  @if($canDeleteWorkOrders)
  body.dark-layout .invoice-list-wrapper .invoice-list-table thead tr > th:last-child,
  body.dark-layout .invoice-list-wrapper .invoice-list-table tbody tr > td:last-child,
  body.semi-dark-layout .invoice-list-wrapper .invoice-list-table thead tr > th:last-child,
  body.semi-dark-layout .invoice-list-wrapper .invoice-list-table tbody tr > td:last-child,
  .dark-layout .invoice-list-wrapper .invoice-list-table thead tr > th:last-child,
  .dark-layout .invoice-list-wrapper .invoice-list-table tbody tr > td:last-child,
  .semi-dark-layout .invoice-list-wrapper .invoice-list-table thead tr > th:last-child,
  .semi-dark-layout .invoice-list-wrapper .invoice-list-table tbody tr > td:last-child {
    background-color: #283046;
    border-left-color: rgba(184, 190, 220, 0.22);
  }

  body.dark-layout .invoice-list-wrapper .invoice-list-table thead tr > th:last-child,
  body.semi-dark-layout .invoice-list-wrapper .invoice-list-table thead tr > th:last-child,
  .dark-layout .invoice-list-wrapper .invoice-list-table thead tr > th:last-child,
  .semi-dark-layout .invoice-list-wrapper .invoice-list-table thead tr > th:last-child {
    background-color: #2f3854;
  }

  body.dark-layout .invoice-list-wrapper .invoice-list-table.table tbody tr:hover > td:last-child,
  body.semi-dark-layout .invoice-list-wrapper .invoice-list-table.table tbody tr:hover > td:last-child,
  .dark-layout .invoice-list-wrapper .invoice-list-table.table tbody tr:hover > td:last-child,
  .semi-dark-layout .invoice-list-wrapper .invoice-list-table.table tbody tr:hover > td:last-child {
    background-color: #36405a !important;
  }
  @endif

  .dark-layout .invoice-table-loading-overlay,
  .semi-dark-layout .invoice-table-loading-overlay {
    background: rgba(20, 28, 48, 0.68);
  }

  .dark-layout .invoice-table-loading-spinner,
  .semi-dark-layout .invoice-table-loading-spinner {
    color: #d6dcec;
  }

  .dark-layout .invoice-table-loading-message,
  .semi-dark-layout .invoice-table-loading-message {
    color: #f4f5fb;
  }

  .dark-layout #btn-toggle-filters,
  .dark-layout #btn-toggle-filters:hover,
  .dark-layout #btn-toggle-filters:focus {
    color: #fff !important;
    border-color: #fff !important;
  }

  .dark-layout .active-filters-divider {
    background-color: rgba(255, 255, 255, 0.4);
  }

  .dark-layout .active-filter-chip {
    background-color: rgba(255, 255, 255, 0.08);
    border-color: rgba(255, 255, 255, 0.24);
  }

  .dark-layout .active-filter-chip-label,
  .dark-layout .active-filter-chip-value {
    color: #fff;
  }


  .dark-layout .wo-eye-action,
  .semi-dark-layout .wo-eye-action {
    color: #d6dcec;
    border-color: rgba(214, 220, 236, 0.45);
    background-color: transparent;
  }

  .dark-layout .wo-eye-action:hover,
  .dark-layout .wo-eye-action:focus,
  .semi-dark-layout .wo-eye-action:hover,
  .semi-dark-layout .wo-eye-action:focus {
    color: #fff;
    border-color: rgba(255, 255, 255, 0.7);
    background-color: rgba(255, 255, 255, 0.08);
  }

  .dark-layout .wo-delete-action,
  .semi-dark-layout .wo-delete-action {
    border-color: rgba(234, 84, 85, 0.45);
    color: #ff8f90;
  }

  .dark-layout .wo-delete-action:hover,
  .dark-layout .wo-delete-action:focus,
  .semi-dark-layout .wo-delete-action:hover,
  .semi-dark-layout .wo-delete-action:focus {
    color: #fff;
    border-color: rgba(234, 84, 85, 0.9);
    background-color: rgba(234, 84, 85, 0.92);
  }

 @media (min-width: 768px) {
  .invoice-list-wrapper .col-lg-6:first-child {
    flex: 0 0 auto;
    width: 25%;
  }

  .invoice-list-wrapper .col-lg-6:nth-child(2) {
    flex: 0 0 auto;
    width: 75%;
  }
}
</style>
@endsection

@section('vendor-script')
<script src="{{asset('vendors/js/extensions/moment.min.js')}}"></script>
<script src="{{asset('vendors/js/tables/datatable/jquery.dataTables.min.js')}}"></script>
<script src="{{asset('vendors/js/tables/datatable/datatables.buttons.min.js')}}"></script>
<script src="{{asset('vendors/js/tables/datatable/dataTables.bootstrap5.min.js')}}"></script>
<script src="{{asset('vendors/js/tables/datatable/datatables.checkboxes.min.js')}}"></script>
<script src="{{asset('vendors/js/tables/datatable/dataTables.responsive.min.js')}}"></script>
<script src="{{asset('vendors/js/tables/datatable/responsive.bootstrap5.js')}}"></script>
<script src="{{asset('vendors/js/pickers/flatpickr/flatpickr.min.js')}}"></script>
@endsection

@section('page-script')
<script src="{{asset('js/scripts/pages/app-invoice-list.js?v=14')}}"></script>
@endsection
