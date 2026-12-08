<?php
declare(strict_types=1);

use CargoUTM\Config;
use CargoUTM\LoginMail;

require __DIR__.'/../plugin/cargo-utm/vendor/autoload.php';

$options=[];
$site='https://utmqr.example:8443/wordpress/';
$deliveries=[];
function home_url(string $path): string { global $site; return rtrim($site,"/")."/".ltrim($path,"/"); }
function get_option(string $key,mixed $default=false): mixed { global $options; return $options[$key]??$default; }
function wp_mail(string $to,string $subject,string $body,array $headers): bool { global $deliveries; $deliveries[]=$to; return true; }
function same(mixed $actual,mixed $expected): void {
    if ($actual!==$expected) throw new RuntimeException(var_export([$actual,$expected],true));
}

foreach (['CARGO_PUBLIC_UTM_URL','CARGO_ALLOWED_HOSTS','CARGO_EMAIL_LOGIN_ENABLED','CARGO_SHORT_LINKS_ENABLED'] as $name) putenv($name);

same(Config::publicOrigin(),'https://utmqr.example:8443');
putenv('CARGO_PUBLIC_UTM_URL=https://legacy.example:443/tool/');
same(Config::publicOrigin(),'https://legacy.example');
same(Config::allowedHosts(),[]);
same(Config::shortLinksEnabled(),false);

$options[Config::ALLOWED_HOSTS_OPTION]=Config::parseAllowedHosts(" EXAMPLE.com, example.com\n utmqr.example legacy.example ");
same(Config::allowedHosts(),['example.com','utmqr.example','legacy.example']);
$utm=['utm_source'=>'web','utm_medium'=>'qr','utm_campaign'=>'test'];
Config::builder()->build('https://example.com/',$utm);
foreach (['https://utmqr.example/','https://legacy.example/','https://other.example/'] as $url) {
    try {
        Config::builder()->build($url,$utm);
        throw new RuntimeException('Unexpected destination: '.$url);
    } catch (InvalidArgumentException) {}
}
try {
    Config::parseAllowedHosts('https://example.com/path');
    throw new RuntimeException('Accepted a URL in the domain list');
} catch (InvalidArgumentException) {}
putenv('CARGO_ALLOWED_HOSTS=managed.example');
same(Config::allowedHosts(),['managed.example']);

same(LoginMail::ready(),false);
$options[Config::WORDPRESS_MAIL_OPTION]=true;
same(LoginMail::ready(),true);
same(LoginMail::send('admin@example.com','123456'),true);
same($deliveries,['admin@example.com']);
putenv('CARGO_EMAIL_LOGIN_ENABLED=0');
same(LoginMail::send('admin@example.com','123456'),false);
same($deliveries,['admin@example.com']);

echo "PASS: standalone WordPress origin, domains, short-link default and mail transport\n";
