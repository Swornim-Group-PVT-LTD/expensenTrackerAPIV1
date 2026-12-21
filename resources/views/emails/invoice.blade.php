@extends('emails.layout')

@section('title')
    Invoice #{{ $number }}
@endsection

@section('content')
    <p>Amount due: <strong>{{ $amount }}</strong></p>
    <p>Payment due by {{ $dueDate }}.</p>
    @include('emails.button', ['label' => 'View Invoice'])
@endsection
