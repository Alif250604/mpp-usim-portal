{{--
    Error page for server failures (500, 503). Deliberately standalone: it does not use
    layouts.app, which reads the signed-in user and notification count from the database,
    because that may be the very thing that failed. Laravel's built-in pages embed their CSS
    in the page, which the portal's Content-Security-Policy blocks.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · MPP USIM Portal</title>
    <link rel="stylesheet" href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<main id="main" class="container py-5">
    <div class="card mx-auto text-center max-w-36">
        <div class="card-body py-5">
            <div class="display-6 fw-bold page-title">{{ $code }}</div>
            <h1 class="h4 mt-2">{{ $title }}</h1>
            <p class="text-secondary">{{ $message }}</p>
            <a href="{{ url('/') }}" class="btn btn-primary">Back to the portal</a>
        </div>
    </div>
</main>
</body>
</html>
