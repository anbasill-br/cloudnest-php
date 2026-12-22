<?php
declare(strict_types=1);
date_default_timezone_set('UTC');
spl_autoload_register(static function(string $class): void {
 $prefix='Cloudnest\\';if(!str_starts_with($class,$prefix))return;
 $name=substr($class,strlen($prefix));if($name==='TelegramSender')$name='Telegram';
 if(!preg_match('/^[A-Za-z]+$/D',$name))return;
 $file=__DIR__.'/'.$name.'.php';if(is_file($file))require_once $file;
});
