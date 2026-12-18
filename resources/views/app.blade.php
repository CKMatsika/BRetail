<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0d5c46">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">

    @php
        $seoTitle = 'Betterlink One — Unified Enterprise ERP for Zimbabwe & Africa';
        $seoDesc = 'Betterlink One by Betterlink Industries Pvt Ltd is a unified multi-currency Enterprise ERP for Zimbabwe & Africa: CFO Accounting (USD/ZWG/ZAR), ZIMRA Statutories & $25k VAT Threshold Monitor, Multi-Division Management, Construction BOQ & IPCs, Farming & Agricultural Estates, Medical/Dental & Mobile Wound Care House-Call App, Microfinance (RBZ & IFRS 9), Law Firm LSZ Trust, Accounting & Audit Firms (PAAB/ICAZ), Real Estate (EACZ), Asset Management, Logistics Load Exchange & Board Strategy OKRs.';
        $seoImage = url('/icons/linkedin-launch-post.jpg');
        $isPublicSeo = request()->is('/', 'login', 'register');
    @endphp

    <title inertia>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDesc }}">
    <meta name="keywords" content="Betterlink One, Betterlinkone, Betterlink Industries, Zimbabwe ERP, Enterprise ERP Africa, ZIMRA VAT7 Software, ZIMRA VAT Threshold, Construction ERP Zimbabwe, Farm Management Software Zimbabwe, Medical Practice Wound Care App Zimbabwe, Dental Clinic Software Zimbabwe, Microfinance Software Zimbabwe, RBZ IFRS 9, Law Firm Trust Accounting LSZ, Accounting Audit Firm Software PAAB ICAZ, Real Estate Property Management EACZ, Logistics Load Exchange Zimbabwe, TIMB Tobacco Software, Multi-Currency Accounting USD ZWG">
    <meta name="author" content="Betterlink Industries Private Limited">
    <meta name="robots" content="{{ $isPublicSeo ? 'index, follow' : 'noindex, nofollow' }}">
    <link rel="canonical" href="{{ url()->current() }}">

    <!-- Open Graph / LinkedIn / WhatsApp / Facebook -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="Betterlink One">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $seoDesc }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $seoImage }}">
    <meta property="og:image:width" content="1344">
    <meta property="og:image:height" content="756">
    <meta property="og:image:alt" content="Betterlink One — One Platform. Every Department in Total Control.">

    <!-- Twitter / X Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    <meta name="twitter:description" content="{{ $seoDesc }}">
    <meta name="twitter:image" content="{{ $seoImage }}">

    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" sizes="180x180" href="/icons/betterlink-one-180.png">
    <link rel="icon" sizes="192x192" href="/icons/betterlink-one-192.png" type="image/png">
    <link rel="icon" href="/icons/betterlink-one.svg" type="image/svg+xml">

    @if(request()->is('/'))
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@@graph": [
            {
                "@@type": "Organization",
                "name": "Betterlink One",
                "legalName": "Betterlink Industries Private Limited",
                "url": "https://betterlinkone.com",
                "logo": "{{ url('/icons/icon-512.png') }}",
                "email": "sales@betterlinkone.com",
                "address": {
                    "@@type": "PostalAddress",
                    "addressLocality": "Harare",
                    "addressCountry": "ZW"
                }
            },
            {
                "@@type": "SoftwareApplication",
                "name": "Betterlink One",
                "applicationCategory": "BusinessApplication",
                "operatingSystem": "Web, Windows, macOS, Android, iOS",
                "url": "https://betterlinkone.com",
                "image": "{{ $seoImage }}",
                "description": "{{ $seoDesc }}",
                "offers": {
                    "@@type": "AggregateOffer",
                    "priceCurrency": "USD",
                    "lowPrice": "49",
                    "highPrice": "149",
                    "offerCount": "3"
                }
            }
        ]
    }
    </script>
    @endif

    @viteReactRefresh
    @vite('resources/js/app.tsx')
    @inertiaHead
</head>
<body>
    @inertia
    @if(! app()->runningUnitTests())
    <!-- Start of HubSpot Embed Code -->
    <script type="text/javascript" id="hs-script-loader" async defer src="//js-eu1.hs-scripts.com/150016061.js"></script>
    <!-- End of HubSpot Embed Code -->
    @endif
</body>
</html>
