{{--
    Error page that does not depend on the application: server failures (500, 503), requests
    rejected before the app runs (400, 413), and any other status without its own page (4xx/5xx).
    It does not use layouts.app, which reads the signed-in user and notification count from the
    database, because that may be the very thing that failed. Laravel's built-in pages embed their
    CSS in the page, which the portal's Content-Security-Policy blocks.
    Root-relative links, not url()/asset(): on a 400 caused by an untrusted Host header, building
    an absolute URL would read that header again and fail (staging, 17 Nov 2026).
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · MPP USIM Portal</title>
    <link rel="stylesheet" href="/vendor/bootstrap/bootstrap.min.css">
    <meta name="color-scheme" content="light dark">
    <link rel="stylesheet" href="/css/app.css">
    <script src="/js/theme.js"></script>
</head>
<body>
<main id="main" class="container py-5">
    <div class="card mx-auto text-center max-w-36">
        <div class="card-body py-5">
            <div class="display-6 fw-bold page-title">{{ $code }}</div>
            <h1 class="h4 mt-2">{{ $title }}</h1>
            <p class="text-secondary">{{ $message }}</p>
            <a href="/" class="btn btn-primary">Back to the portal</a>
        </div>
    </div>
</main>
</body>
</html>
