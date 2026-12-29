<?php

namespace App\Modules\Office\Http\Controllers;

use App\Modules\Office\Models\AssistantSkill;
use Illuminate\Http\Request;

class SkillController
{
    public function store(Request $request)
    {
        AssistantSkill::create($this->validated($request));

        return back()->with('ok', __('تعلّم المساعد المهارة الجديدة. اسأله عنها.'));
    }

    public function edit(AssistantSkill $skill)
    {
        return view('assistant.skill-form', ['skill' => $skill]);
    }

    public function update(Request $request, AssistantSkill $skill)
    {
        $skill->update($this->validated($request) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('templates.index')->with('ok', __('حُفظت المهارة.'));
    }

    public function destroy(AssistantSkill $skill)
    {
        $skill->delete();

        return redirect()->route('templates.index')->with('ok', __('حُذفت المهارة.'));
    }

    private function validated(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:100'], 'keywords' => ['required', 'string', 'max:300'], 'content' => ['required', 'string', 'max:5000']]);
    }
}
