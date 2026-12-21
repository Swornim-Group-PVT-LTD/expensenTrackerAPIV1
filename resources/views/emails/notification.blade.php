@extends('emails.layout')

@section('title')
    {{ $heading }}
@endsection

@section('content')
    <p>{{ $body }}</p>
@endsection
