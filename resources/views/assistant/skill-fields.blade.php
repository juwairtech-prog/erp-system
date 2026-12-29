<x-input name="name" label="اسم المهارة" :value="$skill?->name" required placeholder="{{ __('سياسة العهدة') }}" />
<x-input name="keywords" label="كلمات تدل عليها" :value="$skill?->keywords" required placeholder="{{ __('عهدة استلام تسليم جوال لابتوب') }}" hint="الكلمات التي قد يكتبها الموظف، بينها مسافات." />
<x-area name="content" label="الجواب أو الخطوات" :value="$skill?->content" required rows="7" />
