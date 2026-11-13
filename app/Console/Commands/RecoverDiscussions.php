<?php
namespace App\Console\Commands;

use App\DiscussionImport\HistoricalDiscussionRecovery;
use App\DiscussionImport\ImportFormatException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RecoverDiscussions extends Command
{
    protected $signature='discussions:recover {--batch= : Exact original opaque batch ID} {--execute : Explicitly recover safe batch-owned units} {--writers-quiescent : Owner has established a window with no content or logical-reference writers}';
    protected $description='Plan or explicitly recover only unchanged historical units with no later native activity';
    public function handle(HistoricalDiscussionRecovery $recovery): int
    {
        ini_set('display_errors','0');ini_set('log_errors','0');
        set_error_handler(static function():never{throw new ImportFormatException('E_RECOVERY_RUNTIME');});
        $connection=null;$dispatcher=null;$logging=false;
        try {
            if($this->option('execute')&&!$this->option('writers-quiescent'))throw new ImportFormatException('E_RECOVERY_QUIESCENT_WINDOW_REQUIRED');
            $connection=DB::connection();$dispatcher=$connection->getEventDispatcher();$logging=$connection->logging();
            $connection->disableQueryLog();$connection->unsetEventDispatcher();
            $result=$this->option('execute')?$recovery->recover((string)$this->option('batch')):$recovery->plan((string)$this->option('batch'));
            $this->line(json_encode($result,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));return self::SUCCESS;
        }catch(ImportFormatException $e){$this->line((string) json_encode(['status'=>'recovery_stopped','code'=>$e->safeCode]));return self::FAILURE;}
        catch(Throwable){$this->line('{"status":"recovery_stopped","code":"E_RECOVERY_FAILED"}');return self::FAILURE;}
        finally{if($connection!==null){if($dispatcher!==null)$connection->setEventDispatcher($dispatcher);if($logging)$connection->enableQueryLog();}restore_error_handler();}
    }
}
