@extends('emails.layout')

@section('title')
    Verify your email address
@endsection

@section('content')
    <p>Confirm your email address to complete account verification.</p>
    @include('emails.button', ['label' => 'Verify Email'])
@endsection
