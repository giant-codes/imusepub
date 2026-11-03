<?php
declare(strict_types=1);
define('QUESVI_GRANT_LIBRARY_ONLY',true);
require __DIR__.'/prepare-quesvi-rehearsal-grant.php';
try {
    $sql=qvGrantSql('quesvi_import_rehearsal_311eb8477d296e33',"synthetic'o\\name@localhost",'utf8mb4','utf8mb4_unicode_ci');
    $expected='`quesvi\\_import\\_rehearsal\\_311eb8477d296e33`.*';
    if(!str_contains($sql,$expected)||!str_contains($sql,"'synthetic''o\\name'@'localhost'")
        ||str_contains($sql,'WITH GRANT OPTION')||str_contains($sql,' ON *.*')||str_contains($sql,'IDENTIFIED'))throw new RuntimeException('E_GRANT_TEST');
    $rejected=false;try{qvGrantSql('other_schema','synthetic@localhost','utf8mb4','utf8mb4_unicode_ci');}catch(QuesviBackupFailure){$rejected=true;}
    if(!$rejected)throw new RuntimeException('E_GRANT_TEST');
    echo '{"status":"grant_sql_fixture_verified","checks":5,"database_access":false}'.PHP_EOL;
} catch(Throwable){echo '{"status":"failed","code":"E_GRANT_FIXTURE","database_access":false}'.PHP_EOL;exit(1);}finally{restore_error_handler();}
