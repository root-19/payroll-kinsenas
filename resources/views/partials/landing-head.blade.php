{{--
    Head tags for the public marketing pages. They are printed by Blade, not by
    Inertia's <Head>, so crawlers get them whether or not the SSR server runs.
--}}
@php
    $site = json_decode(file_get_contents(resource_path('js/content/landing/site.json')), true);
    $base = rtrim(config('app.url'), '/');
@endphp

@include('partials.brand-head')

@if ($page['component'] === 'welcome')
    @php
        $faq = json_decode(file_get_contents(resource_path('js/content/landing/faq.json')), true);
        $structuredData = [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $base.'/#organization',
                    'name' => $site['name'],
                    'url' => $base.'/',
                    'logo' => $base.'/brand/kinsena-512.png',
                ],
                [
                    '@type' => 'SoftwareApplication',
                    'name' => $site['name'],
                    'url' => $base.'/',
                    'description' => $site['description'],
                    'applicationCategory' => 'BusinessApplication',
                    'operatingSystem' => 'Web',
                    'publisher' => ['@id' => $base.'/#organization'],
                ],
                [
                    '@type' => 'FAQPage',
                    'mainEntity' => array_map(fn (array $item): array => [
                        '@type' => 'Question',
                        'name' => $item['question'],
                        'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['answer']],
                    ], $faq),
                ],
            ],
        ];
    @endphp
    <meta name="description" content="{{ $site['description'] }}">
    <link rel="canonical" href="{{ $base }}/">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $site['name'] }}">
    <meta property="og:locale" content="en_PH">
    <meta property="og:url" content="{{ $base }}/">
    <meta property="og:title" content="{{ $site['title'] }}">
    <meta property="og:description" content="{{ $site['description'] }}">
    <meta property="og:image" content="{{ $base }}/brand/og.png?v=2">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Kinsena logo with the headline Payroll and HR, done before the kinsenas">
    <meta name="twitter:card" content="summary_large_image">
    <script type="application/ld+json">{!! json_encode($structuredData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
@else
    <meta name="robots" content="noindex, follow">
@endif
