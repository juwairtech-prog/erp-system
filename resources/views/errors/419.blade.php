@extends('layouts.guest')
@section('title', 'انتهت الجلسة')
@section('content')
<p class="mb-6">حدّث الصفحة ثم أعد المحاولة.</p>
<a class="btn" href="{{ url('/') }}">الرئيسية</a>
@endsection
