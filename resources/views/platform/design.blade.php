@extends('platform.layout')
@section('title', __('تصميم :v1', ['v1' => $company->name]))
@section('actions')<a class="btn-quiet" href="{{ route('platform.companies.show', $company) }}">{{ __('رجوع') }}</a>@endsection
@section('content')
<form method="post" action="{{ route('platform.companies.design', $company) }}" class="card p-6 space-y-6">@csrf @method('put')
    @include('platform.design-fields')
    <div class="border-t border-line pt-5 flex flex-wrap items-end gap-4"><button class="btn">{{ __('حفظ التصميم') }}</button><div class="min-w-64"><x-input name="save_as" label="احفظه قالبًا أيضًا باسم" maxlength="60" /></div></div>
</form>
<p class="mt-4 text-muted">{{ __('الشعار واسم الشركة ولون الخطابات والبطاقات تغيرها الشركة من إعداداتها.') }}</p>
@endsection
