@extends('layouts.guest')
@section('title', __('الصفحة غير موجودة'))
@section('content')
<p class="mb-6">{{ __('تحقق من الرابط، أو ارجع إلى الرئيسية.') }}</p>
<a class="btn" href="{{ url('/') }}">{{ __('الرئيسية') }}</a>
@endsection
