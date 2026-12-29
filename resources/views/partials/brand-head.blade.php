{{-- Theme script, icons and font shared by the marketing and auth pages. --}}
@php
    $manrope = 'node_modules/@fontsource-variable/manrope/files/manrope-latin-wght-normal.woff2';
@endphp

{{-- Apply a saved light choice before first paint. Dark is the default. --}}
<script>
    try {
        if (localStorage.getItem('landing-theme') === 'light') {
            document.documentElement.dataset.landingTheme = 'light';
        }
    } catch (e) {}
</script>

<link rel="icon" href="/brand/kinsena.svg?v=2" type="image/svg+xml">
<link rel="icon" href="/brand/kinsena-32.png?v=2" type="image/png" sizes="32x32">
<link rel="apple-touch-icon" href="/brand/kinsena-180.png?v=2">
<link rel="preload" as="font" type="font/woff2" href="{{ Vite::asset($manrope) }}" crossorigin>
