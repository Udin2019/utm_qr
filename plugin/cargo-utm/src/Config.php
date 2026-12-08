<?php
declare(strict_types=1);
namespace CargoUTM;
final class Config {
    public static function env(string $key, string $default=''): string { return getenv($key) ?: $default; }
    public static function production(): bool { return self::env('CARGO_ENV','staging') === 'production'; }
    public static function hosts(): array { return [self::env('CARGO_UTM_HOST','utm.cargo.test'), self::env('CARGO_GO_HOST','go.cargo.test')]; }
    public const ALLOWED_HOSTS_OPTION='cargo_utm_allowed_hosts';
    public const WORDPRESS_MAIL_OPTION='cargo_utm_wordpress_login_mail';

    public static function publicOrigin(): string {
        $fallback=function_exists('home_url')?home_url('/'):'https://'.self::hosts()[0];
        $url=parse_url(self::env('CARGO_PUBLIC_UTM_URL',$fallback));
        if (!$url || !isset($url['host'],$url['scheme'])) return '';
        $scheme=strtolower($url['scheme']);
        $port=$url['port']??null;
        $defaultPort=$scheme==='https'?443:80;
        return $scheme.'://'.strtolower($url['host']).($port!==null && $port!==$defaultPort?':'.$port:'');
    }

    public static function allowedHosts(): array {
        $env=self::env('CARGO_ALLOWED_HOSTS');
        if ($env!=='') return explode(',',$env);
        return function_exists('get_option')?(array)get_option(self::ALLOWED_HOSTS_OPTION,[]):[];
    }

    public static function parseAllowedHosts(string $input): array {
        if (strlen($input)>8192) throw new \InvalidArgumentException('Список доменов слишком длинный.');
        $hosts=preg_split('/[\s,]+/u',trim($input),-1,PREG_SPLIT_NO_EMPTY);
        if ($hosts===false) throw new \InvalidArgumentException('Некорректный список доменов.');
        return array_values(array_unique(array_map(UrlBuilder::host(...),$hosts)));
    }

    public static function builder(): UrlBuilder {
        $blocked=self::hosts();
        foreach ([self::publicOrigin(),function_exists('home_url')?home_url('/'):''] as $url) {
            $host=parse_url($url,PHP_URL_HOST);
            if ($host) $blocked[]=$host;
        }
        return new UrlBuilder(self::allowedHosts(),$blocked);
    }
    public const SHORT_LINKS_OPTION='cargo_utm_local_short_links';
    public const LINK_ANALYTICS_OPTION='cargo_utm_local_link_analytics';

    public static function standaloneShortLinks(): bool {
        return getenv('CARGO_SHORT_LINKS_ENABLED')===false && self::env('CARGO_GO_HOST')==='';
    }

    public static function localShortLinks(): bool {
        return self::standaloneShortLinks() && function_exists('get_option')
            && (bool)get_option(self::SHORT_LINKS_OPTION,self::publicOrigin()==='https://utm.cargonomica.com');
    }

    public static function shortLinksEnabled(): bool {
        return self::localShortLinks() || self::env('CARGO_SHORT_LINKS_ENABLED','0')==='1';
    }

    public static function short(string $code): string {
        if (self::localShortLinks()) return home_url('/r/'.$code,'https');
        return 'https://'.self::hosts()[1].'/r/'.$code;
    }

    public static function placementQrUrl(string $code,string $destination): string {
        return self::standaloneShortLinks() && !self::localShortLinks()?$destination:self::short($code);
    }
}
