<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use LogicException;

class TelegramChangeService
{
    public function snapshot(): int
    {
        return (int) DB::table('telegram_change_clock')->where('id', 1)->value('version');
    }

    public function lock(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Telegram changes require a transaction.');
        }
        // Every writer takes this lock BEFORE channel/post locks. Holding it through
        // commit prevents a later cursor from overtaking an uncommitted lower version.
        DB::table('telegram_change_clock')->where('id', 1)->lockForUpdate()->first();
    }

    public function record(int $postId): int
    {
        $this->lock();
        $version = $this->snapshot() + 1;
        DB::table('telegram_change_clock')->where('id', 1)->update(['version' => $version]);
        DB::table('telegram_posts')->where('id', $postId)->update(['change_version' => $version]);

        return $version;
    }
}
