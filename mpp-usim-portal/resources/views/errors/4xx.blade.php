{{-- Any 4xx status without its own page (for example 405 when a link is opened with the wrong method). --}}
@include('errors.standalone', [
    'code' => $exception->getStatusCode(),
    'title' => 'Request not accepted',
    'message' => 'The portal could not complete this request. Please go back and use the buttons and links on the page.',
])
