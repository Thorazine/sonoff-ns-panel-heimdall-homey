@extends('errors.kiosk-layout')

@section('title', 'We zijn even aan het updaten | Heimdall')
@section('code', '503')
@section('message', 'We zijn even aan het updaten')

@section('icon')
    <svg class="error-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
        <path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8" />
        <path d="M21 3v5h-5" />
    </svg>
@endsection
