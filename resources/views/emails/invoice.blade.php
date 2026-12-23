@extends('emails.layout')

@section('emailHeader')
    <a href="https://www.swornimgroup.com.np" style="display:inline-block;text-decoration:none;color:#fff">
        <img src="https://www.swornimgroup.com.np/wp-content/uploads/2025/03/vertical-transprent-1024x644.png" width="144" alt="Swornim Group logo" style="display:block;width:144px;max-width:100%;height:auto;margin:0 auto 10px;border:0">
    </a>
    <div style="font-size:15px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;color:#fff">SWORNIM GROUP</div>
@endsection

@section('title')
    Invoice {{ $number }}
@endsection

@section('content')
    <p><strong>Dear Valued Customer,</strong></p>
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

@section('emailSignature')
    <p style="margin:26px 0 0">
        <strong>Regards,</strong><br>
        <strong>SWORNIM GROUP PVT LTD</strong><br>
        <a href="mailto:info@swornimgroup.com.np" style="color:#056455;text-decoration:underline">info@swornimgroup.com.np</a><br>
        <a href="https://www.swornimgroup.com.np" style="color:#056455;text-decoration:underline">https://www.swornimgroup.com.np</a>
    </p>
@endsection
