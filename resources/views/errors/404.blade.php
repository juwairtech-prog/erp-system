@extends('layouts.guest')
@section('title', 'الصفحة غير موجودة')
@section('content')
<p class="mb-6">تحقق من الرابط، أو ارجع إلى الرئيسية.</p>
<a class="btn" href="{{ url('/') }}">الرئيسية</a>
@endsection
