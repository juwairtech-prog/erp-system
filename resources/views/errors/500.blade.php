@extends('layouts.guest')
@section('title', __('حدث خطأ في النظام'))
@section('content')
<p class="mb-6">{{ __('لم تُحفظ العملية. أعد المحاولة، وإن تكرر الخطأ فأبلغ مدير النظام.') }}</p>
<a class="btn" href="{{ url('/') }}">{{ __('الرئيسية') }}</a>
@endsection
