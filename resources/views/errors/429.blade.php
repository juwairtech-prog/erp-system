@extends('layouts.guest')
@section('title', __('محاولات كثيرة'))
@section('content')
<p class="mb-6">{{ __('انتظر دقيقة ثم أعد المحاولة.') }}</p>
<a class="btn" href="{{ url('/') }}">{{ __('الرئيسية') }}</a>
@endsection
