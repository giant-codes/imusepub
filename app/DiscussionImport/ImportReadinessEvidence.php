<?php
declare(strict_types=1);
namespace App\DiscussionImport;

final class ImportReadinessEvidence
{
    public static function implementationFingerprint(): string
    {
        $root=dirname(__DIR__,2);
        $paths=['app/DiscussionImport/ImportProfile.php','app/DiscussionImport/ProvisionalTextParser.php',
            'app/DiscussionImport/QuestionUnitEligibility.php','app/DiscussionImport/PrivateStructuralScan.php',
            'app/DiscussionImport/HistoricalDiscussionWriter.php','app/DiscussionImport/HistoricalDiscussionRecovery.php',
            'app/DiscussionImport/LocalDiscussionImport.php','docs/discussion-import/local-structural-import-profile.json'];
        $hashes=[]; foreach($paths as $path){$hashes[$path]=hash_file('sha256',$root.'/'.$path);}
        $hashes['schema']=QuestionUnitEligibility::schemaFingerprint();
        return hash('sha256',json_encode($hashes,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    }
}
