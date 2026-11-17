{{-- Any 5xx status without its own page. --}}
@include('errors.standalone', [
    'code' => $exception->getStatusCode(),
    'title' => 'Something went wrong',
    'message' => 'The portal could not complete your request. Please try again in a moment.',
])
