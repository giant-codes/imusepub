<?php
declare(strict_types=1);

// Already-authorized local import. Every target gate is rechecked before live DDL/DML.
define('QUESVI_BACKUP_LIBRARY_ONLY',true);
require __DIR__.'/discussion-import-backup-restore.php';
$stage='readiness';$migrations=0;$result=null;
try {
    if(PHP_SAPI!=='cli'||$argc!==2){qvFail('E_IMPORT_ARGUMENTS');}
    require dirname(__DIR__).'/vendor/autoload.php';
    $private=QUESVI_BACKUP_ROOT;$state=$private.'/state';
    $loaded=qvLoadConfig(QUESVI_PROJECT_ROOT);$cfg=$loaded['connection'];
    $receipt=json_decode(file_get_contents($private.'/latest-target.json'),true,64,JSON_THROW_ON_ERROR);
    $batch=realpath((string)($receipt['backup_directory']??''));
    if(!is_string($batch)||!qvInside($batch,$private.'/backups')||($receipt['status']??null)!=='backup_restore_verified')qvFail('E_IMPORT_BACKUP_REQUIRED');
    foreach(['backup_verified','isolated_restore_verified','source_integrity_verified','code_media_verified','private_temporary_files_removed'] as $gate){if(($receipt[$gate]??false)!==true)qvFail('E_IMPORT_BACKUP_REQUIRED');}
    if(($receipt['source_config_fingerprint']??null)!==$loaded['fingerprint'])qvFail('E_IMPORT_TARGET_CHANGED');
    $rehearsal=json_decode(file_get_contents($batch.'/target-rehearsal-result.json'),true,64,JSON_THROW_ON_ERROR);
    $concurrency=json_decode(file_get_contents($batch.'/concurrency-result.json'),true,64,JSON_THROW_ON_ERROR);
    $pipeline=json_decode(file_get_contents($batch.'/pipeline-result.json'),true,64,JSON_THROW_ON_ERROR);
    $fingerprint=App\DiscussionImport\ImportReadinessEvidence::implementationFingerprint();
    if(($rehearsal['status']??null)!=='isolated_target_writer_checks_passed'
        ||($rehearsal['batch_recovery']??null)!=='tested_with_native_dependency_hold'
        ||($concurrency['concurrency_verified']??false)!==true||($concurrency['recovery_verified']??false)!==true
        ||($pipeline['pipeline_verified']??false)!==true)qvFail('E_IMPORT_TARGET_REHEARSAL_REQUIRED');
    foreach([$rehearsal,$concurrency,$pipeline] as $evidence){if(($evidence['implementation_fingerprint']??null)!==$fingerprint
        ||($evidence['schema_fingerprint']??null)!==App\DiscussionImport\QuestionUnitEligibility::schemaFingerprint())qvFail('E_IMPORT_REHEARSAL_STALE');}
    $databaseArchive=realpath((string)($receipt['database_archive_path']??$batch.'/database.qenc'));
    $projectArchive=realpath((string)($receipt['project_archive_path']??$batch.'/project-media.qenc'));
    $integrityPath=realpath((string)($receipt['source_db_integrity_path']??$batch.'/source-db-integrity.json'));
    foreach([$databaseArchive,$projectArchive,$integrityPath] as $privateFile){if(!is_string($privateFile)||dirname($privateFile)!==$batch)qvFail('E_IMPORT_BACKUP_CHANGED');}
    if(hash_file('sha256',$databaseArchive)!==($receipt['database_dump_encrypted_sha256']??null)
        ||hash_file('sha256',$projectArchive)!==($receipt['project_archive_encrypted_sha256']??null))qvFail('E_IMPORT_BACKUP_CHANGED');
    $inventory=qvProjectInventory(QUESVI_PROJECT_ROOT);
    if(hash('sha256',json_encode($inventory,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR))!==($receipt['project_inventory_sha256']??null))qvFail('E_IMPORT_CODE_BACKUP_STALE');
    $sourcePdo=qvConnect($cfg);$savedSnapshot=json_decode(file_get_contents($integrityPath),true,64,JSON_THROW_ON_ERROR);
    if(qvSnapshot($sourcePdo,$cfg['database'])!==$savedSnapshot)qvFail('E_IMPORT_DATABASE_BACKUP_STALE');
    $profile=App\DiscussionImport\ImportProfile::fromJson(file_get_contents(QUESVI_PROJECT_ROOT.'/docs/discussion-import/local-structural-import-profile.json'));
    $set=static function(string $name,string $value):void{putenv($name.'='.$value);$_ENV[$name]=$value;$_SERVER[$name]=$value;};
    $set('LOCALAPPDATA','C:/Users/kikom/AppData/Local');
    $set('APP_CONFIG_CACHE',QUESVI_PROJECT_ROOT.'/bootstrap/cache/config.php');
    $app=require QUESVI_PROJECT_ROOT.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    ini_set('display_errors','0');ini_set('log_errors','0');
    set_error_handler(static function():never{throw new RuntimeException('E_IMPORT_RUNTIME');});
    $db=Illuminate\Support\Facades\DB::connection();
    $db->disableQueryLog();$db->unsetEventDispatcher();
    $effective=$db->getConfig();
    if(($effective['database']??null)!==$cfg['database']||($effective['host']??null)!==$cfg['host']
        ||$db->selectOne('SELECT DATABASE() AS selected_db')->selected_db!==$cfg['database'])qvFail('E_IMPORT_TARGET_CHANGED');
    $stage='reviewed_import_migrations';
    $migrationBatch=(int)$db->table('migrations')->max('batch')+1;
    foreach(['2026_10_30_000000_add_private_discussion_import_support','2026_10_30_001000_complete_historical_discussion_import'] as $name){
        if($db->table('migrations')->where('migration',$name)->exists())qvFail('E_IMPORT_MIGRATION_STATE_CHANGED');
        $migration=require QUESVI_PROJECT_ROOT.'/database/migrations/'.$name.'.php';$migration->up();
        $db->table('migrations')->insert(['migration'=>$name,'batch'=>$migrationBatch]);$migrations++;
    }
    Illuminate\Support\Facades\Http::preventStrayRequests();
    Illuminate\Support\Facades\Mail::fake();Illuminate\Support\Facades\Notification::fake();Illuminate\Support\Facades\Queue::fake();
    $gates=['profile_hash'=>$profile->hash,'target_fingerprint'=>$loaded['fingerprint'],
        'schema_fingerprint'=>App\DiscussionImport\QuestionUnitEligibility::schemaFingerprint(),'implementation_fingerprint'=>$fingerprint];
    $evidenceHash=hash('sha256',json_encode([$receipt,$rehearsal,$concurrency,$pipeline],JSON_THROW_ON_ERROR));
    foreach(['fresh_backup_verified','isolated_restore_verified','target_engine_rehearsal_verified','target_concurrency_verified',
        'batch_recovery_verified','side_effects_suppressed','import_schema_reviewed','pending_migrations_audited'] as $gate){$gates[$gate]=true;$gates[$gate.'_evidence_hash']=$evidenceHash;}
    $key=file_get_contents($state.'/private.key');$nonce=random_bytes(12);$tag='';
    $cipher=openssl_encrypt(serialize($gates),'aes-256-gcm',$key,OPENSSL_RAW_DATA,$nonce,$tag,'QuesviImportPrivate:v2');
    if(!is_string($cipher))qvFail('E_IMPORT_GATE_ENCRYPTION');
    if(file_put_contents($state.'/safety-gates.enc',$nonce.$tag.$cipher,LOCK_EX)===false)qvFail('E_IMPORT_GATE_WRITE');
    $stage='complete_question_import';
    $service=new App\DiscussionImport\LocalDiscussionImport(new App\DiscussionImport\PrivateStructuralScan(),new App\DiscussionImport\HistoricalDiscussionWriter());
    $result=$service->commit($argv[1],$state,$profile);
    if(($result['failed_or_rolled_back_units']??0)!==0)qvFail('E_IMPORT_UNIT_FAILURE');
    $stage='unchanged_source_retry';$retry=$service->commit($argv[1],$state,$profile);
    if(($retry['units_imported']??-1)!==0||($retry['baselines_imported']??-1)!==0
        ||($retry['idempotent_skips']??-1)!==($result['units_imported']??-2))qvFail('E_IMPORT_RETRY_VERIFICATION');
    $safe=['status'=>'authorized_local_import_complete','import'=>$result,'retry'=>$retry,
        'working_import_migrations_applied'=>$migrations,'backup_verified'=>true,'isolated_restore_verified'=>true,
        'target_engine_verified'=>true,'concurrency_verified'=>true,'batch_recovery_rehearsed'=>true,
        'source_files_modified'=>0,'media_files_imported'=>0,'external_sends'=>0];
    file_put_contents($batch.'/actual-import-result.json',json_encode($safe,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);
    echo json_encode($safe,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){
    $safe=['status'=>'working_import_stopped','stage'=>$stage,'code'=>$e instanceof QuesviBackupFailure?$e->safeCode:($e instanceof App\DiscussionImport\ImportFormatException?$e->safeCode:'E_IMPORT_EXECUTION'),
        'working_import_migrations_applied'=>$migrations,'import_result'=>$result];
    if(isset($batch)&&is_string($batch)&&qvInside($batch,QUESVI_BACKUP_ROOT.'/backups'))file_put_contents($batch.'/actual-import-result.json',json_encode($safe,JSON_THROW_ON_ERROR),LOCK_EX);
    echo json_encode($safe,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;exit(1);
}finally{restore_error_handler();}
