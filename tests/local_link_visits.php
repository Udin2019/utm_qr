<?php
declare(strict_types=1);

use CargoUTM\LinkVisits;

require __DIR__.'/wordpress_install.php';
define('ARRAY_A','ARRAY_A');

$wpdb=new class {
    public string $prefix='wp_';
    public int $insert_id=0;
    public array $state=[];
    public array $events=[];
    public array $prepared=[];
    public string $lastCommand='';
    public bool $failWrite=false;

    public function prepare(string $sql,mixed ...$args): string {
        $this->prepared=$args;
        return $sql;
    }
    public function query(string $sql): int {
        $this->lastCommand=$sql;
        if (str_starts_with($sql,'INSERT INTO')) {
            [$visitor,$session,$date]=$this->prepared;
            $this->state[$visitor]??=['session_id'=>$session,'last_seen'=>$date];
        } elseif (str_starts_with($sql,'UPDATE')) {
            [$session,$date,$visitor]=$this->prepared;
            $this->state[$visitor]=['session_id'=>$session,'last_seen'=>max($date,$this->state[$visitor]['last_seen'])];
        }
        return 1;
    }
    public function get_row(string $sql,string $format): array {
        same(str_contains($sql,'FOR UPDATE'),true);
        return $this->state[$this->prepared[0]];
    }
    public function insert(string $table,array $event): int|false {
        same($table,'wp_cargo_utm_visit_events');
        if ($this->failWrite) return false;
        $this->events[]=$event;
        return 1;
    }
};

$visits=new LinkVisits();
$visitor=str_repeat('a',64);
$time=1800000000;
$visits->save(7,$visitor,$time);
$visits->save(8,$visitor,$time+1799);
same($wpdb->events[0]['session_id'],$wpdb->events[1]['session_id']);
$visits->save(7,$visitor,$time+3599);
same($wpdb->events[1]['session_id']===$wpdb->events[2]['session_id'],false);
$visits->save(7,$visitor,$time+3500);
same($wpdb->state[$visitor]['last_seen'],gmdate('Y-m-d H:i:s',$time+3599));
same($wpdb->events[2]['session_id'],$wpdb->events[3]['session_id']);
same($wpdb->events[1]['placement_id'],8);
same($wpdb->events[1]['fingerprint_hash'],str_repeat('0',64));
same($wpdb->lastCommand,'COMMIT');

$wpdb->failWrite=true;
try {
    $visits->save(7,$visitor,$time+3600);
    throw new LogicException('Expected event insertion to fail');
} catch (RuntimeException) {}
same($wpdb->lastCommand,'ROLLBACK');
same(count($wpdb->events),4);
echo "PASS: local cookie visit persistence, 30-minute session gap and failure rollback\n";
