@include('errors.layout', [
    'code' => 429,
    'title' => 'Too many requests',
    'message' => 'Too many attempts in a short time. Please wait a minute before trying again.',
])
