<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>
    TRACK | {{ auth()->user()?->company?->name ?? 'Company' }}
</title>

<link rel="icon" type="image/png" href="{{ asset('Track_fav.png') }}" sizes="32x32">
<link rel="apple-touch-icon" href="{{ asset('Track_fav.png') }}">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
