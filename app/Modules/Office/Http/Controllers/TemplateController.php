<?php

namespace App\Modules\Office\Http\Controllers;

use App\Modules\Office\Models\AssistantSkill;
use App\Modules\Office\Models\LetterTemplate;
use App\Modules\Office\Services\LetterText;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ما يعلّمه مدير الشركة للمساعد: القوالب والمهارات. */
class TemplateController
{
    public function index()
    {
        return view('assistant.teach', ['templates' => LetterTemplate::orderBy('type')->orderBy('id')->get(), 'skills' => AssistantSkill::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        LetterTemplate::create($this->validated($request));

        return back()->with('ok', __('أُضيف القالب.'));
    }

    public function edit(LetterTemplate $template)
    {
        return view('assistant.template-form', ['template' => $template, 'words' => LetterText::WORDS]);
    }

    public function update(Request $request, LetterTemplate $template)
    {
        $template->update($this->validated($request) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('templates.index')->with('ok', __('حُفظ القالب.'));
    }

    public function destroy(LetterTemplate $template)
    {
        $template->delete();

        return redirect()->route('templates.index')->with('ok', __('حُذف القالب.'));
    }

    private function validated(Request $request): array
    {
        return $request->validate(['type' => ['required', Rule::in(array_keys(LetterTemplate::TYPES))], 'name' => ['required', 'string', 'max:100'], 'body' => ['required', 'string', 'max:5000']]);
    }
}
