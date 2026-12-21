@extends('emails.layout')

@section('title')
    Verify your admin access request
@endsection

@section('content')
    <p>Enter this code in Expense Tracker to confirm your request for admin access.</p>
    @include('emails.code')
@endsection
