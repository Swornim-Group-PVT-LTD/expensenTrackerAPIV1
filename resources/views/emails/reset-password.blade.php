@extends('emails.layout')

@section('title')
    Reset your password
@endsection

@section('content')
    <p>Enter this code in Expense Tracker to continue resetting your password.</p>
    @include('emails.code')
@endsection
