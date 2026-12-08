<?php
$faviconPath='assets/ui/favicon.svg';
$faviconUrl=plugins_url($faviconPath,dirname(__DIR__).'/cargo-utm.php');
$faviconVersion=filemtime(dirname(__DIR__).'/'.$faviconPath);
?>
<link rel="icon" type="image/svg+xml" sizes="any" href="<?php echo esc_url($faviconUrl.'?v='.$faviconVersion); ?>">
