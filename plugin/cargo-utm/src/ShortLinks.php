<?php
declare(strict_types=1);
namespace CargoUTM;

final class ShortLinks {
    public function boot(): void {
        add_action('template_redirect',[$this,'route'],-20);
    }

    public function route(): void {
        $path=wp_parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
        $base=rtrim((string)wp_parse_url(home_url('/'),PHP_URL_PATH),'/').'/r/';
        if (!is_string($path) || !str_starts_with($path,$base)) return;

        nocache_headers();
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header('Content-Type: text/plain; charset=UTF-8');

        $code=substr($path,strlen($base));
        if (!preg_match('/\A[a-f0-9]{12}\z/D',$code)) {
            status_header(404);
            exit;
        }
        $method=$_SERVER['REQUEST_METHOD']??'';
        if (!in_array($method,['GET','HEAD'],true)) {
            header('Allow: GET, HEAD');
            status_header(405);
            exit;
        }

        [$status,$destination]=$this->resolve($code,$method==='GET',$method==='GET' && is_ssl() && (bool)get_option(Config::LINK_ANALYTICS_OPTION,false));
        if ($destination!==null && wp_redirect($destination,302,'UTMQR')) exit;
        status_header($destination===null?$status:503);
        exit;
    }

    public function resolve(string $code,bool $count,bool $analytics=false): array {
        global $wpdb;
        $store=new Store();
        $previous=$wpdb->suppress_errors(true);
        try {
            $row=$wpdb->get_row($wpdb->prepare(
                'SELECT id,target_url,status FROM '.$store->table('placements').' WHERE short_code=%s LIMIT 1',
                $code
            ),ARRAY_A);
            if ($wpdb->last_error!=='') {
                error_log('cargo_utm short_lookup_failed');
                return [503,null];
            }
            if (($row['status']??null)==='revoked') return [410,null];
            if (!in_array($row['status']??null,['active','archived'],true)) return [404,null];

            $url=(string)$row['target_url'];
            try {
                Config::builder()->validateDestination($url);
            } catch (\InvalidArgumentException) {
                error_log('cargo_utm short_destination_invalid');
                return [503,null];
            }

            if ($count) {
                try {
                    $result=$wpdb->query($wpdb->prepare(
                        'INSERT INTO '.$store->table('daily_hits').' (placement_id,day_utc,get_count) '
                        .'VALUES (%d,UTC_DATE(),1) ON DUPLICATE KEY UPDATE get_count=get_count+1',
                        (int)$row['id']
                    ));
                    if ($result===false) error_log('cargo_utm short_counter_failed');
                } catch (\Throwable) {
                    error_log('cargo_utm short_counter_failed');
                }
            }
            if ($analytics) {
                try {
                    (new LinkVisits())->record((int)$row['id']);
                } catch (\Throwable) {
                    error_log('cargo_utm short_visit_failed');
                }
            }
            return [302,$url];
        } catch (\Throwable) {
            error_log('cargo_utm short_lookup_failed');
            return [503,null];
        } finally {
            $wpdb->suppress_errors($previous);
        }
    }
}
