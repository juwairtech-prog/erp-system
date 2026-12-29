@extends('layouts.guest')
@section('title', __('غير مصرح لك'))
@section('content')
<p class="mb-6">{{ __('ليس لديك صلاحية لفتح هذه الصفحة. اطلبها من مدير النظام إن كنت تحتاجها.') }}</p>
<a class="btn" href="{{ url('/') }}">{{ __('الرئيسية') }}</a>
@endsection
