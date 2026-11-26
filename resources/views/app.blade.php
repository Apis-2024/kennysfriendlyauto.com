<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $seoVehicle = request()->route('vehicle');
        $isVehiclePage = $seoVehicle instanceof \App\Models\Vehicle;
        $metaSiteName = config('site.name');
        $cleanVehicleSeo = static function (?string $value): string {
            $value = trim(preg_replace('/\s+/', ' ', strip_tags((string) \App\Support\PublicVehicleContent::clean($value))));
            foreach (config('site.retired_identity_terms', []) as $term) {
                if ($term !== '' && stripos($value, $term) !== false) {
                    return '';
                }
            }
            return $value;
        };
        $pageSeo = [
            'home' => ['Pre-Owned Vehicles in '.config('site.city').', '.config('site.state'), 'Find your next drive at '.$metaSiteName.'. Browse pre-owned vehicles and start a friendly conversation in '.config('site.city').', New York.'],
            'inventory.index' => ['Find Your Kind of Car', 'Explore current pre-owned vehicles, photos, pricing and specifications at '.$metaSiteName.'.'],
            'about' => ['A Little About Kenny’s', 'A more personal place to start your next vehicle search in '.config('site.city').', New York.'],
            'our-team' => ['The People Side of Kenny’s', 'Start a conversation about vehicle selection, a visit or purchase documents.'],
            'contact.index' => ['Say Hello', 'Contact '.$metaSiteName.'. Call '.config('site.phone').' or get directions to '.config('site.address').'.'],
            'trade-in.index' => ['Sell or Trade Your Vehicle', 'Share your current vehicle details and start a conversation about your next move.'],
            'privacy-policy' => ['Privacy Policy', 'How '.$metaSiteName.' handles website information and your privacy choices.'],
            'cookie-policy' => ['Cookie Policy', 'Understand cookies, optional tracking and the choices available on this website.'],
            'terms' => ['Terms of Service', 'Read the terms for using the '.$metaSiteName.' website and its online features.'],
        ];
        $topic = request()->route('topic');
        $information = $topic ? config('buyer_information.'.$topic) : null;
        [$pageTitle, $pageDescription] = $information
            ? [$information['title'], $information['description']]
            : ($pageSeo[request()->route()?->getName()] ?? [$metaSiteName, config('site.tagline')]);
        $metaTitle = $isVehiclePage
            ? ($cleanVehicleSeo($seoVehicle->seo_title) ?: $seoVehicle->name.' for Sale in '.config('site.city').', '.config('site.state'))
            : $pageTitle;
        $metaDescription = $isVehiclePage
            ? ($cleanVehicleSeo($seoVehicle->seo_description) ?: sprintf('%s available from %s in %s, %s. View pricing, mileage and available specifications.', $seoVehicle->name, config('site.short_name'), config('site.city'), config('site.state')))
            : $pageDescription;
        $metaCanonical = 'https://'.config('site.domain').request()->getPathInfo();
        $metaImage = $isVehiclePage ? $seoVehicle->main_image_url : 'https://'.config('site.domain').'/images/brand/kennys-og.png';
    @endphp
    <title inertia>{{ $metaTitle === $metaSiteName ? $metaSiteName : $metaTitle.' | '.$metaSiteName }}</title>
        <meta inertia name="description" content="{{ $metaDescription }}">
        <link inertia rel="canonical" href="{{ $metaCanonical }}">
        <meta inertia property="og:type" content="{{ $isVehiclePage ? 'product' : 'website' }}">
        <meta inertia property="og:title" content="{{ $metaTitle }} | {{ $metaSiteName }}">
        <meta inertia property="og:description" content="{{ $metaDescription }}">
        <meta inertia property="og:url" content="{{ $metaCanonical }}">
        <meta inertia property="og:site_name" content="{{ $metaSiteName }}">
        <meta inertia property="og:image" content="{{ $metaImage }}">
        <meta inertia property="og:image:alt" content="{{ $metaTitle }}">
        <meta inertia name="twitter:card" content="summary_large_image">
        <meta inertia name="twitter:title" content="{{ $metaTitle }} | {{ $metaSiteName }}">
        <meta inertia name="twitter:description" content="{{ $metaDescription }}">
        <meta inertia name="twitter:image" content="{{ $metaImage }}">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @inertiaHead
</head>
<body class="antialiased">
@inertia
</body>
</html>
