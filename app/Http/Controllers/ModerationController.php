<?php

namespace App\Http\Controllers;

use App\Services\MediaService;
use App\Services\ModerationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ModerationController extends Controller
{
    public function __construct(private ModerationService $moderation) {}

    private function reportInput(Request $r): array
    {
        return $r->validate(['target_type' => ['required', 'in:question,answer,comment'], 'target_id' => ['required', 'integer', 'min:1']]);
    }

    public function reportForm(Request $request)
    {
        $data = $this->reportInput($request);
        $target = $this->moderation->target($data['target_type'], $data['target_id']);
        abort_unless($this->moderation->eligible($data['target_type'], $target, (int) $request->user()->id), 404);

        return response()->view('moderation.report', compact('data', 'target'))->header('Cache-Control', 'private, no-store');
    }

    public function report(Request $request)
    {
        $data = $request->validate(['target_type' => ['required', 'in:question,answer,comment'], 'target_id' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'in:spam,harassment,unsafe,misleading,privacy,other'], 'note' => ['nullable', 'string', 'max:2000']]);
        $id = $this->moderation->report((int) $request->user()->id, $data['target_type'], $data['target_id'], $data['reason'], $data['note'] ?? null);

        return $request->expectsJson() ? response()->json(['report_id' => $id, 'message' => 'Your report has been sent privately to the moderation team.']) : redirect(app_url('dashboard'))->with('status', 'Your report has been sent privately to the moderation team.');
    }

    public function index(Request $request)
    {
        $this->moderation->authorize((int) $request->user()->id);
        $state = $request->validate(['state' => ['nullable', 'in:open,resolved']])['state'] ?? 'open';
        $reports = DB::table('content_reports')->where('state', $state)->orderByDesc('id')->paginate(20)->withQueryString();

        return response()->view('moderation.index', compact('reports', 'state'))->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $type, int $id)
    {
        $this->moderation->authorize((int) $request->user()->id);
        $target = $this->moderation->target($type, $id);
        $items = app(MediaService::class)->decode($target->media_json ?? null);
        foreach ($items as &$item) {
            if (str_contains($item['url'], '/attachments/')) {
                $item['url'] .= (str_contains($item['url'], '?') ? '&' : '?').'review=1';
            }
        }unset($item);
        $audits = DB::table('moderation_audits')->where('target_type', $type)->where('target_id', (string) $id)->orderByDesc('id')->limit(30)->get();

        return response()->view('moderation.show', compact('type', 'id', 'target', 'items', 'audits'))->header('Cache-Control', 'private, no-store');
    }

    public function state(Request $request, string $type, int $id)
    {
        $data = $request->validate(['action' => ['required', 'in:hide,restore'], 'reason' => ['required', 'string', 'min:3', 'max:1000']]);
        $this->moderation->state((int) $request->user()->id, $type, $id, $data['action'], $data['reason']);

        return redirect(app_url('moderation/'.$type.'/'.$id))->with('status', 'Moderation state updated. Descendants retain their own independent state.');
    }

    public function resolve(Request $request, int $report)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);
        $this->moderation->resolve((int) $request->user()->id, $report, $data['reason']);

        return redirect(app_url('moderation'))->with('status','Report resolved.');
    }
}
