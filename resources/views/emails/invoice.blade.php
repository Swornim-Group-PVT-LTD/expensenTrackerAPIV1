@extends('emails.layout')

@section('title')
    Invoice {{ $number }}
@endsection

@section('content')
    @if (!empty($attached))
        <p style="white-space:pre-line">{{ $intro ?? 'Please find your invoice attached.' }}</p>
    @endif
    <p style="margin:18px 0">
        <strong>Invoice amount:</strong>
        <strong style="font-size:23px;line-height:1.35;color:#082c28">{{ $amount }}</strong>
    </p>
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

