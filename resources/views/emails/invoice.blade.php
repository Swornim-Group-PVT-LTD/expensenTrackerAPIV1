@extends('emails.layout')

@section('title')
    Invoice {{ $number }}
@endsection

@section('content')
    <p>Dear Valued Customer,</p>
    @if (!empty($attached))
        <p style="white-space:pre-line">{{ $intro ?? 'Please find your invoice attached.' }}</p>
    @endif
    <p>Invoice amount: <strong>{{ $amount }}</strong></p>
    @if (!empty($invoiceDate))
        <p>Invoice date: {{ $invoiceDate }}</p>
    @endif
    @if (!empty($dueDate))
        <p>Due date: {{ $dueDate }}.</p>
    @endif
    @if (!empty($url))
        @include('emails.button', ['label' => 'View Invoice'])
    @endif
    <p>Thank you for your business.</p>
@endsection
