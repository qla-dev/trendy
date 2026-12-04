<!doctype html>
<html lang="bs" data-app="sara-ai">
  <head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="sara-ai-base" content="{{ route('sara-ai.index', [], false) }}">
    <title>SaraAI | eNalog.app</title>
    @foreach ($entry['css'] ?? [] as $stylesheet)
      <link rel="stylesheet" href="{{ asset('sara-ai-build/' . $stylesheet) }}">
    @endforeach
  </head>
  <body>
    <div id="root"></div>
    <script type="module" src="{{ asset('sara-ai-build/' . $entry['file']) }}"></script>
  </body>
</html>
