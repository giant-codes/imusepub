<?php
namespace App\Http\Controllers;

use App\Services\ContentAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class NotificationController extends Controller
{
    private const PAGE_SIZE = 25;

    public function __construct(private ContentAccess $access) {}

    public function index(Request $request): Response
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $userId = (int) $request->user()->id;
        $notifications = $this->query($userId)->paginate(self::PAGE_SIZE)->withQueryString();
        $notifications->setCollection($notifications->getCollection()->map(fn ($item) => $this->present($item, $userId)));
        // Preserve established GET acknowledgment, limited to this recipient's displayed page.
        if ($notifications->isNotEmpty()) {
            DB::table('notifications')->where('user_id', $userId)->whereIn('id', $notifications->pluck('id'))->update(['is_read' => 1]);
        }
        return response()->view('notifications.index', ['section' => 'notifications', 'notifications' => $notifications, 'items' => $notifications->getCollection()])->header('Cache-Control', 'no-store, private');
    }

    public function poll(Request $request): JsonResponse { return $this->payload($request); }

    public function markRead(Request $request): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:mark_read'],
            'ids' => ['required', 'array', 'max:50'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        DB::table('notifications')->where('user_id', $request->user()->id)->whereIn('id', $data['ids'])->update(['is_read' => 1]);
        return $this->payload($request);
    }

    private function query(int $userId)
    {
        return DB::table('notifications')->where('user_id', $userId)->orderByDesc('created_at')->orderByDesc('id');
    }

    private function present(object $item, int $userId): object
    {
        $item = $this->access->notification($item, $userId);
        $item->id = (int) $item->id;
        $item->is_read = (int) $item->is_read;
        $item->link = app_media_url($item->link ?? '');
        return $item;
    }

    private function payload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'summary' => ['nullable', 'boolean'],
            'ids' => ['nullable', 'array', 'max:'.($request->isMethod('GET') ? 25 : 50)],
            'ids.*' => ['integer', 'min:1', 'distinct'],
        ]);
        $userId = (int) $request->user()->id;
        $page = isset($data['page']) ? (int) $data['page'] : null;
        // Existing callers retain bounded newest-50 items; the badge can request count only.
        $items = collect();
        $hasMore = false;
        if (!$request->boolean('summary')) {
            if ($request->isMethod('GET') && isset($data['ids'])) {
                // Refresh the same visible historical records without moving their page.
                $items = $this->query($userId)->whereIn('id', $data['ids'])->limit(self::PAGE_SIZE)->get()->map(fn ($item) => $this->present($item, $userId))->values();
            } else {
                $size = $page === null ? 50 : self::PAGE_SIZE;
                $rows = $this->query($userId)->offset(($page === null ? 0 : $page - 1) * $size)->limit($size + 1)->get();
                $hasMore = $rows->count() > $size;
                $items = $rows->take($size)->map(fn ($item) => $this->present($item, $userId))->values();
            }
        }
        return response()->json([
            'unread' => DB::table('notifications')->where('user_id', $userId)->where('is_read', 0)->count(),
            'items' => $items,
            'page' => $page ?? 1,
            'has_more' => $hasMore,
            'next_page' => $hasMore ? ($page === null ? 3 : $page + 1) : null,
        ])->header('Cache-Control', 'no-store, private');
    }
}
