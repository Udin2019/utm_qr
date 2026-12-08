<?php
declare(strict_types=1);

use CargoUTM\Config;
use CargoUTM\ShortLinks;

require __DIR__.'/wordpress_install.php';

define('ARRAY_A','ARRAY_A');
putenv('CARGO_GO_HOST');
putenv('CARGO_ALLOWED_HOSTS');
putenv('CARGO_PUBLIC_UTM_URL');

$code='123456789abc';
$target='https://example.com/?utm_source=qr';
same(Config::placementQrUrl($code,$target),$target);
$options[Config::SHORT_LINKS_OPTION]=true;
same(Config::shortLinksEnabled(),true);
function localLink(string $code): string { global $site; return $site.'r/'.$code; }
same(Config::placementQrUrl($code,$target),localLink($code));

$wpdb=new class {
    public string $prefix='test_';
    public string $last_error='';
    public bool $suppressed=false;
    public mixed $row=null;
    public int $writes=0;
    public bool $failWrite=false;

    public function suppress_errors(bool $value): bool {
        $old=$this->suppressed;
        $this->suppressed=$value;
        return $old;
    }
    public function prepare(string $sql,mixed $value): string {
        if (str_contains($sql,'SELECT')) same($value,'123456789abc');
        else same($value,7);
        return $sql;
    }
    public function get_row(string $sql,string $format): mixed {
        same(str_contains($sql,'test_cargo_utm_placements'),true);
        return $this->row;
    }
    public function query(string $sql): int|false {
        same(str_contains($sql,'test_cargo_utm_daily_hits'),true);
        same(str_contains($sql,'UTC_DATE()'),true);
        same(str_contains($sql,'get_count=get_count+1'),true);
        $this->writes++;
        return $this->failWrite?false:1;
    }
};
$links=new ShortLinks();
same($links->resolve($code,true),[404,null]);
$wpdb->row=['id'=>7,'target_url'=>$target,'status'=>'revoked'];
same($links->resolve($code,true),[410,null]);
same($wpdb->writes,0);
$wpdb->row['status']='active';
same($links->resolve($code,false),[302,$target]);
same($wpdb->writes,0);
same($links->resolve($code,true),[302,$target]);
same($wpdb->writes,1);
$wpdb->row['status']='archived';
$wpdb->failWrite=true;
same($links->resolve($code,true),[302,$target]);
same($wpdb->writes,2);
$wpdb->row['target_url']='https://evil.example/';
same($links->resolve($code,true),[503,null]);
same($wpdb->writes,2);
$wpdb->last_error='DB unavailable';
same($links->resolve($code,true),[503,null]);
same($wpdb->suppressed,false);

putenv('CARGO_GO_HOST=old.example');
putenv('CARGO_SHORT_LINKS_ENABLED=1');
same(Config::localShortLinks(),false);
same(Config::shortLinksEnabled(),true);
same(Config::placementQrUrl($code,$target),'https://old.example/r/'.$code);
putenv('CARGO_SHORT_LINKS_ENABLED=0');
same(Config::shortLinksEnabled(),false);
same(Config::placementQrUrl($code,$target),'https://old.example/r/'.$code);

echo "PASS: local and external link modes, statuses, destination validation and resilient counters\n";
