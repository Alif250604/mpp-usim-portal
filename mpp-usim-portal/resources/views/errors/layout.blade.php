@extends('layouts.app')

@section('title', $title)

@section('content')
    <div class="card mx-auto text-center max-w-36">
        <div class="card-body py-5">
            <div class="display-6 fw-semibold page-title">{{ $code }}</div>
            <h1 class="h4 mt-2">{{ $title }}</h1>
            <p class="text-secondary">{{ $message }}</p>
            @auth
                <a href="{{ route('home') }}" class="btn btn-primary">Go to my dashboard</a>
            @else
                <a href="{{ route('login') }}" class="btn btn-primary">Sign in</a>
            @endauth
        </div>
    </div>
@endsection
