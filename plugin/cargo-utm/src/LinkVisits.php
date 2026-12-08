<?php
declare(strict_types=1);
namespace CargoUTM;

final class LinkVisits {
    private const COOKIE='__Host-cargo_utm_visitor';
    private const RETENTION=15552000;
    private const SESSION_GAP=1800;

    public function record(int $placement): void {
        $agent=(string)($_SERVER['HTTP_USER_AGENT']??'');
        if (preg_match('/bot\b|crawler|spider|preview|facebookexternalhit|headless|curl\//i',$agent)) return;
        $token=$_COOKIE[self::COOKIE]??null;
        $now=time();
        if (!is_string($token) || !preg_match('/\A[a-f0-9]{32}\z/D',$token)) {
            $token=bin2hex(random_bytes(16));
            if (!setcookie(self::COOKIE,$token,[
                'expires'=>$now+self::RETENTION,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax',
            ])) return;
        }
        $this->save($placement,hash_hmac('sha256','cargo_utm_visit|'.$token,wp_salt('auth')),$now);
    }

    public function save(int $placement,string $visitor,int $now): void {
        global $wpdb;
        $store=new Store();
        $date=gmdate('Y-m-d H:i:s',$now);
        $newSession=bin2hex(random_bytes(16));
        $state=$store->table('visitor_state');
        $store->transaction(static function() use ($wpdb,$store,$state,$placement,$visitor,$now,$date,$newSession): void {
            $insert=$wpdb->query($wpdb->prepare(
                "INSERT INTO $state (visitor_hash,identity_kind,session_id,last_seen) VALUES (%s,'cookie',%s,%s) "
                .'ON DUPLICATE KEY UPDATE visitor_hash=visitor_hash',$visitor,$newSession,$date
            ));
            if ($insert===false) throw new \RuntimeException('Visit state unavailable');
            $row=$wpdb->get_row($wpdb->prepare(
                "SELECT session_id,last_seen FROM $state WHERE visitor_hash=%s FOR UPDATE",$visitor
            ),ARRAY_A);
            if (!$row) throw new \RuntimeException('Visit state missing');
            $lastSeen=(new \DateTimeImmutable($row['last_seen'],new \DateTimeZone('UTC')))->getTimestamp();
            $session=$now-$lastSeen>=self::SESSION_GAP?$newSession:$row['session_id'];
            $store->insert('visit_events',[
                'event_id'=>bin2hex(random_bytes(16)), 'placement_id'=>$placement, 'occurred_at'=>$date,
                'visitor_hash'=>$visitor, 'identity_kind'=>'cookie', 'session_id'=>$session,
                'fingerprint_hash'=>str_repeat('0',64), 'device'=>'Other', 'os'=>'Other', 'browser'=>'Other',
            ]);
            $updated=$wpdb->query($wpdb->prepare(
                "UPDATE $state SET session_id=%s,last_seen=GREATEST(last_seen,%s) WHERE visitor_hash=%s",
                $session,$date,$visitor
            ));
            if ($updated===false) throw new \RuntimeException('Visit state update failed');
        });
    }
}
