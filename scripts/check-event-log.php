<?php
/** Read-only log parser, permission, archive and cursor regressions. */
require_once __DIR__ . '/../share/modern_ui_security.inc.php';
require_once __DIR__ . '/../share/modern_ui_logs.inc.php';
$count = 0;
function checkLog($condition, string $label): void {
    global $count;
    if (!$condition) throw new RuntimeException('FAILED: ' . $label);
    $count++;
}
$dir = sys_get_temp_dir() . '/nagios-log-test-' . bin2hex(random_bytes(6));
mkdir($dir, 0700); mkdir($dir . '/archives', 0700);
try {
    $cache = $dir . '/objects.cache';
    file_put_contents($cache, "define contact {\ncontact_name alice\n}\ndefine contactgroup {\ncontactgroup_name ops\nmembers alice\n}\ndefine contactgroup {\ncontactgroup_name parent\ncontactgroup_members ops,parent\n}\n");
    $main = ['object_cache_file' => $cache, 'log_file' => $dir . '/nagios.log', 'log_archive_path' => $dir . '/archives', 'use_timezone' => 'UTC'];
    checkLog(modernUiLogsAuthorized(['authorized_for_system_information' => 'alice'], $main, ['REMOTE_USER' => 'alice']), 'explicit system entitlement');
    checkLog(!modernUiLogsAuthorized(['authorized_for_system_information' => 'alice'], $main, ['REMOTE_USER' => 'bob']), 'other users denied');
    checkLog(!modernUiLogsAuthorized(['authorized_for_system_information' => '*'], $main, ['HTTP_REMOTE_USER' => 'alice']), 'forwarded identity cannot authenticate');
    checkLog(modernUiLogsAuthorized(['authorized_for_system_information' => '*'], $main, ['REMOTE_USER' => 'bob']), 'native wildcard entitlement');
    checkLog(modernUiLogsAuthorized(['use_authentication' => '0'], $main, []), 'native authentication-disabled mode');
    checkLog(modernUiLogsAuthorized(['default_user_name' => 'alice', 'authorized_for_system_information' => 'alice'], $main, []), 'native default identity');
    checkLog(modernUiLogsAuthorized(['use_ssl_authentication' => '1', 'authorized_for_system_information' => 'alice'], $main, ['SSL_CLIENT_S_DN_CN' => 'alice', 'REMOTE_USER' => 'bob']), 'SSL identity');
    checkLog(modernUiLogsAuthorized(['authorized_contactgroup_for_system_information' => 'parent'], $main, ['REMOTE_USER' => 'alice']), 'nested contact group and cycle');
    checkLog(!modernUiLogsAuthorized(['authorized_contactgroup_for_system_information' => 'ops'], $main, ['REMOTE_USER' => 'bob']), 'nonmember denied');
    file_put_contents($cache, "define contactgroup {\ncontactgroup_name ops\nmembers alice\n}\n");
    checkLog(!modernUiLogsAuthorized(['authorized_contactgroup_for_system_information' => 'ops'], $main, ['REMOTE_USER' => 'alice']), 'contact must exist just as native authorization requires');
    $examples = [
        ['SERVICE ALERT: host-a;HTTP API;CRITICAL;HARD;3;broken;semicolon output', 'host-a','HTTP API','CRITICAL','alerts','broken;semicolon output'],
        ['HOST ALERT: host-a;DOWN;SOFT;1;No response', 'host-a','','DOWN','alerts','No response'],
        ['SERVICE NOTIFICATION: alice;host-a;HTTP API;CUSTOM (CRITICAL);notify;sent', 'host-a','HTTP API','CRITICAL','notifications','sent'],
        ['HOST NOTIFICATION: alice;host-a;UP;notify;restored', 'host-a','','UP','notifications','restored'],
        ['SERVICE DOWNTIME ALERT: host-a;HTTP API;STARTED;maintenance', 'host-a','HTTP API','STARTED','downtime','maintenance'],
        ['HOST FLAPPING ALERT: host-a;STOPPED;stable', 'host-a','','STOPPED','flapping','stable'],
        ['PASSIVE SERVICE CHECK: host-a;HTTP API;2;passive failure', 'host-a','HTTP API','CRITICAL','passive','passive failure'],
        ['PASSIVE HOST CHECK: host-a;0;passive UP', 'host-a','','UP','passive','passive UP'],
        ['CURRENT SERVICE STATE: host-a;HTTP API;WARNING;HARD;2;state', 'host-a','HTTP API','WARNING','states','state'],
        ['INITIAL HOST STATE: host-a;UP;HARD;1;initial', 'host-a','','UP','states','initial'],
        ['SERVICE EVENT HANDLER: host-a;HTTP API;CRITICAL;HARD;3;handler', 'host-a','HTTP API','CRITICAL','handlers','handler'],
        ['EXTERNAL COMMAND: SCHEDULE_SVC_CHECK;host-a;HTTP API;100', 'host-a','HTTP API','','commands','SCHEDULE_SVC_CHECK;host-a;HTTP API;100'],
        ['EXTERNAL COMMAND: SCHEDULE_HOST_SVC_CHECKS;host-a;100', 'host-a','','','commands','SCHEDULE_HOST_SVC_CHECKS;host-a;100'],
        ['EXTERNAL COMMAND: DEL_HOST_COMMENT;123', '','','','commands','DEL_HOST_COMMENT;123'],
        ['EXTERNAL COMMAND: ENABLE_NOTIFICATIONS', '','','','commands','ENABLE_NOTIFICATIONS'],
        ['FUTURE EVENT: text mentioning host-a', '','','','other','text mentioning host-a'],
    ];
    foreach ($examples as [$body,$host,$service,$state,$kind,$message]) {
        $entry = modernUiParseLog('[1765368000] ' . $body);
        checkLog($entry['host'] === $host && $entry['service'] === $service && $entry['state'] === $state && $entry['kind'] === $kind && $entry['message'] === $message, 'schema ' . $body);
        checkLog($entry['raw'] === '[1765368000] ' . $body, 'raw entry preserved');
    }
    checkLog(modernUiParseLog('no timestamp') === null, 'malformed lines ignored');
    $a = strtotime('2026-12-09 00:00:00 UTC'); $b = strtotime('2026-12-10 00:00:00 UTC');
    $archive = [];
    for ($i=0;$i<151;$i++) $archive[] = '[' . ($a+$i) . '] SERVICE ALERT: old-host;Old Service;CRITICAL;HARD;1;archive ' . $i;
    file_put_contents($dir . '/archives/nagios-12-10-2026-00.log', implode("\n", $archive) . "\n");
    $current = [];
    for ($i=0;$i<151;$i++) $current[] = '[' . ($b+$i) . '] SERVICE ALERT: new-host;HTTP API;WARNING;HARD;1;current ' . $i;
    file_put_contents($main['log_file'], implode("\n", $current));
    $query = ['from'=>$a, 'to'=>$b+200,'host'=>'','service'=>'','q'=>'','types'=>[],'state'=>''];
    $cursor = ''; $seen = []; $loops=0;
    do {
        $result = modernUiSearchLogs($main, $query, $cursor, 37);
        foreach ($result['items'] as $entry) $seen[] = $entry['raw'];
        $cursor = $result['cursor']; checkLog(++$loops < 20, 'pagination terminates');
    } while (!$result['complete']);
    checkLog(count($seen)===302 && count(array_unique($seen))===302, 'all matching events across files with no gaps or duplicate page boundaries');
    checkLog($seen===array_merge(array_reverse($current),array_reverse($archive)), 'newest entries first across archive boundary');
    $filtered = $query; $filtered['host']='old-host'; $filtered['service']='Old Service'; $filtered['q']='archive 150';
    $result=modernUiSearchLogs($main,$filtered);checkLog(count($result['items'])===1 && $result['complete'], 'historical exact host/service plus text');
    $filtered['host']='archive';checkLog(modernUiSearchLogs($main,$filtered)['items']===[], 'host filter is not free-text matching');
    $filtered=$query;$filtered['from']=$a+50;$filtered['to']=$a+52;
    checkLog(count(modernUiSearchLogs($main,$filtered)['items'])===3, 'inclusive timestamp boundaries');
    $filtered=$query;$filtered['types']=['notifications'];checkLog(modernUiSearchLogs($main,$filtered)['items']===[], 'event type filter');
    $filtered=$query;$filtered['state']='recovery';checkLog(modernUiSearchLogs($main,$filtered)['items']===[], 'recovery filter');
    $filtered['state']='problems';checkLog(count(modernUiSearchLogs($main,$filtered)['items'])===100, 'problem states');
    $result=modernUiSearchLogs($main,$query,'',3);$tampered=$query;$tampered['q']='different';
    try {modernUiSearchLogs($main,$tampered,$result['cursor']);checkLog(false,'cursor filter binding');} catch(InvalidArgumentException $expected){checkLog(true,'cursor filter binding');}
    try {modernUiSearchLogs($main,$query,'../../etc/passwd');checkLog(false,'invalid cursor');} catch(InvalidArgumentException $expected){checkLog(true,'invalid cursor');}
    rename($main['log_file'],$dir.'/rotated.log');file_put_contents($main['log_file'],"[$b] restarted\n");
    try {modernUiSearchLogs($main,$query,$result['cursor']);checkLog(false,'rotation');} catch(RuntimeException $expected){checkLog(strpos($expected->getMessage(),'changed')!==false,'rotation detected without silently skipping');}
    // Multi-block lines and incomplete trailing newline: reverse exactly once.
    $long=[];for($i=0;$i<4000;$i++)$long[]="[$b] test-".$i.' '.str_repeat('x',$i%180);
    file_put_contents($main['log_file'],implode("\n",$long)."\n");$handle=fopen($main['log_file'],'rb');$actual=[];
    foreach(modernUiReverseLog($handle,filesize($main['log_file'])) as [$line,$offset])$actual[]=$line;fclose($handle);
    checkLog($actual===array_reverse($long),'reverse reader crosses 64KB block boundaries');
    // Sparse search exceeds one scan budget; continuation must still find it.
    file_put_contents($main['log_file'],"[$b] sparse-target\n".str_repeat("[$b] ".str_repeat('x',100)."\n",45000));
    $filtered=$query;$filtered['q']='sparse-target';$result=modernUiSearchLogs($main,$filtered);checkLog(!$result['complete']&&$result['cursor']!==null,'bounded sparse scan returns a continuation');
    $next=modernUiSearchLogs($main,$filtered,$result['cursor']);checkLog(count($next['items'])===1,'sparse continuation finds event beyond first scan batch');
    // Shared log/alert authorization: never expose global records to object-only users.
    file_put_contents($cache, "define contact {\ncontact_name alice\n}\ndefine contact {\ncontact_name bob\n}\ndefine contactgroup {\ncontactgroup_name ops\nmembers alice\n}\ndefine host {\nhost_name host-a\ncontact_groups ops\n}\ndefine host {\nhost_name host-b\ncontacts bob\n}\ndefine host {\nhost_name escalated\n}\ndefine hostescalation {\nhost_name escalated\ncontacts alice\n}\ndefine service {\nhost_name host-a\nservice_description HTTP API\n}\ndefine service {\nhost_name host-b\nservice_description Private\ncontacts bob\n}\ndefine service {\nhost_name host-b\nservice_description Shared\n}\ndefine serviceescalation {\nhost_name host-b\nservice_description Shared\ncontacts alice\n}\n");
    $access = modernUiLogAccess([], $main, ['REMOTE_USER'=>'alice']);
    checkLog(!$access['system'] && $access['hosts']['host-a'] && !$access['hosts']['host-b'], 'object-only contacts and groups');
    checkLog($access['hosts']['escalated'] && $access['services']['host-b']['Shared'] && !$access['services']['host-b']['Private'], 'escalation contacts and service isolation');
    checkLog($access['services']['host-a']['HTTP API'], 'host permission grants services on host');
    checkLog(modernUiLogAccess(['authorized_for_all_services'=>'alice'], $main, ['REMOTE_USER'=>'alice'])['services']['host-b']['Private'], 'all services entitlement');
    checkLog(modernUiLogAccess(['authorized_contactgroup_for_all_hosts'=>'ops'], $main, ['REMOTE_USER'=>'alice'])['hosts']['host-b'], 'all hosts contactgroup entitlement');
    checkLog(!modernUiLogAccess([], $main, ['REMOTE_USER'=>'stranger'])['hosts']['host-a'], 'noncontact denied');
    $alert = modernUiParseLog("[$b] SERVICE ALERT: host-a;HTTP API;CRITICAL;HARD;3;broken");
    $soft = modernUiParseLog("[$b] HOST ALERT: host-a;DOWN;SOFT;1;retry");
    $notification = modernUiParseLog("[$b] SERVICE NOTIFICATION: alice;host-a;HTTP API;CRITICAL;notify;sent");
    $recovery = modernUiParseLog("[$b] SERVICE ALERT: host-a;HTTP API;OK;HARD;1;restored");
    checkLog($alert['stateType']==='HARD' && $soft['stateType']==='SOFT' && $notification['stateType']==='', 'explicit HARD SOFT schema');
    checkLog(modernUiLogVisible($alert,$access) && !modernUiLogVisible($notification,$access) && !modernUiLogVisible(modernUiParseLog("[$b] Nagios started"),$access), 'object-only history excludes notifications commands and system logs');
    $private = modernUiParseLog("[$b] SERVICE ALERT: host-b;Private;CRITICAL;HARD;1;secret");
    checkLog(!modernUiLogVisible($private,$access), 'private service excluded');
    $filtered=$query;$filtered['stateType']='HARD';checkLog(modernUiLogMatches($alert,$filtered)&&!modernUiLogMatches($soft,$filtered),'HARD SOFT filtering');
    $filtered=$query;$filtered['state']='CRITICAL';checkLog(modernUiLogMatches($alert,$filtered)&&!modernUiLogMatches($recovery,$filtered),'exact state drilldown');
    $filtered=$query;$filtered['hour']='1';$filtered['weekday']='3';$filtered['timezone']='Europe/Rome';
    checkLog(modernUiLogMatches($alert,$filtered),'hour weekday timezone filtering');
    $filtered['hour']='0';checkLog(!modernUiLogMatches($alert,$filtered),'hour drilldown excludes other hours');
    $stats=modernUiLogAnalytics([$alert,$alert,$soft,$notification,$recovery],'Europe/Rome');
    checkLog($stats['total']===5 && $stats['alerts']===4 && $stats['notifications']===1 && $stats['problems']===3 && $stats['recoveries']===1,'alert records retries recoveries and notifications counted separately');
    checkLog($stats['hosts']['host-a']===4 && $stats['services'][json_encode(['host-a','HTTP API'])]===3,'top objects count alert records only');
    checkLog($stats['days']['2026-12-10']===4 && $stats['hours'][1]===4 && $stats['weekdays'][3]===4,'analytics timezone daily hourly weekday buckets');
    checkLog($stats['stateTypes']['HARD']===3 && $stats['stateTypes']['SOFT']===1,'analytics HARD SOFT totals');
    $restricted=$query;$restricted['_access']=$access;checkLog(!modernUiLogMatches($private,$restricted)&&modernUiLogMatches($alert,$restricted),'shared scan enforces object permissions');
    file_put_contents($main['log_file'], str_repeat("[$b] SERVICE ALERT: host-a;HTTP API;CRITICAL;HARD;3;batch\n", 5001));
    $batchQuery=$query;$batchQuery['from']=$b;$cursor='';$total=0;$alertTotal=0;$batches=0;
    do {
        $batch=modernUiSearchLogs($main,$batchQuery,$cursor,2000);$stats=modernUiLogAnalytics($batch['items'],'UTC');
        $total+=$stats['total'];$alertTotal+=$stats['alerts'];$batches++;$cursor=$batch['cursor'];
        checkLog($batches<5,'analytics cursor terminates');
    } while (!$batch['complete']);
    checkLog($batches===3 && $total===5001 && $alertTotal===5001,'analytics aggregates every batch without overlap or displayed-page limits');
    $restricted=$batchQuery;$restricted['_access']=$access;
    $batch=modernUiSearchLogs($main,$restricted,'',1);$changed=$restricted;$changed['_access']=['system'=>false,'hosts'=>[],'services'=>[]];
    try {modernUiSearchLogs($main,$changed,$batch['cursor']);checkLog(false,'permission-bound cursor');} catch(InvalidArgumentException $expected){checkLog(true,'cursors cannot resume under changed permissions');}
    unlink($cache);
    try {modernUiLogAccess([], $main, ['REMOTE_USER'=>'alice']);checkLog(false,'missing permission cache');} catch(RuntimeException $expected){checkLog(true,'missing object permissions fail closed');}
    checkLog(modernUiLogAccess(['authorized_for_system_information'=>'alice'],$main,['REMOTE_USER'=>'alice'])['system'],'system-log entitlement retained when object cache unavailable');
    checkLog(modernUiLogStates('WARNING,CRITICAL,WARNING')===['CRITICAL','WARNING'],'multi-state filter canonicalizes order and duplicates');
    checkLog(modernUiLogStates('problems')===['CRITICAL','DOWN','UNKNOWN','UNREACHABLE','WARNING'],'legacy problems preset retained');
    checkLog(modernUiLogStates('recovery')===['OK','RECOVERY','UP'],'legacy recovery preset retained');
    $mixed=$query;$mixed['state']='CRITICAL,WARNING';
    checkLog(modernUiLogMatches($alert,$mixed)&&!modernUiLogMatches($recovery,$mixed),'multi-state match uses OR semantics and excludes other states');
    $warning=modernUiParseLog("[$b] SERVICE ALERT: host-a;HTTP API;WARNING;HARD;1;warning");
    checkLog(modernUiLogMatches($warning,$mixed),'multi-state match includes second state');
    try {modernUiLogStates('CRITICAL,bogus');checkLog(false,'invalid state combination');} catch(InvalidArgumentException $expected){checkLog(true,'invalid member rejects whole state selection');}
    try {modernUiLogStates('CRITICAL,');checkLog(false,'empty state member');} catch(InvalidArgumentException $expected){checkLog(true,'empty state member rejected');}
    echo "Event log checks passed: $count\n";
} finally {
    foreach (glob($dir.'/archives/*') as $file) unlink($file);
    rmdir($dir.'/archives');foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);
}
