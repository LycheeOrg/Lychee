<!DOCTYPE HTML>
<html
    @if(app()->getLocale() == 'ar' || app()->getLocale() == 'fa')
    {{-- Arabic or Persian --}}
    dir="rtl"
    @else
    dir="ltr"
    @endif
    {{-- Default to LTR --}}
    lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    {{-- Applies this browser's colour scheme to <body> as soon as the parser inserts it. It must precede every stylesheet:
         a script after one waits for it, and the browser can paint the server class meanwhile. Static text: its SHA-256 is listed in config/secure-headers.php. --}}
<script>
new MutationObserver(function (records, observer) {
	var body = document.body;
	if (body === null) {
		return;
	}
	observer.disconnect();
	var scheme = body.dataset.colorScheme;
	try {
		scheme = localStorage.getItem("lychee-dark-mode-override") || scheme;
	} catch (e) {}
	body.classList.toggle("dark", scheme === "dark" || (scheme === "system" && matchMedia("(prefers-color-scheme: dark)").matches));
}).observe(document.documentElement, { childList: true });
</script>
    <x-meta />
    @if(Features::active('v8'))
    @vite(['resources/js/app-v8.ts','resources/sass/app-v8.css'])
	{{-- <x-style /> overrides app-v8.css's --ui-color-* custom properties via plain
	     unlayered same-specificity, later-source-wins cascade (app-v8.css has no
	     @layer around those declarations) - it must stay after the app-v8.css
	     @vite tag above, or admin-picked theme colors silently stop applying. --}}
	<x-style />
    @else
    @vite(['resources/js/app.ts','resources/sass/app.css'])
    @endif
</head>
{{-- Dirty work around but hey, backward compatibility... --}}
@if(Features::active('legacy_v4_redirect'))
<script>
	const hashMatch = document.location.hash.replace("#", "").split("/");
	const albumID = hashMatch[0] ?? '';
	const photoID = hashMatch[1] ?? '';
	const url = document.querySelector("base")?.getAttribute("href");

	if (photoID !== '') {
		window.location = url + `/gallery/${albumID}/${photoID}`;
	} else if (albumID !== '') {
		window.location = url + `/gallery/${albumID}`;
	}
</script>
@endif
{{-- End of work around... --}}
@php($color_scheme = request()->configs()->getValueAsEnum('color_scheme', \App\Enum\ColorScheme::class))
<body class="antialiased{{ $color_scheme === \App\Enum\ColorScheme::DARK ? ' dark' : '' }}" data-color-scheme="{{ $color_scheme?->value }}">
        <x-warning-misconfiguration />
    @include('includes.svg')
	<div id="app" class="w-full3 isolate">
        <app/>
	</div>
	<x-webshop />
</body>
</html>
