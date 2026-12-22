<?php
declare(strict_types=1);
use Cloudnest\ApiException;
use Cloudnest\Config;
use Cloudnest\SubscriptionService;
use Cloudnest\TelegramSender;
use PHPUnit\Framework\TestCase;
final class FakeTelegram implements TelegramSender {
 public array $messages=[];public bool $success=true;
 public function send(string $chatId,string $text): bool {$this->messages[]=[$chatId,$text];return $this->success;}
}
final class SubscriptionServiceTest extends TestCase {
 private PDO $pdo;private FakeTelegram $sender;private SubscriptionService $service;
 protected function setUp(): void {
  if(getenv('APP_ENV')!=='test' || !str_starts_with((string)getenv('DB_NAME'),'cloudnest_test'))throw new RuntimeException('Tests require APP_ENV=test and an isolated cloudnest_test database');
  $this->pdo=Config::pdo();$this->pdo->exec('DELETE FROM reminders');$this->pdo->exec('DELETE FROM events');$this->pdo->exec('DELETE FROM accounts');
  $q=$this->pdo->prepare('INSERT INTO accounts(id,name,email,plan,usage_gb,billing_date) VALUES (?,?,?,?,?,?)');
  foreach([['ava','Ava Morgan','ava@example.com','plus',186.4,'+18 days'],['liam','Liam Chen','liam@example.com','starter',82.1,'+3 days'],['maya','Maya Patel','maya@example.com','pro',1320,'-4 days']] as $r){$r[5]=(new DateTimeImmutable('today',new DateTimeZone('UTC')))->modify($r[5])->format('Y-m-d');$q->execute($r);}
  $this->sender=new FakeTelegram();$this->service=new SubscriptionService($this->pdo,$this->sender,true);
 }
 public function testInitialStatusesAndPlans(): void {
  $rows=$this->service->accounts();self::assertSame(['active','expiring','expired'],array_column($rows,'status'));self::assertSame('Plus',$this->service->get('ava')['plan_details']['name']);self::assertCount(3,$this->service->plans());
  self::assertStringContainsString('Plus',$this->service->operate('ava','message',null,'what is my current plan?')['reply']);
 }
 public function testRenewalAndPersistence(): void {
  $before=$this->service->get('maya');self::assertSame('expired',$before['status']);$after=$this->service->operate('maya','renew');self::assertSame('active',$after['account']['status']);self::assertStringContainsString('No real payment',$after['reply']);
  $again=new SubscriptionService(Config::pdo(),$this->sender);self::assertSame($after['account']['billing_date'],$again->get('maya')['billing_date']);self::assertSame('renewal',$again->events('maya')[0]['kind']);
 }
 public function testPlanChangesAndDowngradeGuard(): void {
  self::assertSame('pro',$this->service->operate('ava','message',null,'switch to pro')['account']['plan']);
  try{$this->service->operate('ava','change_plan','starter');self::fail('expected conflict');}catch(ApiException $e){self::assertSame(409,$e->status);}
  self::assertSame('pro',$this->service->get('ava')['plan']);self::assertSame('plus',$this->service->operate('ava','change_plan','plus')['account']['plan']);
 }
 public function testRemindersAreIdempotentAndDelivered(): void {
  $this->service->telegram(['message'=>['chat'=>['id'=>12345],'text'=>'/start liam']]);
  $first=$this->service->reminders();self::assertSame(1,$first['created']);self::assertSame('telegram',$first['reminders'][0]['delivery']);self::assertStringContainsString('Reminder',$this->sender->messages[1][1]);self::assertSame(0,$this->service->reminders()['created']);self::assertSame('reminder',$this->service->events('liam')[0]['kind']);
 }
 public function testTelegramBindingMovesBetweenAccountsAndFailuresSurface(): void {
  $this->service->telegram(['message'=>['chat'=>['id'=>12345],'text'=>'/start ava']]);$this->service->telegram(['message'=>['chat'=>['id'=>12345],'text'=>'/start liam']]);$this->service->telegram(['message'=>['chat'=>['id'=>12345],'text'=>'status']]);self::assertStringContainsString('Liam',$this->sender->messages[2][1]);
  $this->sender->success=false;try{$this->service->telegram(['message'=>['chat'=>['id'=>12345],'text'=>'status']]);self::fail('expected delivery error');}catch(ApiException $e){self::assertSame(502,$e->status);}
 }
 public function testUnknownAccountAndPlan(): void {
  try{$this->service->get('missing');self::fail('expected missing account');}catch(ApiException $e){self::assertSame(404,$e->status);}
  try{$this->service->operate('ava','change_plan','unknown');self::fail('expected bad plan');}catch(ApiException $e){self::assertSame(400,$e->status);}
 }
}
