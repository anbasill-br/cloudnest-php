<?php
declare(strict_types=1);
require dirname(__DIR__).'/src/bootstrap.php';
use Cloudnest\ApiException;
use Cloudnest\Config;
use Cloudnest\SubscriptionService;
use Cloudnest\Telegram;
const PREFIX='/subscription-demo';
function jsonResponse(mixed $value,int $status=200): never {
 http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');echo json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);exit;
}
function body(): array {
 if((int)($_SERVER['CONTENT_LENGTH']??0)>16384)throw new ApiException(413,'Request body too large');
 $raw=file_get_contents('php://input',false,null,0,16385);if($raw===false || strlen($raw)>16384)throw new ApiException(413,'Request body too large');
 try{$v=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(JsonException){throw new ApiException(422,'Invalid JSON');}
 if(!is_array($v) || array_is_list($v))throw new ApiException(422,'Expected a JSON object');return $v;
}
function requireSecret(string $expected,string $provided): void {if($expected==='' || $provided==='' || !hash_equals($expected,$provided))throw new ApiException(401,'Unauthorized');}
function serve(string $path,string $type): never {if(!is_file($path))throw new ApiException(404,'Not found');header('Content-Type: '.$type);header('X-Content-Type-Options: nosniff');readfile($path);exit;}
try {
 $method=$_SERVER['REQUEST_METHOD']??'GET';$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);if(!is_string($path))throw new ApiException(400,'Invalid path');
 if($method==='GET' && $path===PREFIX){header('Location: '.PREFIX.'/',true,308);exit;}
 if($method==='GET' && $path===PREFIX.'/')serve(__DIR__.'/index.html','text/html; charset=utf-8');
 if($method==='GET' && str_starts_with($path,PREFIX.'/assets/')){
  $relative=substr($path,strlen(PREFIX.'/assets/'));$candidate=realpath(__DIR__.'/assets/'.$relative);$root=realpath(__DIR__.'/assets');
  if($candidate===false || $root===false || !str_starts_with($candidate,$root.DIRECTORY_SEPARATOR))throw new ApiException(404,'Not found');
  $ext=strtolower(pathinfo($candidate,PATHINFO_EXTENSION));$types=['css'=>'text/css; charset=utf-8','js'=>'text/javascript; charset=utf-8','json'=>'application/json; charset=utf-8','woff2'=>'font/woff2','txt'=>'text/plain; charset=utf-8'];if(!isset($types[$ext]))throw new ApiException(404,'Not found');serve($candidate,$types[$ext]);
 }
 if($method==='GET' && $path===PREFIX.'/api/openapi.json')serve(dirname(__DIR__).'/openapi.json','application/json; charset=utf-8');
 if($method==='GET' && $path===PREFIX.'/api/docs')serve(__DIR__.'/docs.html','text/html; charset=utf-8');
 if(!str_starts_with($path,PREFIX.'/api/'))throw new ApiException(404,'Not found');
 $service=new SubscriptionService(Config::pdo(),new Telegram(Config::get('TELEGRAM_BOT_TOKEN')),Config::get('TELEGRAM_BOT_TOKEN')!=='');
 if($method==='GET' && $path===PREFIX.'/api/accounts')jsonResponse($service->accounts());
 if($method==='GET' && $path===PREFIX.'/api/plans')jsonResponse($service->plans());
 if($method==='POST' && $path===PREFIX.'/api/internal/reminders'){requireSecret(Config::get('SUBSCRIPTION_AUTOMATION_TOKEN'),$_SERVER['HTTP_X_AUTOMATION_KEY']??'');jsonResponse($service->reminders());}
 if($method==='POST' && $path===PREFIX.'/api/telegram/webhook'){
  if(Config::get('TELEGRAM_BOT_TOKEN')==='')throw new ApiException(401,'Telegram not configured or unauthorized');
  requireSecret(Config::get('TELEGRAM_WEBHOOK_SECRET'),$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']??'');jsonResponse($service->telegram(body()));
 }
 if(preg_match('~^'.PREFIX.'/api/accounts/([A-Za-z0-9_-]{1,64})(/events|/chat)?$~D',$path,$m)){
  $id=$m[1];$part=$m[2]??'';
  if($method==='GET' && $part==='')jsonResponse($service->get($id));
  if($method==='GET' && $part==='/events')jsonResponse($service->events($id));
  if($method==='POST' && $part==='/chat'){
   $data=body();$action=$data['action']??null;$plan=$data['plan']??null;$message=$data['message']??null;
   if(!is_string($action) || $action==='' || mb_strlen($action)>30 || ($plan!==null && (!is_string($plan) || mb_strlen($plan)>30)) || ($message!==null && (!is_string($message) || mb_strlen($message)>500)))throw new ApiException(422,'Invalid action, plan, or message');
   jsonResponse($service->operate($id,$action,$plan,$message));
  }
 }
 throw new ApiException(404,'Not found');
}catch(ApiException $e){jsonResponse(['detail'=>$e->getMessage()],$e->status);}
catch(Throwable $e){error_log('Cloudnest error: '.get_class($e));jsonResponse(['detail'=>'Internal server error'],500);}
