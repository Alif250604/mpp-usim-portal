@include('errors.standalone', [
    'code' => 413,
    'title' => 'Files too large',
    'message' => 'What you sent was larger than the server accepts in one go, so nothing was saved. Go back and attach smaller files: each form shows its own size limit (for example, 5 MB per E-Aduan file).',
])
