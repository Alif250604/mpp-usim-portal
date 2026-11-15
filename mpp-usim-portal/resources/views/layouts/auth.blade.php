<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · MPP USIM Portal</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<main id="main" class="container py-4 py-md-5">
    <div class="auth-shell mx-auto">
        <div class="auth-brand text-center p-4">
            <span class="brand-mark mb-2" aria-hidden="true">MPP</span>
            <div class="h5 mb-0 fw-bold">MPP USIM Portal</div>
            <div class="small" style="color: var(--mpp-gold-light)">Majlis Perwakilan Pelajar · Universiti Sains Islam Malaysia</div>
        </div>
        <div class="card border-top-0 rounded-top-0 shadow-sm">
            <div class="card-body p-4">
                @yield('content')
            </div>
        </div>
    </div>
</main>
<script src="{{ asset('js/app.js') }}"></script>
</body>
</html>
