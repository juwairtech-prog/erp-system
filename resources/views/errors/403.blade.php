@extends('layouts.guest')
@section('title', 'غير مصرح لك')
@section('content')
<p class="mb-6">ليس لديك صلاحية لفتح هذه الصفحة. اطلبها من مدير النظام إن كنت تحتاجها.</p>
<a class="btn" href="{{ url('/') }}">الرئيسية</a>
@endsection
