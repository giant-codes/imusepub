<?php

namespace App\Console\Commands;

use App\Services\ModerationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ManageModerationPermission extends Command
{
    protected $signature = 'quesvi:moderator {action : grant or revoke} {user_id : Explicit existing local user ID} {--reason= : Audit reason}';

    protected $description = 'Grant or revoke global moderation explicitly; community roles never imply this permission.';

    public function handle(ModerationService $moderation): int
    {
        $action = $this->argument('action');
        $id = filter_var($this->argument('user_id'), FILTER_VALIDATE_INT);
        $reason = trim((string) $this->option('reason'));
        if (! in_array($action, ['grant', 'revoke'], true) || ! $id || $id < 1 || ! DB::table('users')->where('id', $id)->exists() || $reason === '' || mb_strlen($reason) > 1000) {
            $this->error('Choose grant/revoke, an explicit existing user ID and --reason (1–1000 characters).');

            return self::FAILURE;
        }
        DB::transaction(function () use ($action, $id, $reason, $moderation) {
            DB::table('users')->where('id', $id)->lockForUpdate()->first();
            if ($action === 'grant') {
                DB::table('moderation_permissions')->insertOrIgnore(['user_id' => $id, 'granted_at' => now()]);
            } else {
                DB::table('moderation_permissions')->where('user_id', $id)->delete();
            }$moderation->audit(null, 'permission', $id, $action, $reason, ['origin' => 'explicit-cli']);
        });
        $this->info('Global moderation '.$action.' recorded for user ID '.$id.'.');

        return self::SUCCESS;
    }
}
