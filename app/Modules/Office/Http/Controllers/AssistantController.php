<?php

namespace App\Modules\Office\Http\Controllers;

use App\Modules\Core\Models\Setting;
use App\Modules\Office\Services\Assistant;
use Illuminate\Http\Request;
use Throwable;

/** لا تُحفظ الأسئلة ولا الأجوبة في الخادم. */
class AssistantController
{
    public function __construct(private Assistant $assistant) {}

    public function show(Request $request)
    {
        return view('assistant.show', ['engine' => $this->assistant->engine(), 'model' => Setting::get('assistant_model'), 'isEmployee' => (bool) $request->user()->employee]);
    }

    public function ask(Request $request)
    {
        $q = $request->validate(['q' => ['required', 'string', 'max:1000']])['q'];
        $found = $this->assistant->look($request->user(), $q);
        $out = ['answer' => $found['answer'], 'links' => $found['links']];

        return response()->json(match ($this->assistant->engine()) {
            'device' => $out + ['messages' => $found['messages']],
            'server' => $this->server($found['messages'], $out),
            default => $out,
        });
    }

    /** تحسين صياغة نص خطاب. */
    public function write(Request $request)
    {
        $text = $request->validate(['text' => ['required', 'string', 'max:5000']])['text'];
        $messages = $this->assistant->rewrite($text);

        return response()->json(match ($this->assistant->engine()) {
            'device' => ['messages' => $messages],
            'server' => $this->server($messages, ['answer' => null]),
            default => abort(404),
        });
    }

    private function server(array $messages, array $fallback): array
    {
        try {
            return ['answer' => $this->assistant->complete($messages)] + $fallback;
        } catch (Throwable $e) {
            report($e);

            // إن تعطل النموذج بقي جواب الدليل
            return $fallback + ['notice' => __('النموذج اللغوي لا يرد الآن، وهذا الجواب من دليل النظام.')];
        }
    }
}
