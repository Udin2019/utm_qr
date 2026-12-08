<?php
declare(strict_types=1);
namespace CargoUTM;

final class CatalogTransfer {
    private const FIELDS=[
        'units'=>['id','unit_slug','name','active'],
        'brand_versions'=>['unit_id','version','name','color','asset_json','asset_hash','approved','active','created_at'],
        'template_versions'=>['template_code','version','settings_json','active','created_at'],
    ];

    public function __construct(private Store $store) {}

    private function rows(string $table): array {
        global $wpdb;
        $rows=$wpdb->get_results('SELECT '.implode(',',self::FIELDS[$table]).' FROM '.$this->store->table($table).' ORDER BY id',ARRAY_A);
        if (!is_array($rows) || $wpdb->last_error!=='') throw new \RuntimeException('Не удалось прочитать справочники.');
        return $rows;
    }

    public function export(): string {
        $data=['format'=>1,'allowed_hosts'=>Config::allowedHosts()];
        foreach (self::FIELDS as $table=>$fields) $data[$table]=$this->rows($table);
        return json_encode($data,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }

    public function import(string $json): void {
        if (strlen($json)>1_000_000) throw new \InvalidArgumentException('Файл справочников слишком большой.');
        $data=json_decode($json,true,32,JSON_THROW_ON_ERROR);
        if (($data['format']??null)!==1 || !is_array($data['allowed_hosts']??null)) throw new \InvalidArgumentException('Неизвестный формат справочников.');
        foreach ($data['allowed_hosts'] as $host) {
            if (!is_string($host)) throw new \InvalidArgumentException('Некорректный домен назначения.');
        }
        $hosts=Config::parseAllowedHosts(implode("\n",$data['allowed_hosts']));
        foreach (self::FIELDS as $table=>$fields) {
            if (!is_array($data[$table]??null) || !array_is_list($data[$table])) throw new \InvalidArgumentException('В файле отсутствует справочник '.$table.'.');
            foreach ($data[$table] as $row) {
                if (!is_array($row) || count($row)!==count($fields)) throw new \InvalidArgumentException('Некорректная запись справочника.');
                foreach ($fields as $field) {
                    if (!array_key_exists($field,$row) || !(is_string($row[$field]) || is_int($row[$field]) || ($field==='unit_id' && $row[$field]===null))) {
                        throw new \InvalidArgumentException('Некорректное поле справочника: '.$field.'.');
                    }
                }
            }
        }

        global $wpdb;
        $lock='cargo_catalog_'.substr(hash('sha256',$wpdb->prefix),0,32);
        if ((int)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)',$lock))!==1) throw new \RuntimeException('Другой импорт уже выполняется.');
        try {
            $this->store->transaction(function() use ($data) {
                $units=array_column($this->rows('units'),null,'unit_slug');
                $ids=[];
                foreach ($data['units'] as $row) {
                    $sourceId=$row['id'];
                    unset($row['id']);
                    $slug=Rules::identifier((string)$row['unit_slug'],80);
                    $existing=$units[$slug]??null;
                    if ((int)$sourceId<1 || isset($ids[$sourceId])) throw new \InvalidArgumentException('Некорректный идентификатор бизнес-юнита.');
                    if ($existing) {
                        unset($existing['id']);
                        $this->assertSame($existing,$row,$slug);
                    } else {
                        $units[$slug]=$row+['id'=>$this->store->insert('units',$row)];
                    }
                    $ids[$sourceId]=$units[$slug]['id'];
                }
                $this->importVersions('brand_versions',$data['brand_versions'],$ids);
                $this->importVersions('template_versions',$data['template_versions'],$ids);
            });
            if (Config::env('CARGO_ALLOWED_HOSTS')==='' && $hosts) {
                $current=Config::allowedHosts();
                update_option(Config::ALLOWED_HOSTS_OPTION,array_values(array_unique(array_merge($current,$hosts))),false);
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
        }
    }

    private function importVersions(string $table,array $incoming,array $units): void {
        $isBrand=$table==='brand_versions';
        $groupField=$isBrand?'unit_id':'template_code';
        $versions=$active=[];
        foreach ($this->rows($table) as $row) {
            $group=(string)$row[$groupField];
            $versions[$group][(int)$row['version']]=$row;
            if ((int)$row['active']===1) $active[$group]=true;
        }
        foreach ($incoming as $row) {
            if ($isBrand) {
                if ($row['unit_id']!==null) {
                    $row['unit_id']=$units[$row['unit_id']]??throw new \InvalidArgumentException('Для профиля отсутствует бизнес-юнит.');
                }
                $row['asset_hash']=hash('sha256',(string)$row['asset_json']);
                Qr::svg('https://example.com/',['approved'=>1]+$row);
            } else {
                Rules::identifier((string)$row['template_code'],40);
                $settings=json_decode((string)$row['settings_json'],true,32,JSON_THROW_ON_ERROR);
                if (!is_array($settings)) throw new \InvalidArgumentException('Некорректный JSON шаблона.');
            }
            $group=(string)$row[$groupField];
            $version=(int)$row['version'];
            $label=($group===''?'общий профиль':$group).' v'.$version;
            if ($version<1) throw new \InvalidArgumentException('Некорректная версия справочника.');
            if (isset($versions[$group][$version])) {
                $existing=$versions[$group][$version];
                // The same version may have been published independently at a different time.
                $existing['created_at']=$row['created_at'];
                $this->assertSame($existing,$row,$label);
                continue;
            }
            if ((int)$row['active']===1 && isset($active[$group])) {
                throw new \DomainException('Уже есть действующая версия: '.$label.'. Импорт отменён.');
            }
            $this->store->insert($table,$row);
            $versions[$group][$version]=$row;
            if ((int)$row['active']===1) $active[$group]=true;
        }
    }

    private function assertSame(array $existing,array $incoming,string $label): void {
        foreach ($incoming as $field=>$value) {
            if (($existing[$field]===null)!==($value===null) || (string)$existing[$field] !== (string)$value) {
                throw new \DomainException('Справочники расходятся: '.$label.'. Импорт отменён.');
            }
        }
    }
}
