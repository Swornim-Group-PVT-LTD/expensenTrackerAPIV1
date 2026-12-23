@extends('emails.layout')

@section('title')
    Welcome to {{ config('mail.brand') }}!
@endsection

@section('emailGreeting')
    <p><strong>Dear {{ $name }},</strong></p>
@endsection

@section('content')
    <p>Thank you for registering. Your Expense Tracker account is ready.</p>
    @include('emails.button', ['url' => config('mail.frontend_url'), 'label' => 'Access Your Account'])
    <p>If you have any questions, please contact our support team.</p>
@endsection
