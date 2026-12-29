@props(['title', 'actionsClass' => ''])

<div {{ $attributes->class(['content-header row']) }}>
  <div @class(['content-header-left col-12 mb-2', 'col-md-8' => isset($actions)])>
    <div class="row breadcrumbs-top">
      <div class="col-12">
        <h2 class="content-header-title float-start mb-0">{{ $title }}</h2>
      </div>
    </div>
  </div>
  @isset($actions)
    <div class="content-header-right text-md-end col-md-4 col-12 {{ $actionsClass }}">
      {{ $actions }}
    </div>
  @endisset
</div>
