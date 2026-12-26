@extends('layout')
@section('title', 'Sign in')
@section('content')
    <section class="card">
        <h1>Sign in</h1>
        <p>Keep track of your cars and their mileage.</p>
        <a class="button" href="{{ route('oidc.redirect') }}">Continue to sign in</a>
    </section>
@endsection
