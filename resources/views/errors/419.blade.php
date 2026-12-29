@extends('layouts.guest')
@section('title', __('انتهت الجلسة'))
@section('content')
<p class="mb-6">{{ __('حدّث الصفحة ثم أعد المحاولة.') }}</p>
<a class="btn" href="{{ url('/') }}">{{ __('الرئيسية') }}</a>
@endsection
