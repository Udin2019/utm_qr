<?php
declare(strict_types=1);

use CargoUTM\CatalogTransfer;
use CargoUTM\Config;
use CargoUTM\Store;

require __DIR__.'/wordpress_install.php';

const ARRAY_A='ARRAY_A';

final class CatalogDatabase {
    public string $prefix='wp_';
    public string $last_error='';
    public int $insert_id=0;
    public array $tables=[];
    private array $snapshot=[];

    public function prepare(string $sql,mixed ...$args): string { return $sql; }
    public function get_var(string $sql): int { return 1; }
    public function get_results(string $sql,string $format): array {
        preg_match('/FROM (\w+)/',$sql,$parts);
        return $this->tables[$parts[1]]??[];
    }
    public function insert(string $table,array $row): int {
        $this->insert_id++;
        if ($table==='wp_cargo_utm_units') $row['id']=$this->insert_id;
        $this->tables[$table][]=$row;
        return 1;
    }
    public function query(string $sql): int {
        if ($sql==='START TRANSACTION') $this->snapshot=$this->tables;
        if ($sql==='ROLLBACK') $this->tables=$this->snapshot;
        return 0;
    }
}
function update_option(string $key,mixed $value,bool $autoload): void { global $options; $options[$key]=$value; }

$wpdb=new CatalogDatabase();
$options=[];
putenv("CARGO_PUBLIC_UTM_URL");
putenv("CARGO_ALLOWED_HOSTS");
$site='https://utm.cargonomica.com/';
same(Config::localShortLinks(),true);
same(Config::short('0123456789ab'),'https://utm.cargonomica.com/r/0123456789ab');
$options[Config::SHORT_LINKS_OPTION]=false;
same(Config::localShortLinks(),false);

$wpdb->insert_id=40;
$transfer=new CatalogTransfer(new Store());
$asset='{"viewBox":[0,0,100,100],"paths":["M10 10H90V90H10Z"]}';
$data=[
    'format'=>1,'allowed_hosts'=>['example.com'],
    'units'=>[['id'=>7,'name'=>'Основной','unit_slug'=>'main','active'=>1]],
    'brand_versions'=>[['unit_id'=>7,'version'=>1,'name'=>'Логотип','color'=>'#1265a8','asset_json'=>$asset,'asset_hash'=>hash('sha256',$asset),'approved'=>0,'active'=>1,'created_at'=>'2026-12-07 00:00:00']],
    'template_versions'=>[['template_code'=>'yandex','version'=>1,'settings_json'=>'{"source":"yandex","medium":"cpc"}','active'=>1,'created_at'=>'2026-12-07 00:00:00']],
];
$transfer->import(json_encode($data,JSON_THROW_ON_ERROR));
same($wpdb->tables['wp_cargo_utm_brand_versions'][0]['unit_id'],41);
same(Config::allowedHosts(),['example.com']);
$before=$wpdb->tables;
$transfer->import($transfer->export());
same($wpdb->tables,$before);
$data['units'][]=['id'=>8,'unit_slug'=>'other','name'=>'Дополнительный','active'=>1];
$data['template_versions'][0]['settings_json']='{"source":"other","medium":"cpc"}';
try {
    $transfer->import(json_encode($data,JSON_THROW_ON_ERROR));
    throw new RuntimeException('Конфликт не был отклонён.');
} catch (DomainException) {
    same($wpdb->tables,$before);
}
echo "PASS: catalog round trip, unit remap, repeated import, conflict rollback and native short links\n";
