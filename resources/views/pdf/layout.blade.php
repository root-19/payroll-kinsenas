{{-- Shared page for PDF files. Sections: title, styles (optional), content, footer (optional). --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 34pt 36pt 44pt; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #1a1712; font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; line-height: 1.35; }
        h1 { margin: 0; font-size: 14pt; }
        h2 { margin: 14pt 0 4pt; font-size: 9.5pt; }
        p { margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { padding: 4pt 5pt; border-bottom: 1pt solid #1a1712; text-align: left; font-size: 8pt; }
        td { padding: 3.5pt 5pt; border-bottom: 0.5pt solid #ddd6c8; vertical-align: top; }
        .right { text-align: right; white-space: nowrap; }
        .muted { color: #6b6456; }
        .total td { border-top: 1pt solid #1a1712; border-bottom: 0; font-weight: bold; }
        .rule { height: 2pt; margin: 8pt 0 10pt; background: #b8892b; }
        .plain td { padding: 1.5pt 0; border: 0; }
        .footer { position: fixed; right: 0; bottom: -26pt; left: 0; color: #6b6456; font-size: 7pt; }
        .footer .page:after { content: counter(page); }
        @yield('styles')
    </style>
</head>
<body>
    <div class="footer">
        <table class="plain"><tr>
            <td>@yield('footer')</td>
            <td class="right">Page <span class="page"></span></td>
        </tr></table>
    </div>
    @yield('content')
</body>
</html>
