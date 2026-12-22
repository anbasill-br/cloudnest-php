<?php
declare(strict_types=1);
namespace Cloudnest;
use DateTimeImmutable;
use PDO;
final class SubscriptionService {
 public const PLANS=['starter'=>['name'=>'Starter','limit_gb'=>100,'price'=>9], 'plus'=>['name'=>'Plus','limit_gb'=>500,'price'=>19], 'pro'=>['name'=>'Pro','limit_gb'=>2000,'price'=>39]];
 public function __construct(private readonly PDO $db, private readonly TelegramSender $telegram, private readonly bool $telegramEnabled=false) {}
 private function today(): DateTimeImmutable {return new DateTimeImmutable('today',new \DateTimeZone('UTC'));}
 private function row(string $id,bool $lock=false): array {
  $q=$this->db->prepare('SELECT id,name,email,plan,usage_gb,billing_date,telegram_chat_id FROM accounts WHERE id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);$r=$q->fetch();
  if(!$r)throw new ApiException(404,'Demo account not found');return $r;
 }
 private function present(array $r): array {
  $days=(int)$this->today()->diff(new DateTimeImmutable($r['billing_date'],new \DateTimeZone('UTC')))->format('%r%a');unset($r['telegram_chat_id']);
  $r['usage_gb']=(float)$r['usage_gb'];$r['status']=$days<0?'expired':($days<=7?'expiring':'active');$r['plan_details']=self::PLANS[$r['plan']];$r['days_until_billing']=$days;return $r;
 }
 private function event(string $id,string $kind,string $message): void {
  $q=$this->db->prepare('INSERT INTO events(account_id,kind,message,created_at) VALUES(?,?,?,?)');$q->execute([$id,$kind,$message,gmdate('c')]);
 }
 public function accounts(): array {return array_map(fn($r)=>$this->present($r),$this->db->query('SELECT id,name,email,plan,usage_gb,billing_date,telegram_chat_id FROM accounts ORDER BY created_at,id')->fetchAll());}
 public function get(string $id): array {return $this->present($this->row($id));}
 public function plans(): array {$result=[];foreach(self::PLANS as $id=>$plan)$result[]=['id'=>$id]+$plan;return $result;}
 public function events(string $id): array {
  $this->row($id);$q=$this->db->prepare('SELECT kind,message,created_at FROM events WHERE account_id=? ORDER BY id DESC LIMIT 30');$q->execute([$id]);return $q->fetchAll();
 }
 public function operate(string $id,string $action,?string $plan=null,?string $message=null): array {
  $this->db->beginTransaction();
  try {
   $r=$this->row($id,true);$a=$this->present($r);$p=self::PLANS[$r['plan']];$billing=new DateTimeImmutable($r['billing_date'],new \DateTimeZone('UTC'));
   if($action==='message' && $message!==null && $message!==''){
    $m=mb_strtolower(trim($message));
    if(str_contains($m,'renew'))$action='renew';
    elseif($this->containsAny($m,['upgrade','downgrade','switch','change plan'])){$plan=null;foreach(array_keys(self::PLANS) as $key)if(str_contains($m,$key)){$plan=$key;break;}$action=$plan===null?'plans':'change_plan';}
    elseif($this->containsAny($m,['my plan','current plan','what plan','which plan']))$action='status';
    elseif($this->containsAny($m,['plan','price']))$action='plans';
    elseif(!$this->containsAny($m,['status','storage','usage','billing','subscription','hello','hi','help'])){$this->db->commit();return ['reply'=>'Try “status”, “plans”, “renew”, or “switch to Plus”.','account'=>$a];}
   }
   switch($action){
    case 'status': case 'message':
     $reply=sprintf('%s, your %s subscription is %s. You have used %s GB of %s GB. Next billing date: %s.',$r['name'],$p['name'],$a['status'],rtrim(rtrim(number_format((float)$r['usage_gb'],2,'.',''),'0'),'.'),number_format($p['limit_gb']),$billing->format('M d, Y'));break;
    case 'plans':
     $pieces=[];foreach(self::PLANS as $v)$pieces[]=sprintf('%s · %s GB · $%d/mo',$v['name'],number_format($v['limit_gb']),$v['price']);$reply='Available monthly plans: '.implode(', ',$pieces).'. Say “switch to Plus” to change.';break;
    case 'renew':
     $billing=($billing>$this->today()?$billing:$this->today())->modify('+30 days');$q=$this->db->prepare('UPDATE accounts SET billing_date=? WHERE id=?');$q->execute([$billing->format('Y-m-d'),$id]);
     $reply=sprintf('Renewal complete. Simulated payment: $%d. Your next billing date is %s. No real payment was charged.',$p['price'],$billing->format('M d, Y'));$this->event($id,'renewal',$reply);break;
    case 'change_plan':
     if($plan===null || !isset(self::PLANS[$plan]))throw new ApiException(400,'Choose a valid plan');$target=self::PLANS[$plan];
     if((float)$r['usage_gb']>$target['limit_gb'])throw new ApiException(409,'Your storage usage exceeds this plan’s limit. Free up space before downgrading.');
     if($plan===$r['plan'])$reply='You are already on '.$target['name'].'.';
     else{$q=$this->db->prepare('UPDATE accounts SET plan=? WHERE id=?');$q->execute([$plan,$id]);$reply=sprintf('Your plan is now %s: %s GB for $%d/month. This is a simulated change; no real payment was charged.',$target['name'],number_format($target['limit_gb']),$target['price']);$this->event($id,'plan_change',$reply);}break;
    default:throw new ApiException(400,'Unknown action');
   }
   $updated=$this->present($this->row($id));$this->db->commit();return ['reply'=>$reply,'account'=>$updated];
  }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
 }
 private function containsAny(string $haystack,array $needles): bool {foreach($needles as $needle)if(str_contains($haystack,$needle))return true;return false;}
 public function reminders(): array {
  $this->db->beginTransaction();$made=[];
  try {
   $rows=$this->db->query('SELECT id,name,email,plan,usage_gb,billing_date,telegram_chat_id FROM accounts ORDER BY id FOR UPDATE')->fetchAll();
   foreach($rows as $r){
    $days=$this->present($r)['days_until_billing'];if(!in_array($days,[7,3,1,0],true))continue;
    $q=$this->db->prepare('SELECT 1 FROM reminders WHERE account_id=? AND billing_date=? AND threshold=?');$q->execute([$r['id'],$r['billing_date'],$days]);if($q->fetchColumn())continue;
    $when=$days===0?'today':'in '.$days.' day'.($days===1?'':'s');$text='Reminder: your '.self::PLANS[$r['plan']]['name'].' subscription renews '.$when.' ('.$r['billing_date'].'). Open your dashboard or send ‘renew’ to extend it.';
    $q=$this->db->prepare('INSERT INTO reminders(account_id,billing_date,threshold,sent_at) VALUES(?,?,?,?)');$q->execute([$r['id'],$r['billing_date'],$days,gmdate('c')]);$this->event($r['id'],'reminder',$text);
    $made[]=['account_id'=>$r['id'],'message'=>$text,'delivery'=>'demo inbox','chat_id'=>$r['telegram_chat_id']];
   }
   $this->db->commit();
  }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
  foreach($made as &$entry){$chat=$entry['chat_id'];unset($entry['chat_id']);if($this->telegramEnabled && $chat){try{$entry['delivery']=$this->telegram->send($chat,$entry['message'])?'telegram':'demo inbox (Telegram delivery failed)';}catch(\Throwable){$entry['delivery']='demo inbox (Telegram delivery failed)';}}}unset($entry);
  return ['created'=>count($made),'reminders'=>$made];
 }
 public function telegram(array $update): array {
  $message=$update['message']??null;if(!is_array($message) || !is_array($message['chat']??null))return ['ok'=>true];$chatValue=$message['chat']['id']??'';$textValue=$message['text']??'';if((!is_string($chatValue) && !is_int($chatValue)) || !is_string($textValue))return ['ok'=>true];$chat=(string)$chatValue;$text=mb_substr($textValue,0,500);
  if($chat==='' || !preg_match('/^-?\d{1,24}$/D',$chat))return ['ok'=>true];
  $this->db->beginTransaction();
  try {
   if(str_starts_with($text,'/start ')){
    $id=trim(substr($text,7));$this->row($id,true);$q=$this->db->prepare('UPDATE accounts SET telegram_chat_id=NULL WHERE telegram_chat_id=? AND id<>?');$q->execute([$chat,$id]);$q=$this->db->prepare('UPDATE accounts SET telegram_chat_id=? WHERE id=?');$q->execute([$chat,$id]);
   }
   $q=$this->db->prepare('SELECT id FROM accounts WHERE telegram_chat_id=? LIMIT 1');$q->execute([$chat]);$id=$q->fetchColumn();$this->db->commit();
  }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
  $reply=$id!==false?$this->operate($id,str_starts_with($text,'/start ')?'status':'message',null,$text)['reply']:'Connect a fictional account with /start ava, /start liam, or /start maya.';
  try{$sent=$this->telegram->send($chat,$reply);}catch(\Throwable){$sent=false;}if(!$sent)throw new ApiException(502,'Telegram delivery failed');return ['ok'=>true];
 }
}
