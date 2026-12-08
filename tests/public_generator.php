<?php
declare(strict_types=1);
// Execute the real public dispatcher. Only explicit catalog and logo reads are allowed.
$logoAsset='{"viewBox":[0,0,100,100],"paths":["M10 10H90V90H10Z"]}';
$logoProfile=['color'=>'#1265a8','asset_json'=>$logoAsset,'asset_hash'=>hash('sha256',$logoAsset),'approved'=>1];
if (isset($argv[1])) {
    require __DIR__.'/../plugin/cargo-utm/vendor/autoload.php';
    $case=json_decode($argv[1],true,32,JSON_THROW_ON_ERROR);
    function wp_send_json_error(mixed $data,int $status=200): never { echo json_encode(['success'=>false,'status'=>$status,'data'=>$data]); exit; }
    function wp_send_json_success(mixed $data,int $status=200): never { echo json_encode(['success'=>true,'status'=>$status,'data'=>$data]); exit; }
    function check_ajax_referer(string $action,string $key): void { if ($action!=='cargo_public_generator' || ($_POST[$key]??'')!=='valid') wp_send_json_error(['message'=>'nonce'],403); }
    function nocache_headers(): void {}
    function wp_unslash(string $value): string { return $value; }
    function sanitize_key(string $value): string { return preg_replace('/[^a-z0-9_-]/','',strtolower($value)); }
    spl_autoload_register(static function(string $class): void { if (str_starts_with($class,'CargoUTM\\')) require __DIR__.'/../plugin/cargo-utm/src/'.substr($class,9).'.php'; });
    define('ARRAY_A','ARRAY_A');
    $wpdb=new class {
        public string $prefix='wp_';
        public function prepare(string $sql,int $unit): string {
            if ($unit!==7) throw new RuntimeException('Unexpected logo unit');
            return str_replace('%d','7',$sql);
        }
        public function get_row(string $sql,mixed $mode): ?array {
            global $case, $logoProfile;
            $approval=empty($case['production'])?'':' AND approved=1';
            $expected="SELECT color,asset_json,asset_hash,approved FROM wp_cargo_utm_brand_versions WHERE active=1 AND (unit_id=7 OR unit_id IS NULL)$approval ORDER BY unit_id DESC,id DESC LIMIT 1";
            if ($sql!==$expected) throw new RuntimeException('Unexpected logo read');
            return empty($case['missingLogo'])?$logoProfile:null;
        }
        public function get_results(string $sql,mixed $mode): array {
            if ($sql==='SELECT id,unit_slug,name FROM wp_cargo_utm_units WHERE active=1 ORDER BY id') return [['id'=>'7','unit_slug'=>'cargo-fuel','name'=>'Топливо']];
            if ($sql==='SELECT template_code,version,settings_json FROM wp_cargo_utm_template_versions WHERE active=1 ORDER BY version DESC') return [
                ['template_code'=>'yandex','version'=>2,'settings_json'=>json_encode(CargoUTM\Tracking::PRESETS['yandex']+['internal'=>'hidden'])],
                ['template_code'=>'yandex','version'=>1,'settings_json'=>'{}'],
                ['template_code'=>'exhibition','version'=>1,'settings_json'=>'{}'],
                ['template_code'=>'partner_site','version'=>1,'settings_json'=>json_encode(CargoUTM\Tracking::PRESETS['partner_site'])],
                ['template_code'=>'vk','version'=>1,'settings_json'=>json_encode(CargoUTM\Tracking::PRESETS['vk'])],
                ['template_code'=>'avito','version'=>1,'settings_json'=>json_encode(CargoUTM\Tracking::PRESETS['avito'])],
            ];
            throw new RuntimeException('Unexpected database read');
        }
        public function __call(string $name,array $args): never { throw new RuntimeException('Forbidden database operation '.$name); }
    };
    putenv('CARGO_ALLOWED_HOSTS=fuel.cargo.example,fuel.cargonomica.com');
    putenv('CARGO_ENV='.(empty($case['production'])?'staging':'production'));
    putenv('CARGO_PUBLIC_UTM_URL=https://utmqr.kit-rb.com');
    foreach ($case['server']??[] as $key=>$value) $_SERVER[$key]=$value;
    $_SERVER['REQUEST_METHOD']=$case['method']??'POST';
    $_SERVER['QUERY_STRING']=$case['query']??'action=cargo_public_generator';
    $_GET=['action'=>$case['action']??'cargo_public_generator'];
    $_POST=['op'=>$case['op'],'nonce'=>$case['nonce']??'valid','payload'=>$case['payload']??'{}'];
    $_POST=array_replace($_POST,$case['post']??[]);
    (new CargoUTM\PublicGenerator())->api(); exit(2);
}
require __DIR__.'/../plugin/cargo-utm/vendor/autoload.php';
require __DIR__.'/../plugin/cargo-utm/src/Qr.php';
$input=['unit_id'=>7,'campaign_name'=>'Выставка','campaign_year'=>2026,'type'=>'online','url'=>'https://fuel.cargo.example/cards?utm_source=old#form','utm_source'=>'yandex','utm_medium'=>'cpc'];
$cases=[['label'=>'catalog','op'=>'bootstrap','status'=>200],['label'=>'preview','op'=>'preview','status'=>200,'input'=>$input],['label'=>'custom code and macros','op'=>'preview','status'=>200,'input'=>$input+['campaign_code'=>'banner_25','preset'=>'yandex','use_roistat'=>true,'roistat_value'=>'123']]];
$conference=array_replace($input,['type'=>'conference','details'=>['event'=>'Конференция','event_date'=>'2027-05-10','city'=>'Москва','object_code'=>'hall-a']]);
$cases[]=['label'=>'conference without speaker','op'=>'preview','status'=>200,'input'=>$conference];
$cases[]=['label'=>'conference speaker','op'=>'preview','status'=>200,'input'=>array_replace($conference,['details'=>$conference['details']+['speaker'=>'Иван Петров']])];
$cases[]=['label'=>'conference speaker too long','op'=>'preview','status'=>400,'input'=>array_replace($conference,['details'=>$conference['details']+['speaker'=>str_repeat('Я',251)]])];
$cases[]=['label'=>'conference speaker wrong type','op'=>'preview','status'=>400,'input'=>array_replace($conference,['details'=>$conference['details']+['speaker'=>new stdClass()]])];
$cases[]=['label'=>'partner referral','op'=>'preview','status'=>200,'input'=>array_replace($input,['preset'=>'partner_site','utm_source'=>'partner.ru','utm_medium'=>'referral'])];
foreach ([
    'yandex'=>['utm_campaign'=>'{campaign_id}','utm_content'=>'{ad_id}','utm_term'=>'{keyword}'],
    'vk'=>['utm_campaign'=>'{{campaign_id}}','utm_content'=>'{{banner_id}}','utm_term'=>'{{search_phrase}}'],
    'avito'=>['utm_medium'=>'{price_model}','utm_campaign'=>'{campaign_id}','utm_content'=>'{ad_id}','utm_term'=>'{adgroup_id}'],
] as $preset=>$dynamic) {
    $cases[]=['label'=>'dynamic '.$preset,'op'=>'preview','status'=>200,'input'=>$input+['preset'=>$preset,'use_dynamic_utm'=>true],'dynamic'=>$dynamic];
}
$cases[]=['label'=>'dynamic disabled','op'=>'preview','status'=>200,'input'=>$input+['preset'=>'yandex','use_dynamic_utm'=>false,'utm_content'=>'{ad_id}']];
$cases[]=['label'=>'dynamic offline','op'=>'preview','status'=>200,'input'=>$conference+['preset'=>'yandex','use_dynamic_utm'=>true]];
$cases[]=['label'=>'dynamic unsupported','op'=>'preview','status'=>400,'input'=>$input+['preset'=>'partner_site','use_dynamic_utm'=>true]];
$cases[]=['label'=>'dynamic invalid flag','op'=>'preview','status'=>400,'input'=>$input+['preset'=>'yandex','use_dynamic_utm'=>[]]];
foreach (['registry','record','decode','issue','campaign','change','slug','unknown'] as $op) $cases[]=['label'=>'private '.$op,'op'=>$op,'status'=>403];
$cases[]=['label'=>'GET','op'=>'bootstrap','method'=>'GET','status'=>405];
$cases[]=['label'=>'nonce','op'=>'bootstrap','nonce'=>'bad','status'=>403];
foreach (['','action=cargo_public_generator&action=other','x=1&action=cargo_public_generator','action=cargo_public_generator&extra=1'] as $query) $cases[]=['label'=>'route '.$query,'op'=>'bootstrap','query'=>$query,'status'=>400];
$cases[]=['label'=>'wrong action','op'=>'bootstrap','action'=>'cargo_workspace','status'=>400];
foreach (['{','1','null'] as $payload) $cases[]=['label'=>'bad JSON '.$payload,'op'=>'preview','payload'=>$payload,'status'=>400];
foreach (['unit_id'=>99,'campaign_name'=>'','campaign_year'=>1999,'campaign_code'=>'Кириллица','url'=>'https://evil.example','preset'=>'unknown','type'=>'unknown'] as $field=>$value) $cases[]=['label'=>'invalid '.$field,'op'=>'preview','input'=>array_replace($input,[$field=>$value]),'status'=>400];
// Security regression vectors: rejection at the anonymous boundary.
foreach (['campaign_name','campaign_code','url','brand_id','type','preset','place_slug','utm_source','utm_medium','utm_content','utm_term','roistat_value','idempotency_key'] as $field) {
    foreach ([['nested'=>'x'],null,true,12] as $value) $cases[]=['label'=>'invalid scalar '.$field.' '.get_debug_type($value),'op'=>'preview','input'=>array_replace($input,[$field=>$value]),'status'=>400];
}
foreach ([['unit_id','7 OR 1=1'],['unit_id',7.5],['unit_id',true],['unit_id',str_repeat('9',30)],['campaign_year','2026evil'],['campaign_year',2026.1],['campaign_id',[]],['details',[]],['details',null],['details',['__proto__'=>'x']],['use_roistat','false'],['unexpected','x'],['campaign_name',"bad\nname"],['campaign_name',str_repeat('я',201)],['utm_content',str_repeat('a',161)]] as [$field,$value]) {
    $cases[]=['label'=>'schema '.$field.' '.get_debug_type($value),'op'=>'preview','input'=>array_replace($input,[$field=>$value]),'status'=>400];
}
foreach (['https://evil.example/','https://fuel.cargo.example.evil.example/','javascript:alert(1)','https://evil.example@fuel.cargo.example/','https://fuel.cargo.example/%0d%0aX-Test:bad','https://fuel.cargo.example/%5c','https://127.0.0.1/'] as $url) $cases[]=['label'=>'unsafe URL '.$url,'op'=>'preview','input'=>array_replace($input,['url'=>$url]),'status'=>400];
foreach ([['CONTENT_LENGTH'=>'65537'],['CONTENT_LENGTH'=>str_repeat('9',20)],['CONTENT_LENGTH'=>'-1'],['CONTENT_TYPE'=>'application/json'],['HTTP_SEC_FETCH_SITE'=>'cross-site'],['HTTP_ORIGIN'=>'https://evil.example'],['HTTP_ORIGIN'=>'null']] as $server) {
    $status=isset($server['CONTENT_LENGTH'])?($server['CONTENT_LENGTH']==='-1'?400:413):(isset($server['CONTENT_TYPE'])?415:403);
    $cases[]=['label'=>'request guard '.json_encode($server),'op'=>'bootstrap','server'=>$server,'status'=>$status];
}
$cases[]=['label'=>'same-origin request','op'=>'preview','input'=>$input,'server'=>['HTTP_ORIGIN'=>'https://utmqr.kit-rb.com','HTTP_SEC_FETCH_SITE'=>'same-origin'],'status'=>200];
$cases[]=['label'=>'large JSON','op'=>'preview','payload'=>str_repeat(' ',16385),'status'=>413];
$cases[]=['label'=>'JSON list','op'=>'preview','payload'=>'[]','status'=>400];
$cases[]=['label'=>'deep JSON','op'=>'preview','payload'=>str_repeat('{"x":',20).'0'.str_repeat('}',20),'status'=>400];
$cases[]=['label'=>'invalid UTF8 surrogate','op'=>'preview','payload'=>'{"x":"\\ud800"}','status'=>400];
$cases[]=['label'=>'op array','op'=>'bootstrap','post'=>['op'=>['preview']],'status'=>403];
$cases[]=['label'=>'nonce array','op'=>'bootstrap','post'=>['nonce'=>['valid']],'status'=>403];
$cases[]=['label'=>'payload array','op'=>'preview','post'=>['payload'=>[]],'status'=>400];
$cases[]=['label'=>'bootstrap has fields','op'=>'bootstrap','input'=>['url'=>'https://evil.example/'],'status'=>400];
$attackText='<img src=x onerror=alert(1)> " & O\'Reilly';
$cases[]=['label'=>'special characters encoded','op'=>'preview','input'=>array_replace($input,['campaign_name'=>"O'Reilly & Партнёры",'utm_content'=>$attackText,'utm_term'=>"' OR 1=1 --"]),'status'=>200];
$cases[]=['label'=>'offline details object','op'=>'preview','input'=>array_replace($input,['type'=>'outdoor','details'=>(object)['city'=>'Москва','object_code'=>'A12'],'place_slug'=>'street-banner']),'status'=>200];
$cases[]=['label'=>'offline nested input','op'=>'preview','input'=>array_replace($input,['type'=>'outdoor','details'=>(object)['city'=>['x'],'object_code'=>'A12']]),'status'=>400];
$cases[]=['label'=>'guest online QR','op'=>'qr','input'=>$input,'status'=>200];
$cases[]=['label'=>'guest offline QR','op'=>'qr','input'=>$conference,'status'=>200];
$cases[]=['label'=>'guest production fuel QR','op'=>'qr','input'=>array_replace($input,['url'=>'https://fuel.cargonomica.com/?utm_source=old']),'production'=>true,'status'=>200];
$cases[]=['label'=>'guest QR requires a logo','op'=>'qr','input'=>$input,'production'=>true,'missingLogo'=>true,'status'=>400];
$cases[]=['label'=>'guest QR rejects foreign URL','op'=>'qr','input'=>array_replace($input,['url'=>'https://evil.example/']),'status'=>400];
$cases[]=['label'=>'guest QR requires nonce','op'=>'qr','input'=>$input,'nonce'=>'bad','status'=>403];
foreach ($cases as $case) {
    if (isset($case['input'])) $case['payload']=json_encode($case['input']);
    $p=proc_open([PHP_BINARY,__FILE__,json_encode($case,JSON_THROW_ON_ERROR)],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    $out=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($p);
    $result=json_decode($out,true);
    if ($code!==0 || !$result || $result['status']!==$case['status'] || $result['success']!==($case['status']===200)) throw new RuntimeException('FAIL '.$case['label'].' '.$out.' '.$error);
    if ($case['status']!==200) continue;
    $data=$result['data'];
    if ($case['op']==='bootstrap') {
        if ($data['campaigns']!==[] || count($data['brands'])!==2 || $data['presets']['yandex']['version']!==2 || isset($data['presets']['yandex']['internal']) || isset($data['presets']['exhibition'])) throw new RuntimeException('Catalog filtering');
        foreach (['placements','audit','authors','downloads','hits'] as $key) if (isset($data[$key])) throw new RuntimeException('Private data exposed');
    } else {
        if ($data['provisional']!==($case['op']==='preview') || !$data['campaignIdPending'] || $data['tags']['utm_id']!=='' || str_contains($data['url'],'utm_id=')) throw new RuntimeException('Permanent campaign ID exposed');
        if ($case['op']==='qr') {
            if ($data['qrSvg']!==CargoUTM\Qr::svg($data['url'],$logoProfile) || !str_contains($data['qrSvg'],'data-role="logo-plate"') || isset($data['short_url']) || isset($data['downloads'])) throw new RuntimeException('Guest QR must brand the direct URL');
            if ($case['label']==='guest offline QR' && (!preg_match('/-p-[0-9a-f]{12}$/D',$data['tags']['utm_content']) || str_ends_with($data['tags']['utm_content'],'-000000000000'))) throw new RuntimeException('Guest QR used a placeholder');
        } elseif (isset($data['qrSvg'])) throw new RuntimeException('Preview unexpectedly generated a QR');
        if ($case['label']==='partner referral' && ($data['tags']['utm_source']!=='partner.ru' || $data['tags']['utm_medium']!=='referral')) throw new RuntimeException('Partner referral tags');
        if ($case['label']==='special characters encoded' && ($data['tags']['utm_content']!==$attackText || !str_contains($data['url'],'utm_content='.rawurlencode($attackText)) || str_contains($data['url'],'<img'))) throw new RuntimeException('Context encoding changed or unsafe');
        foreach ($case['dynamic']??[] as $name=>$macro) {
            if ($data['tags'][$name]!==$macro || !str_contains($data['url'],$name.'='.$macro)) throw new RuntimeException('Macro lost or encoded: '.$case['label']);
        }
        if ($case['label']==='dynamic disabled' && !str_contains($data['url'],'utm_content=%7Bad_id%7D')) throw new RuntimeException('Manual value was interpreted as a macro');
        if ($case['label']==='dynamic offline' && (str_contains($data['url'],'{') || $data['tags']['utm_medium']!=='qr')) throw new RuntimeException('Offline UTM was replaced');
        if ($data['removed']!==['utm_source']) throw new RuntimeException('Tracking replacement');
        if ($case['label']==='custom code and macros' && ($data['tags']['utm_campaign']!=='banner_25' || !str_contains($data['url'],'roistat=direct123_{source_type}_{banner_id}_{keyword}'))) throw new RuntimeException('Custom code/macros');
    }
}
echo 'PASS: '.count($cases)." public API read-only/catalog/preview/access checks\n";
