@extends('layouts.guest')
@section('title', 'حدث خطأ في النظام')
@section('content')
<p class="mb-6">لم تُحفظ العملية. أعد المحاولة، وإن تكرر الخطأ فأبلغ مدير النظام.</p>
<a class="btn" href="{{ url('/') }}">الرئيسية</a>
@endsection
