@extends('layouts.app')
@section('title', $account->exists ? __('تعديل حساب ').$account->name : __('إضافة حساب'))
@section('content')
@if ($locked)<p class="mb-5 max-w-2xl">{{ __('هذا حساب أساسي أو عليه حركة، لذلك يمكن تغيير اسمه فقط دون رمزه وموضعه.') }}</p>@endif
<form method="post" action="{{ $account->exists ? route('accounts.update', $account) : route('accounts.store') }}" class="card p-6 max-w-2xl grid sm:grid-cols-2 gap-5">
    @csrf @if ($account->exists) @method('put') @endif
    <x-input name="name" label="اسم الحساب" :value="$account->name" required />
    @unless ($locked)
        <x-input name="code" label="رمز الحساب" :value="$account->code" required inputmode="numeric" hint="ابدأه برمز الحساب الرئيسي، مثل 1108 تحت 11." />
        <x-select name="parent_id" label="الحساب الرئيسي" :options="$parents->mapWithKeys(fn ($p) => [$p->id => $p->code.' - '.__($p->name)])" :value="$account->parent_id" hint="يأخذ الحساب نوعه من الحساب الرئيسي." />
        <div class="sm:col-span-2"><x-check name="is_group" label="حساب تجميعي" hint="يجمع حسابات تحته، ولا تُسجَّل عليه قيود." :checked="$errors->any() ? old('is_group') : $account->is_group" /></div>
    @endunless
    @unless ($account->system_key || ($account->exists && $account->parent_id === null))
        <div class="sm:col-span-2"><x-check name="is_active" label="الحساب نشط" :checked="$errors->any() ? old('is_active') : $account->is_active" /></div>
    @endunless
    <div class="sm:col-span-2 flex gap-3"><button class="btn">{{ __('حفظ الحساب') }}</button><a class="btn-quiet" href="{{ route('accounts.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection
