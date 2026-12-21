@extends('emails.layout')

@section('title')
    New sign-in
@endsection

@section('content')
    <p>Someone signed in to your account from {{ $device }} at {{ $time }}.</p>
    <p>If this wasn’t you, reset your password immediately.</p>
@endsection
